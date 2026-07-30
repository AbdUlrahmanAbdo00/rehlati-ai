# Container Deployment and Chat Layer Guide

آخر تحديث: 25 يوليو 2026

هذا الملف يشرح كيف تم بناء الحاويات الحالية في المشروع، كيف ترفع المشروع إلى GitHub ثم تنشره على السيرفر باستخدام Docker، وأين يجب أن توضع طبقة المحادثة وكيف تتواصل مع Laravel.

## 1. ما هي الحاويات الحالية وكيف تم إنشاؤها

### Laravel

حاوية Laravel مبنية من `docker/php/Dockerfile`.

الملامح الأساسية:

- الصورة الأساسية هي `php:8.2-fpm-bookworm`.
- يتم تثبيت امتدادات PHP المطلوبة مثل `pdo_pgsql`, `pgsql`, `pcntl`, `bcmath`, `zip`, `mbstring`, و`opcache`.
- يتم استخدام Multi-stage Build:
  - Stage خاصة بـ Composer.
  - Stage نهائية runtime.
- يتم تثبيت اعتماديات Composer داخل الصورة.
- يتم نسخ المشروع إلى `/var/www/html`.
- يتم تشغيل Laravel عبر `php-fpm`.

هذا يعني أن Laravel هو قلب المشروع:

- المصادقة.
- الأماكن.
- التوصيات.
- التفاعلات.
- الجلسات.
- الخطط.
- الربط مع PostgreSQL وAI service.

### Nginx

حاوية Nginx مبنية من `docker/nginx/Dockerfile`.

الملامح الأساسية:

- الصورة هي `nginx:1.28-alpine`.
- يتم نسخ إعدادات Nginx من `docker/nginx/default.conf`.
- يتم تقديم الملفات الثابتة من `public`.
- يتم تمرير ملفات PHP إلى `laravel:9000`.
- يتم حظر الملفات المخفية.

Nginx هو بوابة الدخول الوحيدة من الخارج في الإنتاج.

### PostgreSQL + pgvector

قاعدة البيانات تستخدم صورة `pgvector/pgvector:0.8.2-pg18`.

الملامح الأساسية:

- يتم تفعيل امتداد `vector` عبر `docker/postgres/init.sql`.
- يتم ربط البيانات الدائمة في Volume اسمه `postgres_data`.
- في التطوير يتم كشف المنفذ الخارجي `5433`.
- داخل Docker تتواصل الخدمات مع `postgres:5432`.

هذه هي قاعدة البيانات الرسمية للمشروع، وهي مسؤولة عن:

- تخزين البيانات الأساسية.
- تخزين `place_embeddings`.
- تخزين الجداول التشغيلية و`jobs`.

### خدمة الذكاء الاصطناعي `ai-service`

هذه الحاوية مبنية من `docker/python/Dockerfile`.

الملامح الأساسية:

- Python 3.12.
- FastAPI.
- `SentenceTransformer` مع `BAAI/bge-m3`.
- تخزين النموذج داخل Volume مشترك `huggingface_cache`.
- تشغيل الخدمة على المنفذ الداخلي `8000`.
- في التطوير يمكن الوصول إليها عبر `localhost:8000`.

يوجد أيضًا خدمة مساعدة اسمها `model-downloader`:

- وظيفتها تنزيل BGE-M3 مرة واحدة داخل الـVolume.
- ثم يقرأه `ai-service` من نفس الـVolume.
- هذا يمنع إعادة التنزيل كل مرة.

### Queue وScheduler

الخدمات `queue` و`scheduler` تستخدم صورة Laravel نفسها.

الفرق فقط في أمر التشغيل:

- `queue` يشغل `php artisan queue:work`.
- `scheduler` يشغل `php artisan schedule:work`.

هذا التصميم جيد لأنه يبقي كل منطق Laravel في صورة واحدة موحّدة.

## 2. كيف ترفع المشروع على GitHub بشكل صحيح

### ما الذي يجب رفعه

- كود Laravel.
- كود `ai_service`.
- مجلد `docker`.
- ملفات `compose.yaml`, `compose.dev.yaml`, `compose.prod.yaml`.
- ملفات التوثيق داخل `docs`.
- ملفات المثال مثل `.env.example` و`.env.docker.example` و`.env.production.example`.

### ما الذي لا يجب رفعه

- أي ملف `.env` حقيقي.
- أي Secrets حقيقية مثل `APP_KEY` و`JWT_SECRET` و`AI_SERVICE_KEY`.
- مجلدات cache أو model downloads.
- `vendor` و`node_modules` و`.venv`.
- الملفات المؤقتة الناتجة من التشغيل المحلي.

### الخطوات العملية

1. تأكد من حالة الملفات:

```bash
git status
```

2. راجع أن التعديلات المطلوبة موجودة فقط.

3. أضف الملفات:

```bash
git add .
```

4. أنشئ commit واضح:

```bash
git commit -m "Add dockerized deployment and chat layer guide"
```

5. ادفع إلى GitHub:

```bash
git push origin <branch-name>
```

### ملاحظة مهمة

الحاويات لا تُرفع إلى GitHub كصور Docker جاهزة في هذا السيناريو المعتاد.

الذي يُرفع هو:

- Dockerfiles.
- Compose files.
- الكود.
- التوثيق.

ثم تُبنى الصور على السيرفر أو في CI/CD.

## 3. كيف تنشر المشروع على السيرفر باستخدام Docker

### المتطلبات على السيرفر

- Docker Engine.
- Docker Compose.
- وصول إلى GitHub أو Registry.
- ملف بيئة محلي على السيرفر مثل `.env.production`.

### التسلسل المقترح

1. اسحب المشروع:

```bash
git clone <repo-url>
cd rehlati-ai
```

2. أنشئ ملف البيئة المحلي على السيرفر من المثال.

3. شغّل البناء والإقلاع:

```bash
docker compose -f compose.yaml -f compose.prod.yaml up -d --build
```

4. شغّل migrations:

```bash
docker compose -f compose.yaml -f compose.prod.yaml run --rm laravel php artisan migrate --force
```

5. شغّل seeders فقط إذا كانت مطلوبة:

```bash
docker compose -f compose.yaml -f compose.prod.yaml run --rm laravel php artisan db:seed
```

6. تأكد أن الخدمات تعمل:

```bash
docker compose -f compose.yaml -f compose.prod.yaml ps
```

### ماذا يبقى ثابتًا على السيرفر

- Volume PostgreSQL.
- Volume Hugging Face للنموذج.
- ملفات البيئة المحلية.

### ماذا لا تفعل

- لا ترفع `.env` إلى GitHub.
- لا تعتمد على تنزيل النموذج في كل تشغيل.
- لا تكشف PostgreSQL أو FastAPI للعالم الخارجي إلا إذا كان ذلك مقصودًا.

## 4. أين يجب أن تكون طبقة المحادثة

### القرار المعماري المناسب

طبقة المحادثة الأفضل أن تكون **خارج Laravel** كخدمة مستقلة، خصوصًا إذا كانت ستتطور لاحقًا لتشمل:

- فهم intent.
- إدارة context.
- تلخيص الرسائل.
- استخراج entities.
- توليد استجابات لغوية.

في هذا المشروع، Laravel يجب أن يبقى:

- مصدر الحقيقة للبيانات.
- المسؤول عن الصلاحيات.
- المسؤول عن الحفظ الرسمي.
- المسؤول عن التوصيات والخطط.

أما طبقة المحادثة، فوظيفتها:

- فهم كلام المستخدم.
- تحويله إلى مدخلات منظمة.
- ثم إرسال هذه المدخلات إلى Laravel.

### لماذا لا نضعها داخل Laravel

- لأن المعالجة اللغوية أثقل من منطق CRUD العادي.
- لأن فصلها يسهل التطوير المستقبلي.
- لأنك قد تريد تغيير نموذج المحادثة لاحقًا دون لمس Laravel.
- لأن المحادثة قد تحتاج Python أو FastAPI أو أي محرك آخر مستقبلاً.

### كيف تتواصل مع Laravel

أفضل عقد تواصل هو HTTP JSON.

#### من جهة الواجهة

الواجهة الأمامية تتصل بـLaravel فقط.

#### من جهة طبقة المحادثة

طبقة المحادثة ترسل إلى Laravel:

- `intent`
- `query_text`
- `filters`
- `preferences`
- `confidence`
- `needs_clarification`
- `missing_fields`

#### من جهة Laravel إلى طبقة المحادثة

إذا احتجت Laravel أن يستدعي طبقة المحادثة، يكون ذلك عبر Internal API محمي:

- `POST /internal/chat/analyze`
- `POST /internal/chat/summary`

أو أي عقد آخر تقرره لاحقًا.

### قاعدة مهمة

لا تجعل المحادثة تكتب في الجداول الرسمية مباشرة.

الكتابة النهائية يجب أن تمر عبر Laravel حتى يبقى:

- التتبع واضحًا.
- التحقق موحدًا.
- التراخيص مضبوطة.
- السلوك قابلًا للاختبار.

## 5. الشكل المقترح للتكامل بين المحادثة وLaravel

### السيناريو الصحيح

1. المستخدم يرسل رسالة.
2. طبقة المحادثة تستخرج intent والسياق.
3. تعيد JSON منظم.
4. Laravel يقرر هل هذا:
   - توصية.
   - خطة زيارة.
   - سؤال توضيحي.
   - بحث عن مكان.
5. Laravel يستدعي:
   - `RecommendationScoringEngine`
   - أو `PlaceSemanticSearchService`
   - أو `VisitPlan` logic
6. النتيجة تعود إلى الواجهة.

### مثال مبسط للعقد

```json
{
  "intent": "recommendation",
  "query_text": "أريد مكان تاريخي هادئ في دمشق",
  "filters": {
    "city": "Damascus",
    "category": "historical"
  },
  "preferences": {
    "history": 0.9,
    "nature": 0.1,
    "family": 0.2
  },
  "confidence": 0.84,
  "needs_clarification": false
}
```

## 6. الخلاصة العملية

- الحاويات الحالية مبنية من Dockerfiles وCompose files داخل المشروع.
- GitHub يجب أن يحتوي على الكود وملفات التشغيل والتوثيق فقط.
- السيرفر يشغّل نفس `compose` مع ملف إنتاج محلي و`migrate`.
- طبقة المحادثة الأفضل أن تكون خدمة مستقلة، لا داخل Laravel.
- التواصل بين المحادثة وLaravel يجب أن يكون JSON عبر HTTP داخلي محمي.

إذا أردت، يمكن تحويل هذا الملف لاحقًا إلى نسخة أكثر رسمية باسم:

```text
docs/architecture-deployment-chat-contract.md
```

أو تقسيمه إلى ملفين:

- ملف للحاويات والنشر.
- وملف مستقل لعقد طبقة المحادثة.
