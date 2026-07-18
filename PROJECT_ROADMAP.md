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

- `[!]` توجد تعارضات Git غير محسومة في `RecommendationController.php` و`RecommendationScoringEngine.php` و`routes/api.php` و`RecommendationTest.php` وملف Swagger المولد.
- `[!]` المسارات تشير إلى `InteractionController` و`RecommendationInteractionController`، لكن الصنفين غير موجودين في شجرة العمل الحالية.
- `[!]` `RecommendationScoringEngine` يعتمد على `BehaviorAnalyzer`، لكنه غير موجود في شجرة العمل الحالية.
- `[!]` يوجد محركان متداخلان للتوصية: `RecommendationService` القديم و`RecommendationScoringEngine` الجديد. يجب اعتماد مسار Baseline واحد قبل التوسع.
- `[!]` لا يمكن اعتبار مجموعة الاختبارات كاملة ناجحة قبل حل تعارضات الدمج والاعتمادات المفقودة.

### ما تم إنجازه أو تأسيسه

- `[x]` فصل المصادقة إلى `login` و`register` و`verify-otp` و`me`.
- `[x]` دعم التسجيل بالبريد أو رقم الهاتف أو كليهما مع اختيار قناة OTP عند إدخالهما معًا.
- `[x]` إضافة الاسم والعمر والجنس والصورة الشخصية إلى بيانات الحساب.
- `[x]` إنشاء Place API غنية تشمل بيانات المكان المركبة والصور والتصنيفات والدرجات.
- `[x]` توفير البحث وعرض القائمة والتفاصيل، مع إدارة إضافة واعتماد الأماكن للمشرف.
- `[x]` وجود تفضيلات صريحة للمستخدم وواجهات لقراءتها وتحديثها.
- `[~]` وجود جدول `user_interactions` ونموذج `UserInteraction` بأنواع تفاعل أولية.
- `[~]` وجود إعدادات لثلاث نسخ من خوارزمية التوصية Rule-Based وأوزان قابلة للتعديل.
- `[!]` وجود مسودة `RecommendationScoringEngine` مع `score_breakdown` وفلاتر وCold Start، لكنها غير مكتملة تشغيليًا بسبب حالة الدمج والاعتمادات المفقودة.
- `[~]` وجود Seeder تجريبي واختبارات أولية للتوصيات، لكن يلزم إصلاحها وتشغيل المجموعة كاملة.
- `[~]` وجود جدولي `itineraries` و`itinerary_items` ونموذجيهما، لكن لا توجد API مكتملة لإدارة خطط الزيارة.
- `[~]` Swagger موجود ويغطي أجزاء مهمة، لكنه حاليًا ضمن ملفات التعارض ويجب إعادة توليده بعد الاستقرار.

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
| FR-02 الملف الشخصي والاهتمامات | `[~]` | بيانات عامة وتفضيلات موجودة. ينقص API واضحة لتعديل الملف الشخصي وإدارة الصورة وحذفها. |
| FR-03 البحث عن الأماكن | `[x]` | البحث والقائمة والفلاتر الأساسية موجودة. يلزم اختبار الأداء والفهارس عند زيادة البيانات. |
| FR-04 تفاصيل المكان | `[x]` | تفاصيل غنية وصور وموقع وساعات ودرجات متوفرة. |
| FR-05 التقييم والتعليق | `[~]` | جدول التقييمات موجود؛ تنقص CRUD API، التحقق من الملكية، وسياسة المراجعة. |
| FR-06 المفضلة | `[ ]` | لا توجد Favorites API مكتملة. |
| FR-07 سجل المحادثات | `[ ]` | لا توجد جداول وجلسات ورسائل محادثة مكتملة. |
| FR-08 التوصيات الذكية | `[!]` | Baseline Rule-Based قيد الدمج؛ ينقص تثبيته وقياسه ثم إضافة النظام الهجين. |
| FR-09 توليد خطة زيارة | `[~]` | مخطط قاعدة بيانات أولي فقط؛ ينقص التوليد وواجهات الإدارة. |
| FR-10 عرض المسار على الخريطة | `[ ]` | ينقص ترتيب النقاط وبيانات المسار والتكامل مع مزود خرائط. |
| FR-11 تقييم الخطط | `[ ]` | ينقص جدول وAPI لتقييم الخطة المولدة. |
| FR-12 قوالب الخطط الشائعة | `[ ]` | ينقص مفهوم Template والنشر والترتيب حسب التقييم والاستخدام. |
| FR-13 إعادة استخدام الخطط | `[ ]` | ينقص النسخ والتعديل مع حفظ مصدر الخطة. |
| FR-14 المشاركة وPDF وWhatsApp | `[ ]` | ينقص رابط مشاركة آمن وتصدير PDF ومشاركة الرابط. |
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

- [ ] `STAB-01` إنشاء فرع Stabilization ومرجع إنقاذ موثق قبل حل التعارضات.
- [ ] `STAB-02` تطبيق التغييرات داخل Worktree منفصل وفق [خطة الاستعادة](docs/recovery-plan.md).
- [ ] `STAB-03` الحفاظ على تعديلات المصادقة ودمج الملفات التي تغيرت في أكثر من مصدر يدويًا.
- [ ] `STAB-04` إنهاء جميع ملفات Git ذات الحالة Unmerged وعدم حذف مصدر الاستعادة قبل التحقق النهائي.
- [ ] `STAB-05` إعداد Route Inventory يربط كل Route بالـController والـMethod والـMiddleware.
- [ ] `STAB-06` إعداد Dependency Inventory واستعادة خدمات وواجهات التفاعل المفقودة.
- [ ] `STAB-07` مقارنة وظائف محركي التوصية وتوثيق ما يجب نقله إلى المحرك المعتمد.
- [ ] `STAB-08` اعتماد Baseline واحد مع إبقاء القديم Legacy حتى تختفي استدعاءاته وتنجح الاختبارات.
- [ ] `STAB-09` إصلاح Factories وSeeders واختبارات التوصية وتشغيل Static Analysis إن توفرت أداته.
- [ ] `STAB-10` إعادة توليد Swagger بدل دمج ملف JSON المولد يدويًا.

معيار الانتهاء:

```text
git status لا يحتوي ملفات unmerged
php artisan route:list يعمل
php artisan migrate:fresh --seed يعمل في بيئة الاختبار
php artisan test ينجح بالكامل
php artisan l5-swagger:generate ينجح
جميع recommendation endpoints تعيد استجابة صحيحة
```

لا يبدأ العمل على Python قبل إغلاق هذه المرحلة.

### المرحلة 1: Favorites والتقييم الأساسي والتفاعلات `[SIGNAL]`

- [ ] `SIGNAL-01` تنفيذ Favorites API مع قيد يمنع التكرار وملكية المستخدم.
- [ ] `SIGNAL-02` تسجيل `save` عند إضافة المفضلة و`unsave` عند إزالتها من دون اعتبار `unsave` إشارة كراهية.
- [ ] `SIGNAL-03` تنفيذ تقييم أساسي: إنشاء أو تحديث تقييم المستخدم، حذف تقييمه، وتقييم واحد لكل مستخدم ومكان.
- [ ] `SIGNAL-04` إعادة حساب Aggregate Rating للمكان بعد كل تغيير.
- [ ] `SIGNAL-05` توثيق معنى كل تفاعل ووقت تسجيله ومصدره.
- [ ] `SIGNAL-06` اعتماد الأنواع: `view`, `long_view`, `click`, `like`, `save`, `unsave`, `share`, `add_to_plan`, `remove_from_plan`, `visited`, `not_interested`, `dislike`, و`impression`.
- [ ] `SIGNAL-07` عدم استنتاج `not_interested` من عدم النقر؛ يسجل فقط عند فعل صريح ويكون أضعف من `dislike`.
- [ ] `SIGNAL-08` إضافة `event_uuid` مع Unique Constraint لكل Interaction وImpression لمنع التكرار عند Retry.
- [ ] `SIGNAL-09` حفظ `source`, `context`, `duration_ms`, ووقت الحدث ضمن التفاعل.
- [ ] `SIGNAL-10` بدء التسجيل من `InteractionService` ونقل التكرار لاحقًا إلى Events وListener واحد.

معيار الانتهاء: Favorites والتقييم يولدان تفاعلات صحيحة من دون تكرار أو تجاوز لملكية المستخدم.

### المرحلة 2: تثبيت Baseline وBehavior Profile `[BASE]`

- [ ] `BASE-01` نقل أوزان التفاعلات إلى Config مع `interaction_weights_version`.
- [ ] `BASE-02` إضافة Time Decay لتقليل أثر التفاعلات القديمة.
- [ ] `BASE-03` بناء Interpretable Behavior Profile في Laravel مع عدد التفاعلات والثقة.
- [ ] `BASE-04` اعتماد حالات `pure_cold_start`, `preference_cold_start`, و`behavioral_user`.
- [ ] `BASE-05` تطبيق صيغة ترتيب مناسبة لكل حالة Cold Start.
- [ ] `BASE-06` دعم الإشارات السلبية من دون مساواة الإزالة بالرفض الصريح.
- [ ] `BASE-07` إضافة `score_breakdown` و`reason_codes` قابلة للترجمة.
- [ ] `BASE-08` نقل التنوع إلى Re-ranking بسيط وحفظ `raw_rank` و`final_rank`.

معيار الانتهاء: المستخدم التاريخي والطبيعي والجديد يحصلون على نتائج منطقية ومختلفة وقابلة للشرح.

### المرحلة 3: القياس وObservability `[TRACK]`

- [ ] `TRACK-01` إنشاء `recommendation_requests` مع نسخة الخوارزمية والأوزان والسياق والمدة وحالة Fallback.
- [ ] `TRACK-02` إنشاء `recommendation_results` مع Raw/Final ranks وscores والتفاصيل والأسباب.
- [ ] `TRACK-03` إبقاء النقر والحفظ والإضافة للخطة داخل `user_interactions` وربطها بطلب ونتيجة التوصية.
- [ ] `TRACK-04` إضافة Impressions API لا يستدعى إلا عند ظهور العناصر فعليًا في الواجهة.
- [ ] `TRACK-05` فرض `event_uuid` الفريد على دفعات Impressions وأحداث المستخدم.
- [ ] `TRACK-06` استخدام `request_uuid` نفسه في Laravel وPython والاستجابة والـLogs.
- [ ] `TRACK-07` إضافة Structured Logs وLatency وError وFallback وCandidate metrics.
- [ ] `TRACK-08` توسيع Demo Seeder إلى سيناريوهات تاريخ وطبيعة وعائلة وتصوير ومختلط وCold Start.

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

معيار الانتهاء: خدمة Python Stateless وآمنة، وعقد `conversation_v1` مختبر، وإعادة تشغيل Worker لا تؤثر في أي بيانات رسمية.

### المرحلة 4B: حفظ المحادثات في Laravel `[CHAT]`

- [ ] `CHAT-01` إنشاء `chat_sessions` مع `user_id`, `status`, `context_json`, `last_intent`, `title`, وTimestamps.
- [ ] `CHAT-02` إنشاء `chat_messages` مع `chat_session_id`, `role`, `content`, `metadata`, `request_uuid`, وTimestamps.
- [ ] `CHAT-03` تطبيق Policies تمنع المستخدم من قراءة أو تعديل جلسة لا يملكها.
- [ ] `CHAT-04` توفير APIs لإنشاء الجلسات وعرضها وعرض الرسائل وإرسال رسالة وإعادة ضبط السياق.
- [ ] `CHAT-05` حفظ رسالة المستخدم قبل استدعاء Python وحفظ رد المساعد والسياق بعد نجاح التحليل.
- [ ] `CHAT-06` إضافة حالة فشل تحفظ الرسالة ولا تدعي فهمها عندما تتوقف خدمة Python.
- [ ] `CHAT-07` إضافة Contract Tests بين Laravel وPython وFeature Tests للملكية والخصوصية.

معيار الانتهاء: سجل المحادثة دائم وآمن ويعمل حتى بعد إعادة تشغيل Python، لكن تنفيذ إجراءات التوصية والخطة يبقى مؤجلًا حتى استقرار الوحدات المستهدفة.

### المرحلة 5: Embeddings داخل خدمة Python `[EMB]`

- [ ] `EMB-01` إنشاء Python Client واحد في Laravel مع Connect Timeout وRequest Timeout وRetry اتصال واحد.
- [ ] `EMB-02` بناء نص ثنائي اللغة موحد لكل مكان وحساب `content_hash` منه.
- [ ] `EMB-03` تحميل BGE-M3 مرة واحدة عند تشغيل الخدمة.
- [ ] `EMB-04` إنشاء `place_embeddings` مع Model وVersion وContent Hash وتاريخ الإنشاء.
- [ ] `EMB-05` عدم إعادة التوليد عندما لم يتغير Content Hash ودعم أكثر من نسخة للنموذج.
- [ ] `EMB-06` تقييد Python ببيانات AI المشتقة فقط وتثبيت قرار من يكتبها في بيئة النشر.
- [ ] `EMB-07` إبقاء `user_preference_embeddings` خارج Hybrid V1 وتأجيله إلى Hybrid V2.
- [ ] `EMB-08` عدم استبدال Interpretable Behavior Profile في Laravel بأي Embedding.

معيار الانتهاء: توليد Embeddings قابل لإعادة الإنتاج والنسخ والـRollback، ولا يلوث جدول `places` بحقول مرتبطة بنموذج واحد.

### المرحلة 6: المرشحون والتوصية الهجينة `[HYBRID]`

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
      {"place_id": 12, "semantic_score": 0.91}
    ]
  }
}
```

- [ ] `HYBRID-02` بناء Candidate Generator يجمع Semantic وBehavior وExplicit Preference وPopular وExploration candidates.
- [ ] `HYBRID-03` تجربة توزيع أولي 60/20/10/10 ثم إزالة التكرار وتسجيل مصدر كل مرشح.
- [ ] `HYBRID-04` إعادة IDs ودرجات فقط من Python وتحميل PlaceResource الرسمي في Laravel.
- [ ] `HYBRID-05` إطلاق Hybrid V1: Query Embedding + Semantic Retrieval + Laravel Behavior Profile + Rule-Based Ranking.
- [ ] `HYBRID-06` حفظ Algorithm وFeature وWeights snapshots لكل طلب.
- [ ] `HYBRID-07` تطبيق Diversity Re-ranking بسيط وتأجيل MMR.
- [ ] `HYBRID-08` إطلاق Hybrid V2 لاحقًا بإضافة `user_preference_embeddings` وSemantic Personalized Ranking.
- [ ] `HYBRID-09` الرجوع إلى Laravel Baseline عند Timeout أو أخطاء خدمة Python فقط.

معيار الانتهاء: النظام الهجين يحسن نتائج السيناريوهات أو المقاييس مقارنة بالـBaseline، ولا يؤدي تعطل Python إلى تعطل API العامة.

### المرحلة 7: التقييم العلمي `[EVAL]`

- [ ] `EVAL-01` Unit Evaluation لكل Scorer وقواعد Cold Start والتنوع.
- [ ] `EVAL-02` Scenario Evaluation باستخدام Demo Users وTop 5 متوقعة.
- [ ] `EVAL-03` Offline Evaluation زمني عند توفر Ground Truth كافٍ.
- [ ] `EVAL-04` حساب Precision وRecall وNDCG وHitRate وMRR للـOffline Evaluation.
- [ ] `EVAL-05` حساب CTR وSave Rate وAdd-to-Plan Rate للمقاييس المرصودة.
- [ ] `EVAL-06` حساب Latency وError وFallback وCoverage وDiversity وNovelty.
- [ ] `EVAL-07` مقارنة Rule-Based وHybrid V1 وHybrid V2 عند توفره.
- [ ] `EVAL-08` إخراج تقرير يوضح محدودية البيانات ولا يقدم مقاييس غير مدعومة كحقائق.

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

1. إنهاء مرحلة الاستعادة والتثبيت داخل فرع مستقل.
2. تنفيذ Favorites والتقييم الأساسي وربطهما بالتفاعلات.
3. تثبيت Baseline وملف السلوك وحالات Cold Start.
4. إضافة القياس وImpressions وObservability قبل Python.
5. تنفيذ `PY-01..11` لتأسيس FastAPI والعقد Stateless من دون Product Integration.
6. تنفيذ `CHAT-01..07` لحفظ المحادثات في Laravel؛ يمكن إنجازه بالتوازي مع Embeddings.
7. إطلاق Embeddings ثم Hybrid V1 من دون User Preference Embedding.
8. إجراء التقييم العلمي لـBaseline وHybrid V1.
9. تنفيذ خطة زيارة Heuristic مستقرة.
10. تنفيذ `CHAT-PROD` لربط المحادثة بالتوصيات والخطط بعد استقرار الوحدات المستهدفة.
11. تطوير Hybrid V2 وQA والخريطة واللغتين بحسب النتائج والوقت.
12. إبقاء LLM المتقدم وOR-Tools وPDF والإشعارات والرحلات المنظمة ضمن Future Work.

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
