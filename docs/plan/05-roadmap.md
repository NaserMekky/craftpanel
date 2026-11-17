# 5️⃣ خطة الطريق (Roadmap)

> نقطة البداية: **نوفمبر 2026**. الافتراض: مطور أساسي واحد بدوام كامل (+ وقت جزئي لكاتب توثيق من المرحلة 1). مع مطور ثانٍ تُضغط المراحل 1–3 بنحو 40%.

```
2026        نوف  ديس  ينا  فبر  مار  أبر  ماي  يون
Phase 0     ██
Phase 1         ████████                    ← alpha 0.1 (يناير 2027)
Phase 2                 ██████               ← 0.4 (UI Builder + Diff)
Phase 3                       ██████        ← 0.9 beta (موديولات مجانية)
Phase 4                             ██████  ← v1.0 + PRO (يونيو 2027)
Phase 5                                   ∞ (Filament stack, AI, L14)
⚠ Laravel 14 متوقع فبراير–مارس 2027 → سبرنت مخصص "Day-One" خلال المرحلة 3
```

---

## المرحلة 0 — التأسيس (أسبوعان)

**الهدف:** بنية تحتية لا نضطر لتغييرها لاحقًا + حسم الاسم.

| المخرجات | معيار القبول |
|---|---|
| حسم الاسم (فحص Packagist + GitHub + domains). بدائل مقترحة: `CraftPanel`, `Modulify`, `PanelMason`, `CrudForge*` | الاسم متاح كـ vendor على Packagist وحساب GitHub org |
| فحص تراخيص الثيمات المجانية المرشحة للدمج (MIT/Apache-2.0 فقط) + توثيقها في `THEMES.md` | كل ثيم مدمج موثّق الترخيص والـ attribution ومصدره |
| Monorepo مع 4 حزم + tooling (composer paths, Pint, PHPStan lvl 6, Pest, GH Actions matrix) | `composer test` أخضر على المصفوفة كاملة |
| أول ADRs (قرارات معمارية موثقة): لماذا YAML؟ لماذا stubs منفصلة عن المحرك؟ لماذا Livewire أولًا؟ | 3 ملفات ADR مقبولة |
| نموذج أولي يدوي: توليد موديول واحد **بكود مكتوب يدويًا** (لا محرك بعد) لضبط جودة الكود المستهدف | PR واحد يُراجَع: "هذا هو شكل الناتج النهائي" |
| هيكل موقع التوثيق (VitePress) ثنائي اللغة | صفحة غلاف تعمل |
| seed للـ kitchen-sink app (blueprints التجريبية) | 5 موديولات متشابكة العلاقات معرفة كـ YAML |

## المرحلة 1 — MVP النواة (6–8 أسابيع) → `v0.1-alpha`

**الهدف المحسوب:** مطور يولّد لوحة كاملة (CRUD + صلاحيات + عربي/إنجليزي + بحث/فلترة) من YAML خلال أقل من 10 دقائق، على Laravel 12/13.

| الأسبوع | التركيز | مخرجاته |
|---|---|---|
| 1–2 | محرك التحليل: YAML schema + Validator + Resolver + رسم العلاقات + `craft:validate` | أخطاء ودّية بسطر الملف والسبب |
| 3–4 | محرك التوليد: stub system + FilePlan + توليد Migration/Model/Enum/Policy/Requests (generated files) | `craft:make Project` ينشئ النصف الخلفي |
| 5 | livewire-stack: Table + Form components + Tailwind views + i18n | صفحة CRUD كاملة تعمل |
| 6 | الصلاحيات (spatie seeder) + قوائم التنقل + auth scaffold للوحة | تسجيل دخول + حماية كل الصفحات |
| 7 | بحث/فلاتر/ترقيم + SoftDeletes UI + `craft:generate/diff/rollback` | تجربة الموديول مكتملة |
| 8 | تلميع + snapshot tests + توثيق البدء السريع + **إطلاق alpha على GitHub** | فيديو تجريبي 5 دقائق (عربي/إنجليزي) |

**معايير قبول المرحلة:** توليد kitchen-sink كاملًا في CI (SQLite) بلا خطأ؛ Zero-Runtime check يمر؛ تغطية المحرك ≥ 70%؛ إصدار `0.1.0` على Packagist.

## المرحلة 2 — التمايز الجوهري (4–6 أسابيع) → `v0.4`

**الهدف:** بناء الشيء الذي لا يستطيع QuickAdminPanel فعله بسبب بنيته السحابية.

1. **إعادة التوليد الآمنة:** الـ manifest + تصنيف الملفات + المناطق المحمية + تدفق التضارب (أهم ميزة في الخطة كلها — أولوية قصوى).
2. **UI Builder v1** (المحرر المحلي: موديولات، حقول، علاقات، معاينة، توليد streaming).
3. **موديول الوسائط** (صور/ملفات + conversions ✅).
4. **موديول Settings ✅ + Activity Log ✅** (Settings: `project.settings` → جدول `craft_settings` وصفحة إدارة؛ Activity Log: `activity_log: true` → جدول `craft_activity_log` + trait `LogsActivity` + صفحة قراءة فقط).
5. `craft:status` + توثيق منهجية "التوليد في CI".
6. **نظام الثيمات (Theme Registry):** بنية `stack × theme` المتعامدة + الثيم الافتراضي **Asil** (RTL-first، ملكنا، MIT) + ثيمان مجانيان مدمجان (MIT) — والـ UI Builder يعاين بكل ثيم.

**معايير القبول:** اختبار ذهبي: تعديل ملف مولّد يدويًا → تغيير حقلين في الـ blueprint → `craft:generate` → **التعديل اليدوي ينجو بالكامل والتغييرات تُطبَّق** (اختبار آلي يعيد السيناريو 100 مرة بأشكال عشوائية). الـ UI ينجز "موديول جديد → توليد" في أقل من دقيقتين.

## المرحلة 3 — مكتبة الموديولات المجانية (4–6 أسابيع) → `v0.9-beta`

**الستاك الثاني — `blade` (Blade + Alpine.js + Tailwind بلا أي build step):** نفس الـ blueprints تولّد كودًا كلاسيكيًا خفيفًا (Controllers + Views) — إثبات حي أن الستاكات قابلة للتبديل بلا تغيير تعريفات الموديولات، ومكافئ لعرض QuickAdminPanel لنسخه الثلاث (jQuery/Vue/Livewire) لكن بتقنيات 2026. + ثيم Tabler-flavored (MIT) لمن يفضل الطابع التقليدي.

بترتيب الطلب: **API Generator (JSON:API + Sanctum)** ✅ → **Test Kit** (Pest لكل موديول — رافع ثقة هائل) ✅ → **Reports Lite** (SVG مدمج بلا Chart.js) ✅ → **Calendar** ✅ → **Impersonation** ✅ → **i18n محتوى** ✅.

+ **سبرنت خاص: Laravel 14 Day-One** فور صدوره (~فبراير–مارس 2027): إضافة stub set، تحديث المصفوفة، منشور مدونة إنجليزي/عربي — دليل حي على وعد "الحداثة دائمًا".

**معايير القبول:** API module يولّد endpoints تجتاز اختبارات feature لكل موديول؛ **نفس الـ kitchen-sink blueprints تتولد بالستاكات livewire وblade وapi بنجاح في CI**؛ تبديل الثيم وإعادة التوليد يحفظان تعديلات المستخدم اليدوية؛ beta يُعلن على Laravel News و Reddit.

## المرحلة 4 — PRO والإطلاق التجاري (6 أسابيع) → `v1.0`

1. **حزمة `pro`** (مستودع خاص): Multi-Tenancy، Import/Export Pro، Approval Workflows، Audit UI، Notifications Center.
2. **نظام الترخيص:** مفتاح + فحص soft مع مهلة offline 14 يومًا (بدون تتبع).
3. **الموقع التجاري:** صفحة تسويقية + توثيق + سلة شراء (Lemon Squeezy/Paddle كـ Merchant of Record) + منطقة تحميل للمرخصين.
4. **حملة الإطلاق v1.0:** Product Hunt + Laravel News + Reddit r/laravel + X + مجتمعات عربية (LinkedIn، Discords عربية) + فيديو "QAP vs CraftPanel: 5 أشياء تحدث فقط محليًا".

**معايير القبول:** عملية شراء كاملة (buy → license key → composer install pro) تعمل آليًا؛ توثيق 100% للـ PRO؛ لا يوجد أي regression في المجاني؛ سعر إطلاق للـ early adopters أول شهر.

## المرحلة 5 — التوسع المستمر (بعد v1.0)

| المبادرة | الوصف | شرط البدء |
|---|---|---|
| **Filament-stack** | توليد Filament 5 Resources (نفس blueprints، ستاك مختلف) | طلب مجتمعي واضح في issues |
| **AI Blueprint Drafting** | `craft:draft "نظام إدارة عقارات"` عبر Laravel AI SDK → YAML مبدئي للمراجعة (لا توليد مباشر بلا مراجعة — فلسفة "AI يقترح، الـ YAML يقرر") | استقرار AI SDK وv1.0 |
| **Marketplace للقوالب** | مشاركة blueprints حزم جاهزة (CRM، متجر، مدرسة…) | 5k تثبيت |
| **Inertia-stack** | React/Vue SPA لوحات | طلب تجاري |
| **شهادات/خدمات** | دعم مدفوع للفرق والشركات | طلبات مؤسسية |

---

## 🚀 أول 10 خطوات تنفيذية (الأسبوع القادم فعلًا)

1. إنشاء GitHub org + مستودع monorepo خاص بالاسم المختار بعد فحص توفر الاسم (قائمة البدائل أعلاه).
2. كتابة ADR-001: "لماذا ملفات YAML هي مصدر الحقيقة الوحيد".
3. تهيئة `packages/core` بـ composer.json بقيود `illuminate/*: ^12|^13` + PHP `^8.3`.
4. تعريف JSON Schema لصيغة blueprint v1 (سيصبح المرجع للـ Validator).
5. كتابة الـ kitchen-sink blueprints يدويًا (5 موديولات متشابكة) — هذه هي "قصة المستخدم" المرجعية للكل.
6. كتابة النموذج الأولي اليدوي لموديول Project كاملًا (كيف سيبدو الناتج النهائي؟) ومراجعته بدقة — هذا يحدد جودة كل ما بعده.
7. CI workflow: مصفوفة PHP × Laravel × SQLite + فحص Pint/PHPStan من اليوم الأول.
8. بناء الثيم الافتراضي الأول **Asil** (RTL-first + دعم LTR، Tailwind، ترخيص MIT) + قائمة الثيمات المجانية المرشحة للدمج مع فحص تراخيصها (شرط صارم: MIT/Apache فقط).
9. فتح issues للمرحلة 1 كلها على GitHub Projects (kanban) مع تقدير أسبوعي.
10. إعلان "building in public" على X/LinkedIn بالعربية والإنجليزية — بناء جمهور من اليوم صفر (قناة تسويق مجانية عالية المردود).
