# خطة استعادة مشروع Rehlati AI

آخر تحديث: 19 يوليو 2026

هذه وثيقة تشغيلية مؤقتة للمرحلة `STAB`. لا تُحذف قبل استعادة المشروع وتشغيل الاختبارات، لكنها ليست جزءًا من المعمارية طويلة العمر.

## الحالة التي تم رصدها

- الفرع الحالي كان `main` عند commit `8ae135c`.
- التغييرات الأساسية المفقودة موجودة في commit `23a852e`، وهو يحتوي على طبقة التفاعلات و`BehaviorAnalyzer` و`InteractionService` وملفات أخرى.
- توجد نسخة Stash باسم `stash@{0}` مبنية على `23a852e` وتحتوي على تطوير خوارزميات التوصية القابلة للتهيئة.
- توجد ملفات Unmerged في Controller ومحرك واختبارات التوصية وRoutes وSwagger المولد.
- توجد تعديلات مصادقة محلية يجب الحفاظ عليها، و`OTPService` يحتاج دمجًا يدويًا لأنه تغير في أكثر من مصدر.

ملاحظة: اسم `stash@{0}` قد يتغير عند إنشاء Stash جديد. قبل التنفيذ، استخدم `git stash list` ووثّق Hash الخاص بالـStash المطلوب بدل الاعتماد على ترتيبه فقط.

## قواعد الأمان

- لا تستخدم `git reset --hard` أو `git checkout .` أو `git clean`.
- لا تستخدم `git stash pop`؛ استخدم `git stash apply` حتى تبقى نسخة الإنقاذ.
- لا تعمل داخل مجلد المشروع المتعارض مباشرة؛ استخدم Worktree منفصلًا.
- لا تحذف المشروع القديم أو الـStash قبل نجاح جميع معايير الاستعادة.
- لا تدمج `storage/api-docs/api-docs.json` يدويًا؛ أعد توليده بعد استقرار annotations.

## خطوات الاستعادة

1. تحقق من المراجع الحالية:

```powershell
git status
git stash list
git log --oneline --decorate --graph --all -12
```

2. أنشئ مرجع إنقاذ وWorktree مستقلًا من الـCommit المستقر:

```powershell
git branch rescue/recommendation-base 23a852e
git worktree add ..\rehlati-ai-recovery -b stabilization/recover 23a852e
```

3. انتقل إلى Worktree الجديد وطبّق الـStash من دون حذفه:

```powershell
cd ..\rehlati-ai-recovery
git stash apply 'stash@{0}'
```

4. انقل تعديلات المصادقة المحلية بعناية. الملفات المعروفة:

```text
app/Http/Controllers/API/AuthController.php
app/Models/User.php
app/Services/ImageUploadService.php
app/Services/OTPService.php
database/factories/UserFactory.php
tests/Feature/AuthTest.php
database/migrations/2026_07_17_000001_add_profile_fields_to_users_table.php
PROJECT_ROADMAP.md
docs/recovery-plan.md
```

لا تنسخ `OTPService.php` فوق النسخة الأخرى مباشرة؛ ادمج دعم قنوات OTP وسلوك بيئة الاختبار مع تغييرات النسخة المستعادة.

5. راجع Route Inventory وتأكد أن كل Controller وMethod موجودان.

6. قارن `RecommendationService` و`RecommendationScoringEngine`، وانقل الوظائف المطلوبة قبل اعتماد محرك واحد.

7. أعد توليد Autoload ونظف Cache ثم تحقق:

```powershell
composer dump-autoload
php artisan optimize:clear
php artisan route:list
php artisan migrate:fresh --seed
php artisan test
php artisan l5-swagger:generate
php artisan test
git status
```

يجب تشغيل `migrate:fresh --seed` على قاعدة تطوير أو اختبار قابلة للمسح فقط، وليس على قاعدة تحتوي بيانات مطلوبة.

## معيار الإغلاق

- لا توجد ملفات Unmerged.
- Route List يعمل وكل Route يشير إلى Class وMethod موجودين.
- قاعدة اختبار نظيفة تُبنى وتُملأ بنجاح.
- جميع اختبارات Laravel ناجحة.
- Swagger يتولد ويحتوي OpenAPI صالحًا.
- Auth وPlaces وInteractions وRecommendations تعمل في اختبارات Feature.
- تم إنشاء Commit واضح على فرع `stabilization/recover`.
- لم تُحذف نسخة الإنقاذ إلا بعد مراجعة النتيجة واعتمادها.

بعد تحقق هذه الشروط، تُحدّث مهام `STAB` في `PROJECT_ROADMAP.md` وتُسجل Hash النسخة المستقرة الجديدة هنا.
