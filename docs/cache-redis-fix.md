# Redis Cache Fix

## المشكلة الحالية

كان `queue:work` في Laravel يفشل عند محاولة قراءة مفتاح إعادة التشغيل من جدول `cache` في PostgreSQL:

```text
SQLSTATE[42P01]: Undefined table: 7 ERROR: relation "cache" does not exist
```

هذا حدث لأن الإعداد الحالي كان يستخدم:

```env
CACHE_DRIVER=database
```

وبالتالي اعتمد Laravel على جدول `cache` داخل PostgreSQL. وعندما لم يكن هذا الجدول موجودًا، تعطلت عملية الـqueue قبل أن تكمل معالجة jobs الخاصة بالـembeddings.

## لماذا Redis هو الحل الأنسب الآن

Redis مناسب هنا لأنه:

- يفصل الكاش المؤقت عن PostgreSQL.
- يمنع اعتماد الـqueue worker على جدول `cache`.
- يحافظ على قاعدة البيانات الأساسية للمشروع للأماكن، التوصيات، المحادثات، والـembeddings.
- لا يتطلب تغيير `QUEUE_CONNECTION` من `database` في هذه المرحلة.

## ماذا سيُخزن في Redis

في هذا المشروع سيُستخدم Redis للكاش المؤقت فقط، مثل:

- مفاتيح Laravel cache.
- مفتاح `queue:restart` الذي يراقبه worker.
- أي data مؤقتة مستقبلية مثل نتائج محسوبة أو rate limits.

ولن يُستخدم لتخزين:

- الأماكن نفسها.
- embeddings نفسها.
- المحادثات الطويلة.
- الصور أو البيانات الدائمة.

## ما الذي تم تغييره

- إضافة خدمة Redis إلى Docker Compose.
- تغيير `CACHE_DRIVER` إلى `redis`.
- ضبط `REDIS_HOST=redis` داخل Docker.
- الإبقاء على `QUEUE_CONNECTION=database`.

## النتيجة المتوقعة

بعد هذا التعديل:

- يتوقف Laravel عن طلب جدول `cache` من PostgreSQL.
- يعمل `queue:work` بشكل طبيعي.
- تعود jobs الخاصة بالـembeddings إلى التنفيذ.
- تتحول embeddings الناجحة إلى `active`.

## أوامر التحقق

```bash
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml up -d
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml logs -f queue
docker compose --env-file .env.docker -f compose.yaml -f compose.dev.yaml exec laravel php artisan tinker
```

ثم تحقق من:

```php
DB::table('place_embeddings')->where('status', 'active')->count();
DB::table('failed_jobs')->count();
```
