# خطة مشروع Rehlati AI وحالة التنفيذ

آخر تحديث: 19 يوليو 2026

نسخة الوثيقة: 2.2

هذه الوثيقة هي المرجع العملي للمشروع. تُحدّث بعد إنهاء كل مهمة، ويجب ألا يُعد أي بند منجزًا إلا بعد اكتمال الكود والاختبارات وتوثيق Swagger.

## 1. الرؤية والقرار المعماري

الهدف هو بناء منصة سياحية تدعم اكتشاف الأماكن في سوريا، وتقدم توصيات شخصية، ومحادثة ذكية، وخطط زيارة قابلة للحفظ والتعديل والمشاركة.

المعمارية المستهدفة تتكون من خدمتين واضحتين:

```text
React / Mobile Client
        |
        v
Laravel API
  - Authentication and authorization
  - Data ownership and validation
  - Places, users, interactions, conversations, and plans
  - Recommendation orchestration and baseline fallback
        |
        v
Python AI Service (FastAPI)
  - Embeddings and semantic retrieval
  - Personalized ranking and diversity
  - Conversation intent extraction
  - Visit-plan optimization
  - Offline algorithm evaluation
```

القواعد المعمارية الثابتة:

- الواجهة تتصل بـ Laravel فقط، ولا تتصل بخدمة Python مباشرة.
- Laravel هو مصدر الحقيقة، ويحفظ الكيانات الرسمية والنتائج النهائية.
- Python يحسب النتائج الذكية ويعيد IDs ودرجات وأسبابًا منظمة، ولا يعيد بيانات المكان الرسمية كاملة.
- Python يحسب مشتقات الذكاء مثل Embeddings، بينما يتحكم Laravel في وقت إنشائها وربطها بالكيانات الرسمية.
- محرك Laravel الحالي يبقى Baseline قابلًا للتفسير وFallback عند تعطل Python.
- `Visit Plan` يختلف عن `Tourist Trip`: الخطة برنامج شخصي للأماكن والأوقات، أما الرحلة السياحية المستقبلية فلها مرشد وحجوزات وسعة وسعر.

## 2. معنى حالات التنفيذ

- `[x]` منجز: الكود موجود ومتكامل ومختبر وموثق.
- `[~]` جزئي: توجد قاعدة أو أجزاء من الميزة، لكنها ليست مكتملة للاستخدام النهائي.
- `[!]` متعطل: يوجد كود، لكن تعارض دمج أو اعتماد مفقود يمنع اعتباره صالحًا حاليًا.
- `[ ]` غير منفذ.

## 3. الوضع الحالي الفعلي

### عوائق يجب حلها أولًا

- `[x]` تم حل تعارضات Git واستعادة `BehaviorAnalyzer` و`InteractionService` وواجهات تتبع التوصية.
- `[x]` تم دمج `feature/user-profile-favorites-reviews` في `main` والتحقق من `route:list` وSwagger والاختبارات.
- `[~]` توجد APIs جديدة للمفضلة والمحادثة والخطط، لكنها ليست كلها مربوطة بعد بطبقة تسجيل السلوك عبر `InteractionService`.
- `[~]` يوجد محركان للتوصية: `RecommendationService` القديم و`RecommendationScoringEngine` الجديد. المسار المعتمد حاليًا هو `RecommendationScoringEngine`، ويجب إبقاء القديم Legacy أو إزالته لاحقًا بعد التأكد من عدم استخدامه.

### ما تم إنجازه أو تأسيسه

- `[x]` فصل المصادقة إلى `login` و`register` و`verify-otp` و`me`.
- `[x]` دعم التسجيل بالبريد أو رقم الهاتف أو كليهما مع اختيار قناة OTP عند إدخالهما معًا.
- `[x]` إضافة الاسم والعمر والجنس والصورة الشخصية إلى بيانات الحساب.
- `[x]` إنشاء Place API غنية تشمل بيانات المكان المركبة والصور والتصنيفات والدرجات.
- `[x]` توفير البحث وعرض القائمة والتفاصيل، مع إدارة إضافة واعتماد الأماكن للمشرف.
- `[x]` وجود تفضيلات صريحة للمستخدم وواجهات لقراءتها وتحديثها.
- `[x]` وجود جدول `user_interactions` ونموذج `UserInteraction` وأنواع تفاعل مخصصة للتوصية.
- `[x]` وجود إعدادات لثلاث نسخ من خوارزمية التوصية Rule-Based وأوزان قابلة للتعديل.
- `[x]` وجود `RecommendationScoringEngine` مع `score_breakdown` وفلاتر وCold Start و endpoint لعرض الخوارزميات.
- `[x]` وجود Seeder تجريبي واختبارات للتوصيات وسيناريوهات المستخدم التاريخي والطبيعي وCold Start.
- `[x]` وجود APIs للمحادثة: جلسات ورسائل محفوظة داخل Laravel.
- `[x]` وجود APIs للخطط الشخصية `plans` مع إنشاء وتعديل وحذف ونسخ ومشاركة وتصدير PDF.
- `[~]` Favorites API موجودة، لكنها تستخدم `UserInteraction` مباشرة بصيغة `action=save` وتحتاج توحيدها مع `InteractionService`.
- `[x]` Swagger تم توليده بعد الاستقرار.

### طبقة المحادثة الحالية في `ai_layer`

- `[~]` يوجد Prototype مستقل في `C:\projects\new\REALPROJECT\4year\ai_layer` يعمل بقواعد عربية ومفردات سورية وخليجية وفصحى.
- `[x]` التدفق مقسم إلى Cleaner وIntent Classifier وEntity Extractor وState Manager وValidator وRouter.
- `[x]` يدعم حاليًا ثلاث نيات: `plan_trip`, `recommendation`, و`ask_question`.
- `[x]` يستخرج الوجهة والمدة والميزانية والاهتمامات ونوع المجموعة والوتيرة والموسم.
- `[~]` يدعم محادثة متعددة الرسائل، لكن الحالة محفوظة في Dictionary داخل ذاكرة عملية Python وتُفقد عند إعادة التشغيل.
- `[~]` توجد اختبارات كثيرة للأجزاء والسيناريوهات، لكنها Scripts بطباعة Pass/Fail وليست مجموعة Pytest ذات Exit Code موثوق.
- `[!]` `server.py` يستخدم `HTTPServer` تجريبيًا، وCORS مفتوحًا، ولا توجد مصادقة خدمة أو Pydantic أو Health Endpoints أو إعداد نشر.
- `[!]` `router.py` يعيد أسماء وحدات فقط؛ وحدات التوصية والتخطيط والأسئلة ما تزال Stubs ولا تستدعي Laravel أو المحركات الفعلية.
- `[!]` يتم تطبيق Defaults قبل فحص الحقول الناقصة، ولذلك قد تُخفى أسئلة المجموعة والوتيرة والميزانية.
- `[!]` يتم استبدال Intent في كل رسالة؛ جواب متابعة مثل "دمشق" قد يحول جلسة `plan_trip` إلى `ask_question`.
- `[!]` يتم حفظ رسالة المستخدم فقط داخل History في التدفق الرئيسي، ولا تُحفظ رسالة المساعد أو ملكية المستخدم أو سجل دائم.
- `[!]` أسماء الميزانية والاهتمامات والمدن ليست موحدة بعد مع Enums وحقول Laravel وPlace Scores.

القرار: نعيد استخدام منطق هذه الطبقة كـ`Deterministic Conversation Baseline`، ونحوّله إلى جزء من خدمة FastAPI الداخلية بدل إعادة بنائه أو استبداله مباشرة بـLLM.

## 4. تغطية المتطلبات الوظيفية

| المتطلب | الحالة | الوضع الحالي وما ينقص |
|---|---:|---|
| FR-01 الحساب وتسجيل الدخول | `[x]` | Login/Register/OTP/Me موجودة. يلزم لاحقًا مراجعة سياسة انتهاء وتجديد الجلسات فقط. |
| FR-02 الملف الشخصي والاهتمامات | `[x]` | بيانات عامة وتفضيلات وProfile API موجودة. يلزم لاحقًا تحسين إدارة حذف/استبدال الصورة فقط. |
| FR-03 البحث عن الأماكن | `[x]` | البحث والقائمة والفلاتر الأساسية موجودة. يلزم اختبار الأداء والفهارس عند زيادة البيانات. |
| FR-04 تفاصيل المكان | `[x]` | تفاصيل غنية وصور وموقع وساعات ودرجات متوفرة. |
| FR-05 التقييم والتعليق | `[~]` | جدول التقييمات موجود؛ تنقص CRUD API، التحقق من الملكية، وسياسة المراجعة. |
| FR-06 المفضلة | `[~]` | Favorites API موجودة، لكنها تحتاج توحيد التسجيل مع `InteractionService` وتسجيل `favorite_add/favorite_remove` بدل الاعتماد فقط على `action=save`. |
| FR-07 سجل المحادثات | `[x]` | جداول وجلسات ورسائل المحادثة موجودة، مع حفظ رسائل المستخدم والمساعد. ينقص لاحقًا ربط سياق المحادثة بالتوصية. |
| FR-08 التوصيات الذكية | `[x]` | Baseline Rule-Based مستقر ومختبر مع Behavior Profile وخوارزميات قابلة للتكوين. النظام الهجين مع Python ما زال مرحلة لاحقة. |
| FR-09 توليد خطة زيارة | `[~]` | CRUD للخطط الشخصية موجود، لكن توليد الخطة تلقائيًا من التوصيات/المحادثة لم ينجز بعد. |
| FR-10 عرض المسار على الخريطة | `[ ]` | ينقص ترتيب النقاط وبيانات المسار والتكامل مع مزود خرائط. |
| FR-11 تقييم الخطط | `[ ]` | ينقص جدول وAPI لتقييم الخطة المولدة. |
| FR-12 قوالب الخطط الشائعة | `[ ]` | ينقص مفهوم Template والنشر والترتيب حسب التقييم والاستخدام. |
| FR-13 إعادة استخدام الخطط | `[x]` | نسخ الخطة وتعديلها موجودان عبر Plans API. يلزم لاحقًا دعم القوالب العامة ومصدر النسخ بتفصيل أكبر. |
| FR-14 المشاركة وPDF وWhatsApp | `[~]` | رابط المشاركة وتصدير PDF موجودان. تنقص مشاركة WhatsApp المباشرة وتحسين صفحة الرابط العامة إن لزم. |
| FR-15 الإشعارات والتنبيهات | `[ ]` | ينقص Notifications وQueues والتفضيلات وجدولة الإرسال. |
| FR-16 العربية والإنجليزية | `[~]` | بعض البيانات تدعم اللغتين؛ ينقص توحيد Locale ورسائل التحقق والاستجابات والترجمات. |
| FR-17 إضافة الأماكن | `[x]` | إضافة المستخدم بحالة Pending وإضافة المشرف متوفرتان. |
| FR-18 إدارة المحتوى | `[~]` | اعتماد الأماكن موجود؛ تنقص مراجعة الصور والتقييمات والحذف/الإخفاء وسجل قرارات المشرف. |

## 5. نطاق الإصدارات

### MVP الضروري للمناقشة

- Authentication والملف الشخصي والتفضيلات الصريحة.
- Rich Places API والبحث وإدارة الأماكن.
- Favorites والتقييم الأساسي بوصفهما مصدرين مهمين للتفاعل.
- Interactions وImpressions وBaseline Recommendations.
- Hybrid Semantic Recommendations مع Cold Start وتفسير النتيجة.
- سجل محادثات دائم وتحليل Rule-Based للنية والسياق وربطه بالتوصية والخطة البسيطة.
- تقييم علمي قائم على Unit وScenario، ثم Offline عند توفر بيانات كافية.
- توليد خطة زيارة بسيطة Heuristic قابلة للحفظ.
- Swagger واختبارات ناجحة ومتطلبات غير وظيفية قابلة للقياس.

### النسخة الموسعة

- تحسين إجابات المحادثة وQA وإضافة LLM Fallback مضبوط عند انخفاض الثقة.
- تعديل ونسخ خطط الزيارة وتقييمها.
- عرض أساسي للخطة على الخريطة.
- دعم كامل للعربية والإنجليزية.
- رابط مشاركة آمن للخطة وإدارة محتوى أوسع.

### Future Work

- OR-Tools للتخطيط المتقدم.
- قوالب الخطط وPDF والإشعارات ومشاركة WhatsApp المتقدمة.
- الرحلات السياحية المنظمة والمرشدون والحجوزات والمدفوعات.
- الطقس وحركة المرور الفورية وLearning-to-Rank.

إذا كان بند مؤجل مطلوبًا رسميًا في وثيقة الجامعة، تُنفذ منه نسخة أساسية صغيرة ضمن النسخة الموسعة ويؤجل الجزء المتقدم فقط.

## 6. خارطة التنفيذ المعتمدة

### المرحلة 0: الاستعادة والتثبيت `[STAB]`

- [x] `STAB-01` إنشاء مرجع إنقاذ موثق قبل حل التعارضات.
- [x] `STAB-02` حفظ حالة العمل قبل الدمج واسترجاع الملفات المفقودة من مرجع الاستعادة.
- [x] `STAB-03` الحفاظ على تعديلات المصادقة ودمج الملفات التي تغيرت في أكثر من مصدر يدويًا.
- [x] `STAB-04` إنهاء جميع ملفات Git ذات الحالة Unmerged والتحقق من عدم وجود تعارضات.
- [x] `STAB-05` إعداد Route Inventory عملي عبر `php artisan route:list` بعد الدمج.
- [x] `STAB-06` استعادة خدمات وواجهات التفاعل المفقودة مثل `BehaviorAnalyzer` و`InteractionService`.
- [~] `STAB-07` مقارنة وظائف محركي التوصية تمت مبدئيًا، وما زال يلزم قرار نهائي حول إزالة `RecommendationService` القديم أو إبقائه Legacy.
- [~] `STAB-08` اعتماد `RecommendationScoringEngine` كـBaseline فعلي حاليًا، مع إبقاء المحرك القديم حتى التأكد من عدم استخدامه.
- [x] `STAB-09` إصلاح Factories وSeeders واختبارات التوصية وتشغيل الاختبارات الكاملة.
- [x] `STAB-10` إعادة توليد Swagger بعد الدمج.

معيار الانتهاء:

```text
git status لا يحتوي ملفات unmerged
php artisan route:list يعمل
php artisan migrate:fresh --seed يعمل في بيئة الاختبار
php artisan test ينجح بالكامل
php artisan l5-swagger:generate ينجح
جميع recommendation endpoints تعيد استجابة صحيحة
```

المرحلة مغلقة تشغيليًا. لا يمنع البندان `STAB-07` و`STAB-08` بدء العمل اللاحق، لكن يجب تنظيف المحرك القديم قبل أي توسع كبير في التوصية.

### المرحلة 1: توحيد إشارات السلوك وربط APIs الجديدة `[SIGNAL]`

- [x] `SIGNAL-01` تنفيذ Favorites API الأساسي.
- [x] `SIGNAL-02` توحيد Favorites API مع `InteractionService`: تسجيل `favorite_add` عند الإضافة و`favorite_remove` عند الإزالة بدل الكتابة المباشرة في `UserInteraction`.
- [x] `SIGNAL-03` تعديل `FavoriteController@index` حتى لا يعتمد فقط على `action=save`، بل يستخدم آخر حالة مفضلة أو جدول مفضلة مستقل إذا تقرر فصله لاحقًا.
- [x] `SIGNAL-04` تسجيل `place_view` عند `GET /api/places/{id}` للمستخدم المصادق فقط، مع منع التضخيم عبر `event_uuid` أو session window.
- [x] `SIGNAL-05` تسجيل `search` عند `GET /api/places/search` مع حفظ query والفلاتر في `metadata` من دون ربطها بمكان محدد.
- [x] `SIGNAL-06` تسجيل `itinerary_add` عند إضافة مكان إلى خطة، وتسجيل إشارة إزالة/تعديل مناسبة عند حذف مكان من خطة.
- [x] `SIGNAL-07` تسجيل `share` عند مشاركة خطة أو مكان أو نتيجة توصية، مع `source=plans.share` أو `source=places.share`.
- [x] `SIGNAL-08` ربط رسائل المحادثة التي تحتوي `place_id` أو `itinerary_id` بإشارات سلوك خفيفة مثل `place_view` أو `itinerary_add` حسب الفعل الفعلي، وليس بمجرد ذكر المكان في النص.
- [x] `SIGNAL-09` تنفيذ تقييم أساسي: إنشاء أو تحديث تقييم المستخدم، حذف تقييمه، وتقييم واحد لكل مستخدم ومكان.
- [x] `SIGNAL-10` تسجيل `rating_create` و`review_create` عبر `InteractionService` بعد نجاح عمليات التقييم والتعليق.
- [x] `SIGNAL-11` إعادة حساب Aggregate Rating للمكان بعد كل تغيير في التقييم، مع إبقاء قيم Google الأصلية وحساب متوسط موزون في `combined_rating`.
- [x] `SIGNAL-12` توثيق معنى كل تفاعل ووقت تسجيله ومصدره في Swagger وملف داخلي قصير.
- [x] `SIGNAL-13` اعتماد سياسة الإشارات السلبية: `favorite_remove` و`remove_from_plan` ليست كراهية، و`recommendation_skip` أو `not_interested` فقط هي إشارة رفض صريحة.
- [x] `SIGNAL-14` إضافة `event_uuid` مع Unique Constraint لكل Interaction وImpression لمنع التكرار عند Retry.
- [x] `SIGNAL-15` حفظ `source`, `metadata/context`, `duration_ms`, ووقت الحدث ضمن التفاعل.
- [x] `SIGNAL-16` إبقاء نقطة التسجيل الرسمية في `InteractionService` ونقل أي كتابة مباشرة في `UserInteraction` إليها.

معيار الانتهاء: كل أفعال المستخدم المهمة في Places/Favorites/Plans/Chat/Recommendations تولد إشارات صحيحة عبر `InteractionService` من دون تكرار أو تجاوز لملكية المستخدم.

### المرحلة 2: تثبيت Baseline وBehavior Profile `[BASE]`

- [x] `BASE-01` نقل أوزان التفاعلات إلى Config مع `interaction_weights_version`.
- [x] `BASE-02` إضافة Time Decay لتقليل أثر التفاعلات القديمة.
- [x] `BASE-03` بناء Interpretable Behavior Profile في Laravel مع عدد التفاعلات والثقة.
- [x] `BASE-04` اعتماد حالات `pure_cold_start`, `preference_cold_start`, و`behavioral_user`.
- [x] `BASE-05` تطبيق صيغة ترتيب مناسبة لكل حالة Cold Start.
- [x] `BASE-06` دعم الإشارات السلبية من دون مساواة الإزالة بالرفض الصريح.
- [x] `BASE-07` إضافة `score_breakdown` و`reason_codes` قابلة للترجمة.
- [x] `BASE-08` نقل التنوع إلى Re-ranking بسيط وحفظ `raw_rank` و`final_rank`.

معيار الانتهاء: المستخدم التاريخي والطبيعي والجديد يحصلون على نتائج منطقية ومختلفة وقابلة للشرح.

### المرحلة 3: القياس وObservability `[TRACK]` - مكتملة

- [x] `TRACK-01` إنشاء `recommendation_requests` مع نسخة الخوارزمية والأوزان والسياق والمدة وحالة Fallback.
- [x] `TRACK-02` إنشاء `recommendation_results` مع Raw/Final ranks وscores والتفاصيل والأسباب.
- [x] `TRACK-03` إبقاء النقر والحفظ والإضافة للخطة داخل `user_interactions` وربطها بطلب ونتيجة التوصية.
- [x] `TRACK-04` إضافة Impressions API لا يستدعى إلا عند ظهور العناصر فعليًا في الواجهة.
- [x] `TRACK-05` فرض `event_uuid` الفريد على دفعات Impressions وأحداث المستخدم.
- [x] `TRACK-06` استخدام `request_uuid` نفسه في Laravel والاستجابة والـLogs، وتجهيزه للتمرير دون تغيير إلى Python عند ربطها في المرحلة 4.
- [x] `TRACK-07` إضافة Structured Logs وLatency وError وFallback وCandidate metrics.
- [x] `TRACK-08` توسيع Demo Seeder إلى سيناريوهات تاريخ وطبيعة وعائلة وتصوير ومختلط وCold Start.

معيار الانتهاء: يمكن حساب CTR من Clicks/Impressions وإعادة تفسير أي نتيجة قديمة حتى بعد تغيير Config.

### المرحلة 4A: تأسيس خدمة Python `[PY]`

- [ ] `PY-01` نقل منطق `conversation_layer` إلى حزمة منظمة مع الحفاظ عليه كـDeterministic Baseline.
- [ ] `PY-02` استبدال `HTTPServer` بـFastAPI وإضافة `health/live`, `health/ready`, و`POST /internal/conversations/analyze`.
- [ ] `PY-03` منع اتصال React المباشر بـPython وإلغاء CORS العام وحماية الواجهات الداخلية بمفتاح خدمة.
- [ ] `PY-04` جعل التحليل Stateless: يستقبل الرسالة والسياق الحالي ويعيد Context Patch من دون حفظ جلسة رسمية.
- [ ] `PY-05` تعريف Pydantic Schemas وعقد `conversation_v1` بإصدار واضح:

```json
{
  "request": {
    "request_id": "uuid",
    "conversation_id": 15,
    "message": "بدي خطة 3 أيام بدمشق",
    "current_context": {},
    "locale": "ar"
  },
  "response": {
    "contract_version": "conversation_v1",
    "intent": "create_visit_plan",
    "intent_confidence": 0.9,
    "entity_patch": {},
    "context": {},
    "missing_fields": [],
    "next_action": "generate_visit_plan",
    "clarification_key": null
  }
}
```

- [ ] `PY-06` إصلاح Intent Continuity ومنع جواب المتابعة من استبدال النية النشطة بلا دليل صريح.
- [ ] `PY-07` فحص الحقول الناقصة قبل Defaults، واستخدام Default فقط للحقل الاختياري أو عند التخطي.
- [ ] `PY-08` توحيد Intents إلى `recommend_places`, `create_visit_plan`, `place_question`, `greeting`, `help`, و`reset_context`.
- [ ] `PY-09` توحيد Budget وGroup وInterests وCity/Governorate taxonomy مع Laravel وإرجاع Canonical Keys.
- [ ] `PY-10` فصل Context Extractor عن Response Builder واستخدام `clarification_key` بدل نص نهائي مثبت.
- [ ] `PY-11` تحويل Scripts الحالية إلى Pytest مع Assertions وExit Codes واختبارات Intent Drift وContract.
- [ ] `PY-12` إنشاء `InternalAiClient` موحد في Laravel مع عمليات منفصلة: `analyzeConversation()`, `generateEmbedding()`, `retrieveCandidates()`, و`healthCheck()`.
- [ ] `PY-13` تطبيق Timeouts وسياسات فشل منفصلة لكل عملية داخل `InternalAiClient` بدل Timeout واحد لكل خدمة Python.
- [ ] `PY-14` تعريف `error_v1` كعقد موحد للأخطاء بين Laravel وPython يتضمن `request_uuid`, `error_code`, `message_key`, `retryable`, و`details`.
- [ ] `PY-15` ضبط مصادقة خدمة Python: مفتاح من Environment فقط، عدم كتابته في Logs، مقارنة آمنة، دعم تدويره، ورفض أي طلب بلا `request_uuid`.

معيار الانتهاء: خدمة Python Stateless وآمنة، وعقد `conversation_v1` مختبر، وإعادة تشغيل Worker لا تؤثر في أي بيانات رسمية.

### المرحلة 4B: مراجعة وتكامل المحادثات في Laravel `[CHAT]`

- [x] `CHAT-01` جداول `chat_sessions` موجودة ومربوطة بالمستخدم.
- [x] `CHAT-02` جداول `chat_messages` موجودة وتدعم رسائل المستخدم والمساعد.
- [~] `CHAT-03` Policies والملكية موجودة مبدئيًا وتحتاج مراجعة نهائية مع سيناريوهات الخصوصية.
- [x] `CHAT-04` APIs الأساسية موجودة لإنشاء الجلسات وعرضها وحذفها وعرض الرسائل وإرسال رسالة.
- [~] `CHAT-05` حفظ الرسائل موجود داخل Laravel، لكن ربطه بعقد Python الجديد وتحليل السياق ما زال مطلوبًا.
- [ ] `CHAT-06` إضافة حالة فشل تحفظ رسالة المستخدم ولا تدعي فهمها عندما تتوقف خدمة Python.
- [ ] `CHAT-07` إضافة Contract Tests بين Laravel وPython وFeature Tests موسعة للملكية والخصوصية.

معيار الانتهاء: سجل المحادثة دائم وآمن ويعمل حتى بعد إعادة تشغيل Python، لكن تنفيذ إجراءات التوصية والخطة يبقى مؤجلًا حتى استقرار الوحدات المستهدفة.

### المرحلة 5: Embeddings داخل خدمة Python `[EMB]`

- [ ] `EMB-01` استخدام `InternalAiClient::generateEmbedding()` من Laravel بدل إنشاء عميل خاص بالـEmbeddings.
- [ ] `EMB-02` بناء نص ثنائي اللغة موحد لكل مكان وحساب `content_hash` منه.
- [ ] `EMB-03` تعريف `place_embedding_document_v1`: الاسم، الوصف، الفئة، التصنيفات، المدينة، المحافظة، السمات، نوع المجموعة المناسب، الموسم، الأنشطة، والكلمات المفتاحية المراجعة بشريًا.
- [ ] `EMB-04` منع إدخال التقييم الرقمي، عدد المراجعات، الشعبية، ساعات العمل، أو السعر المتغير داخل نص الـEmbedding؛ هذه Features للـRanking وليست معنى ثابتًا للمكان.
- [ ] `EMB-05` تحميل BGE-M3 مرة واحدة عند تشغيل الخدمة.
- [ ] `EMB-06` إنشاء `place_embeddings` منفصل عن `places` مع `place_id`, `model_name`, `model_version`, `embedding_dimension`, `embedding`, `content_hash`, `source_locale`, `status`, `failure_reason`, `attempt_count`, وTimestamps.
- [ ] `EMB-07` دعم الحالات `pending`, `active`, `failed`, و`superseded`، وضمان وجود نسخة `active` واحدة فقط لكل `(place_id, model_name, model_version)`.
- [ ] `EMB-08` الاحتفاظ بتاريخ النسخ عبر `content_hash` وعدم حذف آخر Embedding صالح قبل نجاح النسخة الجديدة.
- [ ] `EMB-09` عدم إعادة التوليد عندما لم يتغير Content Hash ودعم أكثر من نسخة للنموذج.
- [ ] `EMB-10` حفظ فشل التوليد مع `failure_reason` و`attempt_count` وعدم تعطيل تعديل المكان إذا فشل التوليد.
- [ ] `EMB-11` إعادة محاولة Job بعدد محدود ونقل الفشل النهائي إلى failed jobs أو حالة `failed` قابلة للمراجعة.
- [ ] `EMB-12` اعتماد وصول Python محدودًا: قراءة الجداول اللازمة للاسترجاع فقط، والكتابة فقط في جداول مشتقات الذكاء مثل `place_embeddings` وجداول التقييم Offline عند الحاجة.
- [ ] `EMB-13` منع Python من الكتابة في الجداول الرسمية مثل `places`, `users`, `user_interactions`, `plans`, و`chat_messages`.
- [ ] `EMB-14` إبقاء `user_preference_embeddings` خارج Hybrid V1 وتأجيله إلى Hybrid V2 بعد توفر حد أدنى من الإشارات عالية الثقة.
- [ ] `EMB-15` عدم استبدال Interpretable Behavior Profile في Laravel بأي Embedding.

معيار الانتهاء: توليد Embeddings قابل لإعادة الإنتاج والنسخ والـRollback، ولا يلوث جدول `places` بحقول مرتبطة بنموذج واحد.

### المرحلة 6: المرشحون والتوصية الهجينة `[HYBRID]`

شروط البدء:

```text
Baseline مستقر ومختبر
Interaction taxonomy مثبتة وتغطي الأفعال الأساسية
recommendation_requests وrecommendation_results جاهزان أو محددان بعقد واضح
place_embeddings متاحة بنسبة كافية من الأماكن المعتمدة
Python health checks ناجحة
Contract tests بين Laravel وPython ناجحة
```

- [ ] `HYBRID-01` اعتماد عقد `recommendation_v1` واختباره في Laravel وPython:

```json
{
  "request": {
    "contract_version": "recommendation_v1",
    "request_uuid": "uuid",
    "algorithm": "hybrid_semantic_v1",
    "query": "أماكن تاريخية هادئة",
    "context": {}
  },
  "response": {
    "contract_version": "recommendation_v1",
    "request_uuid": "uuid",
    "results": [
      {
        "place_id": 12,
        "semantic_score": 0.91,
        "candidate_sources": ["semantic"],
        "retrieval_rank": 3
      }
    ]
  }
}
```

- [ ] `HYBRID-02` بناء Candidate Generator يجمع Semantic وBehavior وExplicit Preference وPopular وExploration candidates.
- [ ] `HYBRID-03` اعتماد توزيع مرشحين أولي لا يخلط بين Candidate Quotas وأوزان الترتيب: 50% Semantic Context، 20% Behavioral، 15% Explicit Preferences، 10% Popular/Quality، 5% Exploration.
- [ ] `HYBRID-04` اعتبار Candidate Quotas أهدافًا مرنة لا حصصًا إلزامية، وإعادة توزيع النقص على Semantic وPopular مع تسجيل `planned_quota` و`actual_count`.
- [ ] `HYBRID-05` إزالة التكرار حسب `place_id` مع الاحتفاظ بكل `candidate_sources` للمكان نفسه.
- [ ] `HYBRID-06` تطبيق Hard Filters قبل Ranking: الحالة Approved/open، المدينة أو المحافظة المطلوبة، قيود الميزانية الصريحة، قيود الوصول، ومنع تكرار مكان مضاف للخطة عند الحاجة.
- [ ] `HYBRID-07` في Hybrid V1 ينفذ Python Query Embedding واستعلام pgvector بقراءة مباشرة محدودة من `place_embeddings` والجداول المسموح بها، ثم يعيد IDs ودرجات الاسترجاع ومصدر كل مرشح فقط.
- [ ] `HYBRID-08` تحميل PlaceResource الرسمي في Laravel وتنفيذ Ranking النهائي في Laravel ضمن Hybrid V1.
- [ ] `HYBRID-09` اعتماد Ranking Formula قابلة للتكوين، مثل: semantic relevance، behavioral match، explicit preference match، place quality، group match، season match، novelty، مع distance وnegative feedback penalties.
- [ ] `HYBRID-10` تطبيع جميع Features إلى مجال موحد قبل تطبيق الأوزان، وتوثيق طريقة التطبيع ضمن `feature_version`.
- [ ] `HYBRID-11` تعريف `quality_score` بطريقة تعالج قلة المراجعات، مثل Bayesian Average أو Weighted Rating بسيط بدل average rating وحده.
- [ ] `HYBRID-12` دعم صيغ مختلفة للحالات: `pure_cold_start`, `preference_cold_start`, و`behavioral_user`.
- [ ] `HYBRID-13` حفظ `weights_version`, `feature_version`, `candidate_strategy_version`, و`reranker_version` لكل طلب.
- [ ] `HYBRID-14` تطبيق Diversity Re-ranking بعد الترتيب وليس داخله، مع حفظ `raw_rank` و`final_rank` وتأجيل MMR.
- [ ] `HYBRID-15` استخدام exact cosine search في البيانات الصغيرة، وتفعيل HNSW فقط بعد قياس Recall وLatency والحاجة الفعلية للفهرس.
- [ ] `HYBRID-16` إطلاق Hybrid V2 لاحقًا بإضافة `user_preference_embeddings` وSemantic Personalized Ranking عند توفر حد أدنى من التفاعلات.
- [ ] `HYBRID-17` عدم إطلاق Hybrid V2 إلا بعد بوابة قرار: تحسن NDCG أو HitRate، عدم انخفاض Coverage بشدة، بقاء Latency ضمن الحد، عدم ارتفاع Fallback، وتوفر بيانات سلوك كافية.
- [ ] `HYBRID-18` الرجوع إلى Laravel Baseline عند Timeout أو 5xx أو فشل اتصال فقط، وعدم استخدام Fallback صامت لأخطاء 400/422 أو 401/403.
- [ ] `HYBRID-19` إضافة مرحلة مستقبلية `HYBRID V3 - Python Full Ranking` لنقل الـRanking النهائي إلى Python فقط إذا أثبت Hybrid V1/V2 الحاجة لذلك.

معيار الانتهاء: يقبل Hybrid V1 إذا حقق تحسنًا في Scenario أو Offline Evaluation، أو أثبت قدرة Semantic لا يقدمها Baseline من دون تراجع غير مقبول في الجودة والأداء، مع توثيق محدودية البيانات وعدم تعطل API العامة عند تعطل Python.

### المرحلة 7: التقييم العلمي `[EVAL]`

- [ ] `EVAL-01` Unit Evaluation لكل Scorer وقواعد Cold Start والتنوع.
- [ ] `EVAL-02` Scenario Evaluation باستخدام Demo Users وTop 5 متوقعة.
- [ ] `EVAL-03` Offline Evaluation زمني عند توفر Ground Truth كافٍ.
- [ ] `EVAL-04` حساب Precision وRecall وNDCG وHitRate وMRR للـOffline Evaluation.
- [ ] `EVAL-05` حساب CTR وSave Rate وAdd-to-Plan Rate للمقاييس المرصودة.
- [ ] `EVAL-06` حساب Latency وError وFallback وCoverage وDiversity وNovelty.
- [ ] `EVAL-07` مقارنة Rule-Based وHybrid V1 وHybrid V2 عند توفره.
- [ ] `EVAL-08` تقييم Candidate Sources منفصلة: Semantic وBehavior وExplicit Preference وPopular وExploration.
- [ ] `EVAL-09` التحقق من أن الإشارات السلبية الصريحة فقط، مثل `not_interested`، تؤثر بقوة وأن `favorite_remove` أو `remove_from_plan` ليست رفضًا صريحًا.
- [ ] `EVAL-10` إخراج تقرير يوضح محدودية البيانات ولا يقدم مقاييس غير مدعومة كحقائق.

معيار الانتهاء: يوجد تقرير قابل لإعادة الإنتاج يبين الفرق بين Baseline والنظام الهجين وحدود التقييم.

### المرحلة 8: خطة زيارة بسيطة ضمن MVP `[PLAN]`

- [ ] `PLAN-01` تثبيت معنى `Itinerary` أو إعادة تسميته إلى `VisitPlan` بوصفه خطة شخصية.
- [ ] `PLAN-02` تصميم الأيام والعناصر والأوقات مع Planner Version وحالة التوليد وسبب الفشل.
- [ ] `PLAN-03` إنشاء CRUD APIs مع Policies وملكية المستخدم والتحقق من ترتيب العناصر.
- [ ] `PLAN-04` اختيار الأماكن من التوصيات ومنع التكرار وتقسيمها على الأيام.
- [ ] `PLAN-05` احترام ساعات العمل ومدة الزيارة والميزانية وتقريب المسافات بـNearest Neighbor.
- [ ] `PLAN-06` حفظ الناتج الرسمي في Laravel وتسجيل `add_to_plan` و`remove_from_plan`.

معيار الانتهاء: يمكن توليد خطة بسيطة وحفظها وعرضها وتعديلها من دون مرشد أو حجز أو سعر رحلة منظمة.

### المرحلة 9A: تكامل المحادثة ضمن MVP `[CHAT-PROD]`

- [ ] `CHAT-PROD-01` ربط `recommend_places` بالـRecommendation Orchestrator بعد استقرار Hybrid.
- [ ] `CHAT-PROD-02` ربط `create_visit_plan` بالـHeuristic Planner بعد استقرار Visit Plan API.
- [ ] `CHAT-PROD-03` تسجيل `conversation_id`, `request_uuid`, ومصدر `conversation` في طلبات التوصية والتفاعلات.
- [ ] `CHAT-PROD-04` تطوير `place_question` من بيانات Places الموثوقة وإظهار عدم توفر المعلومة عند غيابها.

معيار الانتهاء: تستطيع جلسة محفوظة تنفيذ توصية أو إنشاء خطة عبر الوحدات الرسمية، مع تتبع الطلب وسياسة فشل واضحة.

### المرحلة 9B: النسخة الموسعة `[EXT]`

- [ ] `EXT-01` إضافة LLM Fallback مضبوط عند انخفاض الثقة أو لتحسين الصياغة، مع بقاء القرارات الحساسة Deterministic.
- [ ] `EXT-02` إضافة تلخيص للسياق الطويل من دون حذف الرسائل الأصلية.
- [ ] `EXT-03` إضافة نسخ الخطة وتقييمها وعرض أساسي لمسارها على الخريطة.
- [ ] `EXT-04` إضافة رابط مشاركة آمن للخطة وإكمال اللغتين وإدارة المحتوى.

### المرحلة 10: Future Work `[FUTURE]`

- [ ] `FUTURE-01` OR-Tools وMMR المتقدم وLearning-to-Rank.
- [ ] `FUTURE-02` قوالب الخطط وPDF والإشعارات وWhatsApp المتقدم.
- [ ] `FUTURE-03` الطقس وحركة المرور الفورية.
- [ ] `FUTURE-04` الرحلات المنظمة والمرشدون والجداول والسعة والحجوزات والمدفوعات.

لا تُدمج كيانات الرحلات المنظمة مع `VisitPlan`، ويمكن فقط استخدام الخطة لاحقًا كقالب لإنشاء رحلة.

## 7. المتطلبات غير الوظيفية ومعايير القياس

- [ ] `NFR-01` Security: لا وصول عام إلى Python، وتطبيق Authentication وAuthorization وPolicies على البيانات الخاصة.
- [ ] `NFR-02` Privacy: لا يصل المستخدم إلا إلى محادثاته وخططه، ولا تُكتب Tokens أو OTP أو بيانات حساسة في Logs.
- [ ] `NFR-03` Performance: Baseline p95 أقل من 500ms، وHybrid p95 أقل من ثانيتين في بيئة العرض المستهدفة.
- [ ] `NFR-04` Availability: لكل Capability سياسة فشل مستقلة ومختبرة، ولا يُستخدم Baseline كحل عام لكل أخطاء Python.
- [ ] `NFR-05` Observability: كل طلب توصية يحمل `request_uuid`, `algorithm_version`, `duration_ms`, ونتيجة حالة Python.
- [ ] `NFR-06` Maintainability: Controllers خفيفة، وعقود واضحة بين Orchestrator والمحركات وخدمة Python.
- [ ] `NFR-07` Reliability: نسخ احتياطي واختبار استعادة للبيانات المهمة، مع Migrations قابلة للتطبيق من قاعدة نظيفة.
- [ ] `NFR-08` Compatibility: اختبار الواجهات على الهاتف والمتصفحات الحديثة ودعم RTL.

### سياسات الفشل

```text
Recommendation Python failure
→ Laravel Baseline Recommendation
→ fallback_used=true مع تسجيل failure_reason

Conversation Python failure
→ حفظ رسالة المستخدم
→ إرجاع service_temporarily_unavailable أو نموذج فلاتر تقليدي
→ عدم الادعاء بأن النظام فهم الرسالة

Planning Python failure
→ حفظ generation_status=failed وgeneration_failure_reason
→ السماح بإعادة المحاولة أو استخدام Heuristic محلي إن توفر

Invalid request 400/422 أو Service auth 401
→ لا Fallback صامت
→ إرجاع خطأ واضح وتسجيل مشكلة العقد أو الإعداد
```

## 8. ترتيب العمل القريب

1. إنهاء مرحلة الاستعادة والتثبيت وتثبيتها في commit.
2. توحيد إشارات السلوك وربط APIs الجديدة بـ`InteractionService`.
3. تنفيذ Rating/Review API وربطها بـ`rating_create` و`review_create`.
4. تثبيت Baseline وملف السلوك وحالات Cold Start بعد اكتمال الإشارات.
5. إضافة القياس وImpressions وObservability قبل Python.
6. تنفيذ `PY-01..15` لتأسيس FastAPI و`InternalAiClient` والعقود الداخلية من دون Product Integration.
7. تعريف `place_embedding_document_v1` وجدول `place_embeddings` وسياسة وصول Python المحدودة.
8. إطلاق Semantic Retrieval ثم دمجه مع Baseline candidates ضمن Hybrid V1.
9. إضافة Candidate Sources وHard Filters وDiversity Re-ranking.
10. إجراء التقييم العلمي لـBaseline وHybrid V1 قبل أي User Preference Embedding.
11. تنفيذ توليد خطة زيارة Heuristic مستقرة فوق Plans API الحالية.
12. تنفيذ `CHAT-PROD` لربط المحادثة بالتوصيات والخطط بعد استقرار الوحدات المستهدفة.
13. إطلاق Hybrid V2 فقط بعد بوابة تقييم واضحة، ثم التفكير لاحقًا في Python Full Ranking.
14. إبقاء LLM المتقدم وOR-Tools والإشعارات والرحلات المنظمة ضمن Future Work.

## 9. قواعد تحديث هذه الوثيقة

بعد كل Task:

1. غيّر حالة المهمة فقط بعد نجاح الاختبارات وتحديث Swagger عند وجود API.
2. أضف تحت المهمة اسم الاختبار أو أمر التحقق المستخدم إذا كانت المهمة كبيرة.
3. سجل أي قرار معماري جديد في قسم الرؤية قبل تنفيذه.
4. لا تحذف المهام المؤجلة؛ انقلها إلى المرحلة المناسبة مع سبب التأجيل.
5. حدّث تاريخ الوثيقة وحالة المتطلبات المتأثرة.

## 10. تعريف الإنجاز

يُعد MVP مكتملًا عندما يستطيع المستخدم:

- إنشاء حساب وإدارة ملفه وتفضيلاته.
- البحث عن مكان وقراءة تفاصيله وتقييمه وحفظه.
- الحصول على توصيات Baseline وهجينة شخصية وقابلة للتفسير في حالات Cold Start المختلفة.
- بدء محادثة محفوظة، وتوضيح الطلب عبر عدة رسائل، وتحويل السياق المنظم إلى توصية أو خطة زيارة.
- توليد خطة زيارة Heuristic بسيطة وحفظها وتعديلها.
- رؤية مقارنة علمية قابلة لإعادة الإنتاج بين نسخ الخوارزمية.

ويجب أن تكون APIs موثقة، والاختبارات ناجحة، ومعايير الأمان والخصوصية والأداء الأساسية محققة، وتعطل Python لا يعطل التوصيات بسبب Baseline Fallback.

يُعد الإصدار الموسع مكتملًا بعد تحسين QA وصياغة المحادثة، وإضافة الخريطة الأساسية، ونسخ الخطط ومشاركتها، ودعم العربية والإنجليزية بما يحقق المتطلبات الرسمية. أما LLM المتقدم وOR-Tools وPDF والإشعارات والرحلات المنظمة فليست شرطًا لإنهاء MVP.
