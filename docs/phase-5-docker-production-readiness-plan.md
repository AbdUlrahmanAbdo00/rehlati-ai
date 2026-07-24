# خطة إغلاق المرحلة الخامسة تشغيلياً داخل Docker

> **Status:** Draft - Operational verification pending
>
> هذا الملف هو المرجع الرسمي لتنفيذ وإغلاق المرحلة الخامسة تشغيلياً. لا توسم
> المرحلة الخامسة كمكتملة إلا بعد نجاح جميع معايير القبول والاختبارات المذكورة
> في هذا الملف.

## 1. الملخص

تهدف هذه الخطة إلى تشغيل المشروع كاملاً داخل بيئة Docker قابلة للنقل إلى خادم
جديد، وإغلاق الفجوة بين وجود كود Embeddings وبين تشغيله فعلياً باستخدام
PostgreSQL وpgvector ونموذج BGE-M3 الحقيقي.

ستتكون البيئة من الخدمات التالية:

- Nginx كبوابة التطبيق الخارجية.
- Laravel باستخدام PHP-FPM.
- Laravel Queue Worker لمعالجة مهام Embeddings.
- Laravel Scheduler للمهام المجدولة.
- FastAPI لتوليد المتجهات باستخدام BGE-M3 فقط.
- PostgreSQL 18 مع pgvector لتخزين المتجهات وتنفيذ Exact Cosine Search.
- PostgreSQL Test Container لاختبارات التكامل.

صورة PostgreSQL المعتمدة:

```text
pgvector/pgvector:0.8.2-pg18
```

في بيئة التطوير يظهر PostgreSQL على جهاز المضيف عبر:

```text
127.0.0.1:5433
```

أما الخدمات داخل شبكة Docker فتتصل به عبر:

```text
postgres:5432
```

وتتصل Laravel بخدمة FastAPI داخلياً عبر:

```text
http://ai-service:8000
```

لن تبدأ المرحلة السادسة ولن يضاف HNSW قبل نجاح:

```text
vector(1024)
BGE-M3 الحقيقي
Database Queue retries
Automatic embedding refresh
Exact Cosine Search
PostgreSQL integration tests
Docker end-to-end test
```

## 2. نطاق المهمة

### داخل النطاق

- تشغيل Laravel وNginx وQueue Worker وScheduler داخل Docker.
- تشغيل FastAPI داخل Docker من كود `ai_service/`.
- تشغيل PostgreSQL 18 وpgvector داخل Docker.
- تخزين Embeddings بصيغة `vector(1024)`.
- توليد Embeddings باستخدام BGE-M3.
- تحديث Embeddings تلقائياً عند تغير بيانات الأماكن الدلالية.
- تنفيذ Exact Cosine Search.
- إضافة اختبارات PostgreSQL وpgvector.
- تنفيذ اختبار E2E كامل داخل Docker.
- فصل إعدادات التطوير عن الإنتاج.
- تجهيز المشروع ليعمل على خادم جديد بعد تثبيت Docker فقط.
- توثيق النشر والنسخ الاحتياطي والاستعادة.

### خارج النطاق

- تطوير طبقة المحادثة أو تعديل Chat Controllers وChat Sessions.
- تحليل سياق المحادثة أو استخراج Intent أو إدارة Conversation Memory.
- ربط البحث الدلالي بطبقة المحادثة الحالية.
- تعديل كود Python الخاص بالمحادثة الذي يعمل عليه عضو الفريق.
- دمج نسخة المحادثة الحالية مع نظام التوصيات.
- HNSW والمرحلة السادسة.
- Candidate Generation المتقدم وHybrid Ranking النهائي.
- تنظيف `RecommendationService` القديم.
- Plugin Management.

يربط البحث الدلالي بطبقة المحادثة في مهمة مستقلة بعد اكتمال نسخة عضو الفريق
واستقرار عقد التكامل.

## 3. البنية النهائية

```text
Internet
   |
   v
Nginx Container
   |
   v
Laravel PHP-FPM Container
   |
   +---- PostgreSQL + pgvector Container
   |
   +---- FastAPI Embedding Container

Laravel Queue Worker Container
   |
   +---- FastAPI Embedding Container

Laravel Scheduler Container
```

الخدمات الأساسية:

```text
nginx
laravel
queue
scheduler
ai-service
postgres
postgres-test
```

تستخدم خدمات `laravel` و`queue` و`scheduler` و`test` صورة Laravel واحدة مع
أوامر تشغيل مختلفة.

## 4. مسؤوليات المكونات

### Laravel

يبقى Laravel النظام الأساسي والمسؤول عن:

```text
Authentication
Places
Tags
Demographics
User interactions
Behavior profiles
Recommendation scoring
Cold start
Business rules
Queue dispatch
Embedding version management
Semantic search orchestration
API responses
```

### FastAPI

تقتصر مسؤولية FastAPI في هذه المرحلة على:

```text
تحميل BGE-M3
تحويل النصوص إلى Embeddings
إرجاع vector(1024)
التحقق من صحة الطلب
Health checks
Embedding service contract
```

ولا تكون مسؤولة عن Intent أو Conversation Context أو Chat Sessions أو
Conversation Memory أو إنشاء ردود المحادثة.

### PostgreSQL وpgvector

تكون مسؤولة عن:

```text
تخزين Embeddings
حفظ نسخ Embeddings
تنفيذ Exact Cosine Search
تطبيق القيود على النسخة active
تخزين Queue jobs
تخزين failed jobs
```

### Queue Worker

يكون مسؤولاً عن:

```text
GeneratePlaceEmbedding
Embedding retries
Backoff
Failed job handling
Batch embedding generation
Automatic refresh
```

## 5. تثبيت الحالة الحالية

1. إنشاء فرع العمل:

   ```bash
   git checkout -b fix/phase-5-production-readiness
   ```

2. الاحتفاظ بالتعديلات الحالية وعدم حذف عمل غير مرتبط.
3. تشغيل Baseline Tests قبل تعديل Docker.
4. تسجيل `136 tests / 516 assertions` كخط أساس وقت كتابة الخطة فقط. من الطبيعي
   أن يرتفع العدد بعد إضافة اختبارات صحيحة.
5. إبقاء حالة المرحلة الخامسة قيد التحقق التشغيلي حتى تنجح جميع البوابات.
6. عدم الانتقال إلى المرحلة السادسة.
7. عدم تنظيف `RecommendationService` وعدم تعديل طبقة المحادثة في هذا الفرع.

## 6. تنظيم ملفات Docker

تضاف البنية التالية:

```text
project-root/
|-- app/
|-- bootstrap/
|-- config/
|-- database/
|-- public/
|-- routes/
|-- storage/
|-- ai_service/
|   |-- app/
|   |-- tests/
|   |-- requirements.txt
|   `-- scripts/
|-- docker/
|   |-- php/
|   |   |-- Dockerfile
|   |   |-- php.ini
|   |   `-- opcache.ini
|   |-- nginx/
|   |   |-- Dockerfile
|   |   `-- default.conf
|   |-- python/
|   |   `-- Dockerfile
|   `-- postgres/
|       `-- init.sql
|-- compose.yaml
|-- compose.dev.yaml
|-- compose.prod.yaml
|-- .dockerignore
|-- .env.docker.example
`-- .env.production.example
```

`ai_service/` هو مسار كود Python الفعلي، بينما يبقى اسم خدمة Docker
`ai-service`.

## 7. ملفات Compose

### `compose.yaml`

يحتوي التعريف المشترك لخدمات:

```text
laravel
queue
scheduler
ai-service
postgres
```

ولا يحتوي قدر الإمكان على إعدادات خاصة بالتطوير أو الإنتاج.

### `compose.dev.yaml`

يضيف:

```text
PostgreSQL exposed on 5433
FastAPI exposed on 8000
Source code bind mounts
Development environment variables
Optional hot reload
APP_DEBUG=true
postgres-test and test services
```

أمر التشغيل:

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
```

### `compose.prod.yaml`

يضيف:

```text
Nginx on ports 80 and 443
APP_DEBUG=false
No source-code bind mounts
No public PostgreSQL port
No public FastAPI port
Restart policies
Production logging
Read-only configuration mounts
Persistent volumes
```

أمر التشغيل:

```bash
docker compose -f compose.yaml -f compose.prod.yaml up -d --build
```

## 8. Laravel Docker Image

ينشأ Dockerfile واحد متعدد المراحل:

```text
Composer stage
PHP runtime stage
```

ويحتوي Runtime على:

```text
PHP-FPM
pdo_pgsql
pgsql
pcntl
bcmath
zip
opcache
curl
```

القواعد:

- لا تشغل migrations أثناء بناء Image.
- لا تضمّن `.env` أو `.env.testing` أو أسرار الإنتاج أو السجلات المحلية.
- لا تنسخ مجلد `vendor` المحلي إلى Image.
- شغل Laravel كمستخدم غير Root.
- اضبط صلاحيات `storage` و`bootstrap/cache`.

أوامر الخدمات:

```text
laravel:   php-fpm
queue:     php artisan queue:work database
scheduler: php artisan schedule:work
test:      php artisan test
```

## 9. Nginx Container

Nginx هي الخدمة العامة الوحيدة في الإنتاج:

```text
Internet -> Nginx -> Laravel PHP-FPM
```

لا تكشف منافذ FastAPI أو PostgreSQL أو PHP-FPM خارج شبكة Docker في الإنتاج.

يجب أن:

- يستخدم `public/index.php` كنقطة دخول.
- يمرر PHP Requests إلى `laravel:9000`.
- يقدم الملفات الثابتة من `public`.
- يمنع الوصول إلى الملفات المخفية.
- يضبط حجم Request مناسباً لرفع الصور.
- يدعم HTTPS عند النشر.

يفضل أن تنسخ Nginx Image ملفات `public` من Laravel Build بدلاً من Bind Mount في
الإنتاج.

## 10. PostgreSQL 18 وpgvector

تستخدم الصورة:

```text
pgvector/pgvector:0.8.2-pg18
```

### التطوير

```text
Windows host -> 127.0.0.1:5433
Docker services -> postgres:5432
```

### الإنتاج

لا يكشف PostgreSQL خارجياً، وتتصل به Laravel باستخدام:

```env
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=rehlati_ai
DB_USERNAME=rehlati_app
DB_PASSWORD=
```

تضاف وحدة تخزين دائمة:

```text
postgres_data
```

لا تحذف هذه الوحدة أثناء تحديث التطبيق.

### Init Script

ينشأ `docker/postgres/init.sql` لتنفيذ:

- إنشاء قاعدة `rehlati_ai_test` عند الحاجة.
- تفعيل extension `vector` في قاعدتي التطوير والاختبار.
- منح الصلاحيات للمستخدم المناسب.

يجب توثيق أن Init Scripts تعمل عند إنشاء Volume جديد لأول مرة فقط.

## 11. بيئة اختبار PostgreSQL منفصلة

تضاف خدمة `postgres-test` باستخدام صورة pgvector نفسها وقاعدة:

```text
rehlati_ai_test
```

يفضل استخدام `tmpfs` لتكون بيانات الاختبار مؤقتة. إعدادات الاختبار:

```env
DB_CONNECTION=pgsql
DB_HOST=postgres-test
DB_PORT=5432
DB_DATABASE=rehlati_ai_test
DB_USERNAME=rehlati_test
DB_PASSWORD=
```

تشغيل الاختبارات:

```bash
docker compose -f compose.yaml -f compose.dev.yaml run --rm test
```

## 12. Migration الخاصة بالـEmbeddings

لـPostgreSQL:

```sql
CREATE EXTENSION IF NOT EXISTS vector;
```

ويكون العمود:

```sql
embedding vector(1024) NULL
```

إذا بقيت الاختبارات السريعة على SQLite، تستخدم migration عمود JSON بدلاً من
`vector(1024)`.

### حالات Embedding

```text
pending
active
failed
superseded
```

### قواعد النسخ

عند بدء إنشاء نسخة جديدة:

```text
old embedding -> active
new embedding -> pending
```

عند النجاح، داخل Transaction واحدة:

```text
new embedding -> active
old embedding -> superseded
```

عند الفشل:

```text
new embedding -> failed
old embedding -> remains active
```

لا تعطل النسخة القديمة قبل نجاح الجديدة.

### القيود

- إضافة Partial Unique Index على `place_id`, `model_name`, و`model_version`
  عندما تكون `status = 'active'`.
- إضافة قيد مناسب على `content_hash` بما يتوافق مع تصميم نسخ Embeddings.

## 13. التعامل مع Vector داخل Laravel

ينشأ Cast أو Value Object مركزي، مثل:

```text
EmbeddingVector
PgVectorCast
```

ويكون مسؤولاً عن:

- استقبال Array من أرقام Float.
- التأكد أن عدد العناصر يساوي 1024.
- رفض `NaN` و`Infinity` و`-Infinity`.
- التحويل إلى PostgreSQL vector literal:

  ```text
  [0.1,0.2,-0.3,...]
  ```

- تحويل القيمة المسترجعة إلى Float Array عند الحاجة.

لا يوزع منطق التحويل بين عدة Services.

## 14. FastAPI Docker Image

ينشأ Python Image باستخدام Python 3.12 ويثبت إصدارات محددة من:

```text
torch
sentence-transformers
fastapi
uvicorn
pytest
httpx
```

تثبت الإصدارات التي نجحت بها الاختبارات صراحة في
`ai_service/requirements.txt`.

تعمل FastAPI داخل الحاوية على:

```text
0.0.0.0:8000
```

ويكون عنوانها من Laravel:

```env
AI_SERVICE_URL=http://ai-service:8000
```

## 15. حدود خدمة Python وعقد Embedding

توفر FastAPI عقداً مستقلاً خاصاً بالـEmbedding فقط:

```http
POST /v1/embeddings
```

مثال الطلب:

```json
{
  "contract": "embedding_v1",
  "texts": [
    "مكان تاريخي هادئ ومناسب للتصوير"
  ]
}
```

مثال الاستجابة:

```json
{
  "contract": "embedding_v1",
  "model": "BAAI/bge-m3",
  "model_version": "configured-version",
  "dimensions": 1024,
  "embeddings": [
    [0.01, -0.02, 0.03]
  ]
}
```

المتجه في المثال مختصر للعرض فقط، أما الاستجابة الفعلية فيجب أن تحتوي 1024
عنصراً لكل نص.

لا تضاف Endpoints متعلقة بـIntent أو Conversation Context أو Chat Memory أو
Chat Responses أو Conversation Sessions.

## 16. تحميل BGE-M3

- يحمل النموذج مرة واحدة عند تشغيل FastAPI، وليس في كل Request.
- تستخدم وحدة تخزين دائمة لذاكرة Hugging Face:

  ```text
  huggingface_cache -> /models/huggingface
  ```

- يضبط:

  ```env
  HF_HOME=/models/huggingface
  ```

- في التطوير يمكن تنزيل النموذج عند أول تشغيل وحفظه في Volume.
- في الإنتاج يمكن تنزيله مسبقاً أو تضمينه في Image أو استخدام Volume مملوء
  مسبقاً.
- لا ينجح `/health/ready` قبل اكتمال تحميل BGE-M3.

## 17. Health Endpoints

```text
/health/live
/health/ready
```

`/health/live` تتحقق أن عملية FastAPI تعمل.

`/health/ready` تتحقق من:

```text
BGE-M3 loaded
dimensions = 1024
embedding contract available
service key configured
```

استجابة مقترحة:

```json
{
  "status": "ready",
  "model": "BAAI/bge-m3",
  "model_version": "configured-version",
  "dimensions": 1024,
  "contract": "embedding_v1"
}
```

يضاف Docker Healthcheck على `/health/ready` مع `start_period` مناسب لتحميل
النموذج.

## 18. حماية FastAPI وإدارة الأسرار

تستخدم الطلبات Header:

```text
X-Service-Key
```

ينشأ مفتاح عشوائي قوي في كل بيئة، ولا يوضع المفتاح الحقيقي أو أي كلمة مرور في
Git أو هذا المستند.

ملفات الأسرار المحلية:

```text
.env.docker
.env.production
```

يجب أن تبقى غير متتبعة في Git. الملفات الوحيدة المتتبعة هي:

```text
.env.docker.example
.env.production.example
```

وتحتوي قيماً فارغة مثل:

```env
AI_SERVICE_KEY=
DB_PASSWORD=
```

ترفض FastAPI طلب Embedding دون المفتاح الصحيح. لا تحصل حاوية Python على
`DB_PASSWORD` أو `APP_KEY` أو JWT Secrets أو Mail Credentials، بل على متغيرات
`AI_*` و`HF_*` اللازمة فقط.

## 19. Embedding Provider داخل Laravel

ينشأ Interface:

```php
interface EmbeddingProvider
{
    public function embed(string $text): array;

    public function embedMany(array $texts): array;

    public function dimensions(): int;

    public function modelName(): string;

    public function modelVersion(): string;
}
```

وينفذ بواسطة:

```text
FastApiEmbeddingProvider
```

وتستخدمه:

```text
GeneratePlaceEmbedding Job
PlaceSemanticSearchService
Smoke tests
```

لا تعتمد أي طبقة أخرى مباشرة على تفاصيل HTTP الخاصة بـFastAPI.

## 20. Database Queue داخل Docker

- إضافة migration لجدول `jobs` مع إبقاء `failed_jobs`.
- ضبط:

  ```env
  QUEUE_CONNECTION=database
  ```

- تخصيص Queue باسم `embeddings`.
- تشغيل Worker:

  ```bash
  php artisan queue:work database --queue=embeddings,default --sleep=3 --timeout=300 --max-time=3600
  ```

- استخدام:

  ```text
  restart: unless-stopped
  ```

## 21. إعداد GeneratePlaceEmbedding Job

يعدل Job ليستخدم:

```text
ShouldQueue
ShouldBeUniqueUntilProcessing
afterCommit
```

ويضبط:

```text
tries = 3
backoff = 10, 30, 60 seconds
```

يكون Backoff داخل Job هو مصدر الحقيقة، ويكون Timeout مناسباً لتشغيل BGE-M3 على
CPU. لا تؤدي المحاولة الفاشلة إلى تعطيل النسخة `active` الحالية.

## 22. Structured Logs

تسجل كل محاولة فاشلة:

```text
place_id
attempt
max_attempts
request_uuid
job_uuid
model_name
model_version
failure_reason
http_status
duration_ms
```

وعند النجاح:

```text
place_id
embedding_id
dimensions
content_hash
model_name
model_version
duration_ms
```

لا يسجل المتجه كاملاً.

## 23. التحديث التلقائي للـEmbeddings

### PlaceObserver

يراقب الحقول الدلالية التي يعتمد عليها Document Builder، مثل:

```text
name_ar
name_en
description_ar
description_en
category
sub_category
city
governorate
budget_tier
best_seasons
best_time_of_day
physical_difficulty
```

تراجع القائمة النهائية مع التنفيذ الفعلي لـDocument Builder.

### PlaceTagObserver

يعيد بناء Embedding عند تغير Tags الخاصة بالمكان.

### PlaceDemographicObserver

يعيد بناء Embedding عند تغير Demographics الداخلة في الوثيقة الدلالية.

### Dispatch

يحدث Dispatch بعد نجاح Transaction فقط باستخدام `afterCommit`.

يجب توثيق أن Mass Updates وRaw Queries وبعض عمليات Sync قد لا تطلق Model
Events، ولذلك يجب على Bulk Operations المستقبلية استدعاء Dispatcher صراحة بعد
Commit.

## 24. منع التكرار

قد يؤدي تعديل واحد إلى أحداث من `Place` و`PlaceTag` و`PlaceDemographic`.

يستخدم:

```text
ShouldBeUniqueUntilProcessing
```

مع مفتاح مبني على `place_id`، ويبقى `content_hash` خط الدفاع النهائي.

إذا كان Content Hash الجديد مطابقاً للنسخة `active`:

```text
لا يستدعى FastAPI
لا تنشأ نسخة جديدة
```

## 25. Seeders وBackfill

يعطل Auto-dispatch أثناء Seeder لمنع إنشاء Job لكل سجل أثناء إدخال البيانات.

بعد:

```bash
php artisan migrate:fresh --seed
```

يشغل:

```bash
php artisan embeddings:sync-places
```

ويجب أن:

- يقرأ الأماكن على دفعات.
- يحسب `content_hash`.
- يتجاهل الأماكن المحدثة.
- يرسل Jobs المطلوبة فقط.
- يدعم Batch Size وResume عند الحاجة.
- لا يحمل كل الأماكن في الذاكرة دفعة واحدة.

## 26. Exact Cosine Search

تنشأ خدمة عامة الاسم:

```text
PlaceSemanticSearchService
```

ووظيفتها:

1. استقبال Query نصي.
2. طلب Query Embedding من `EmbeddingProvider`.
3. تحويل Array إلى PostgreSQL Vector.
4. تنفيذ Exact Cosine Search.
5. إرجاع الأماكن وSimilarity.

الاستعلام الأساسي:

```sql
SELECT place_id,
       1 - (embedding <=> CAST(? AS vector)) AS similarity
FROM place_embeddings
WHERE status = 'active'
ORDER BY embedding <=> CAST(? AS vector)
LIMIT ?
```

يمكن إضافة Filters آمنة مثل:

```text
city
governorate
category
budget_tier
status
safety_status
```

لا يضاف HNSW في هذه المرحلة.

## 27. واجهة البحث الدلالي

يمكن إنشاء:

```php
interface PlaceSemanticSearch
{
    public function search(
        string $query,
        int $limit = 20,
        array $filters = []
    ): Collection;
}
```

المخرجات:

```text
place_id
semantic_similarity
model_name
model_version
retrieval_method = exact_cosine
```

لا تحتوي الخدمة على Conversation Context أو Intent Extraction أو Chat Response
أو Session Memory.

## 28. Fallback عند توقف FastAPI

عند توقف FastAPI:

- تبقى Places وAuthentication تعمل.
- يبقى Recommendation Scoring التقليدي يعمل.
- تدخل Embedding Jobs في Retries.
- يعيد Semantic Search خطأ مضبوطاً أو Fallback موثقاً حسب Endpoint.
- تبقى النسخة `active` السابقة صالحة.
- لا يفشل Laravel عند الإقلاع بسبب عدم جاهزية FastAPI.

تعتمد خدمة Laravel عند بدء التشغيل على PostgreSQL فقط، ويعالج Queue Worker توقف
FastAPI عبر Retries.

## 29. Scheduler داخل Docker

تشغل خدمة مستقلة:

```bash
php artisan schedule:work
```

وتستخدم Laravel Image نفسها. لا يشغل أكثر من Scheduler واحد في البيئة إلا إذا
كانت الأوامر تستخدم آليات منع التكرار.

يمكن أن يستخدم لاحقاً لتنظيف Failed Embeddings أو اكتشاف Pending قديمة أو فحص
الاتساق، دون توسيع النطاق إلا للمهام المطلوبة فعلياً لإغلاق المرحلة.

## 30. إعدادات البيئة

### Laravel

```env
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost

DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=rehlati_ai
DB_USERNAME=rehlati_app
DB_PASSWORD=

QUEUE_CONNECTION=database

AI_SERVICE_URL=http://ai-service:8000
AI_SERVICE_KEY=
AI_SERVICE_TIMEOUT=60
AI_EMBEDDING_CONTRACT=embedding_v1
AI_EMBEDDING_DIMENSIONS=1024
```

### FastAPI

```env
AI_SERVICE_KEY=
AI_MODEL_NAME=BAAI/bge-m3
AI_MODEL_VERSION=
AI_MODEL_DIMENSIONS=1024
AI_CONTRACT=embedding_v1
HF_HOME=/models/huggingface
```

داخل Docker لا تستخدم Laravel:

```env
DB_HOST=127.0.0.1
AI_SERVICE_URL=http://127.0.0.1:8000
```

## 31. `.dockerignore`

يضاف على الأقل:

```text
.git
.github
.env
.env.*
!.env.docker.example
!.env.production.example
node_modules
vendor
.venv
.venv-*
__pycache__
.pytest_cache
storage/logs/*
storage/framework/cache/*
storage/framework/sessions/*
storage/framework/views/*
ai_service/.venv
ai_service/models
coverage
.idea
.vscode
```

يجب التأكد أن الاستبعاد لا يمنع بناء المشروع أو تشغيل الاختبارات.

## 32. فصل Development وProduction

### Development

```text
PostgreSQL on localhost:5433
FastAPI on localhost:8000
Source code mounts
Debug logging
Optional Python reload
```

### Production

```text
APP_DEBUG=false
Nginx only public service
PostgreSQL internal only
FastAPI internal only
No source bind mounts
Immutable application images
Restart policies
Persistent PostgreSQL volume
Persistent model cache
Secrets outside Git
```

## 33. النشر على الخادم

متطلبات الخادم:

```text
Docker Engine
Docker Compose
Git or Container Registry access
```

الخطوات:

```bash
git pull
docker compose -f compose.yaml -f compose.prod.yaml build
docker compose -f compose.yaml -f compose.prod.yaml up -d postgres ai-service
docker compose -f compose.yaml -f compose.prod.yaml run --rm laravel php artisan migrate --force
docker compose -f compose.yaml -f compose.prod.yaml up -d
docker compose -f compose.yaml -f compose.prod.yaml exec laravel php artisan optimize
docker compose -f compose.yaml -f compose.prod.yaml exec laravel php artisan queue:restart
```

يجب استخدام Readiness Checks وعدم افتراض أن PostgreSQL أو BGE-M3 أصبحا جاهزين
فور بدء الحاويات.

## 34. النسخ الاحتياطي والاستعادة

تشمل خطة النسخ الاحتياطي:

```text
PostgreSQL database
production environment secrets
uploaded files, if applicable
```

المسار المقترح:

```text
pg_dump
-> compressed backup
-> external location
-> retention policy
```

Docker Volume ليست Backup. يجب اختبار Restore مرة واحدة على الأقل قبل اعتبار
إعداد الإنتاج موثوقاً، مع توثيق الأمر والمدة والنتيجة.

## 35. اختبارات Laravel السريعة

يمكن إبقاء الاختبارات السريعة على SQLite وتشغيلها داخل Laravel Container:

```bash
docker compose -f compose.yaml -f compose.dev.yaml run --rm laravel php artisan test
```

`136 tests / 516 assertions` هو خط الأساس وقت كتابة هذه الخطة، وليس رقماً
نهائياً ثابتاً بعد إضافة الاختبارات الجديدة.

## 36. PostgreSQL Integration Tests

تعمل ضد `postgres-test` وتختبر:

- تفعيل pgvector.
- إنشاء `vector(1024)`.
- إدخال متجه صالح.
- رفض متجه بطول غير صحيح.
- رفض القيم غير المحدودة.
- قراءة المتجه.
- Partial Unique Index.
- وجود نسخة `active` واحدة.
- Exact Cosine Search.
- Transaction تبديل النسخ.
- الحفاظ على النسخة القديمة عند الفشل.

## 37. اختبارات FastAPI

تتضمن:

- `/health/live`.
- `/health/ready`.
- رفض Service Key غير صحيح.
- قبول Service Key صحيح.
- صحة Contract.
- إعادة `dimensions = 1024`.
- Batch Embedding.
- رفض Request فارغ.
- رفض نصوص تتجاوز الحدود.
- Timeout Handling من Laravel.
- Smoke Test حقيقي باستخدام BGE-M3.

يمكن استخدام Fake Provider في Unit Tests، لكنه لا يغني عن Smoke Test الحقيقي.

## 38. اختبار Queue Failure الحقيقي

السيناريو:

1. تشغيل PostgreSQL وLaravel وQueue.
2. إيقاف `ai-service`.
3. تحديث Place أو إرسال Job.
4. التحقق من المحاولات الثلاث وسياسة Backoff.
5. التحقق من انتقال Job إلى `failed_jobs`.
6. التحقق من بقاء النسخة `active` السابقة.
7. تشغيل `ai-service`.
8. تنفيذ:

   ```bash
   php artisan queue:retry <job-id>
   ```

9. التحقق من نجاح Job.
10. التحقق من تحول الجديدة إلى `active` والقديمة إلى `superseded`.

## 39. اختبار التحديث التلقائي

تختبر تغييرات:

```text
Place field update
PlaceTag update
PlaceDemographic update
```

ويتحقق من:

- Dispatch بعد Commit.
- Dispatch واحد فعلياً.
- تغير `content_hash`.
- عدم إعادة التوليد إذا لم يتغير المحتوى الدلالي.
- عدم Dispatch عند تغيير حقل غير دلالي.
- نجاح إعادة التوليد.
- بقاء النسخة القديمة عند الفشل.

## 40. اختبار Exact Cosine Search

تنشأ بيانات دلالية معروفة، مثل:

```text
مكان تاريخي أثري
مطعم بحري
حديقة طبيعية
مركز تسوق
```

ثم يبحث عن:

```text
أريد زيارة موقع أثري قديم
```

يجب أن يظهر المكان التاريخي ضمن النتائج الأولى. يثبت الاختبار المسار:

```text
Query text
-> FastAPI
-> vector(1024)
-> pgvector exact search
-> expected place
```

## 41. اختبار E2E الكامل داخل Docker

السيناريو:

```text
Place created or updated
-> Observer detects semantic change
-> afterCommit dispatch
-> embeddings Queue
-> Queue Worker
-> FastApiEmbeddingProvider
-> ai-service
-> BGE-M3
-> vector(1024)
-> pending embedding saved
-> transaction activates new version
-> previous version superseded
-> PlaceSemanticSearch
-> Exact Cosine Search
-> expected place returned
```

يجب تنفيذ هذا السيناريو وجميع الخدمات تعمل داخل Docker.

## 42. معيار اكتمال Dockerization

لا يعتبر التطبيق Dockerized بالكامل إلا بعد نجاح السيناريو على جهاز أو خادم
جديد:

```text
Install Docker
-> clone project
-> create local environment file
-> docker compose build
-> docker compose up
-> run migrations
-> Laravel responds
-> PostgreSQL healthy
-> pgvector available
-> FastAPI ready
-> BGE-M3 loaded
-> Queue Worker running
-> Scheduler running
-> Embedding Job succeeds
-> vector(1024) stored
-> Exact Cosine Search succeeds
```

## 43. معيار إغلاق المرحلة الخامسة

لا توسم المرحلة الخامسة كمكتملة إلا بعد نجاح:

```text
PostgreSQL 18 + pgvector inside Docker
Laravel inside Docker
Nginx inside Docker
Queue Worker inside Docker
Scheduler inside Docker
FastAPI inside Docker
vector(1024)
Real BGE-M3
EmbeddingProvider contract
Database Queue + retries
Automatic embedding refresh
Active version transaction safety
Exact Cosine Search
SQLite fast tests
PostgreSQL integration tests
FastAPI smoke test
Docker E2E test
Laravel test suite passing
Backup and restore procedure documented and tested
```

## 44. المهام اللاحقة المنفصلة

بعد إغلاق المرحلة الخامسة تنشأ مهام مستقلة لـ:

```text
Phase 6
HNSW evaluation
Candidate generation
Hybrid ranking
Recommendation metrics
A/B testing
Old RecommendationService cleanup
Conversation integration
Production monitoring
Managed PostgreSQL migration
Redis evaluation
```

### ربط المحادثة لاحقاً

تنشأ مهمة مستقلة:

```text
Integrate Final Conversation Layer with Place Semantic Search
```

متطلباتها السابقة:

```text
Teammate conversation branch merged
Conversation contracts stabilized
Intent extraction finalized
Context ownership finalized
PlaceSemanticSearch available
EmbeddingProvider available
Recommendation result contract stabilized
```

تكون طبقة المحادثة مسؤولة عن فهم الرسائل والسياق والجلسات وتوليد الرد، بينما
تكون طبقة التوصية والبحث الدلالي مسؤولة عن استرجاع الأماكن والتشابه الدلالي
والتخصيص والجودة والشعبية والتنوع والمرشحين النهائيين.

## 45. النتيجة المعمارية

```text
Laravel
= Core system, business logic, recommendations, and data management

FastAPI
= BGE-M3 and embedding generation only

PostgreSQL + pgvector
= Vector storage and Exact Cosine Search

Queue Worker
= Heavy embedding work and retries

Nginx
= The only public entry point

Docker Compose
= Runs and connects all system components

Conversation Layer
= Out of scope and integrated later through a separate task
```

## 46. المخرجات النهائية المتوقعة

ينتهي تنفيذ هذه الخطة ببيئة تدعم:

```text
Dockerized Laravel + Nginx
PostgreSQL 18 + pgvector
FastAPI + BGE-M3
Database Queue + Scheduler
vector(1024)
Automatic embedding refresh
Exact Cosine Search
PostgreSQL/FastAPI/Docker E2E tests
Production deployment and backup procedure
```

تبقى حالة هذه الوثيقة `Draft - Operational verification pending` إلى أن تنجح
كل بوابات الإغلاق التشغيلي، وبعدها فقط يمكن تحديث حالة المرحلة الخامسة في
الـRoadmap ضمن تغيير منفصل.
