# 3️⃣ المعمارية التقنية

---

## 1. نظرة عامة

```
                    ┌─────────────────────────────────────────────────────┐
                    │              مصادر إدخال متعددة                      │
                    │   CLI: craft:make   UI Builder المحلي   YAML يدويًا  │
                    └───────────────────────────┬─────────────────────────┘
                                                ▼
                    ┌─────────────────────────────────────────────────────┐
                    │              PIPELINE محرك التوليد                     │
                    │  Load → Validate → Resolve → Plan → Diff → Render    │
                    │                                        → PostProcess │
                    └───────────────────────────┬─────────────────────────┘
                                                ▼
                    ┌─────────────────────────────────────────────────────┐
                    │        الستاكات (Stubs Registries)                   │
                    │   livewire-stack (MVP) │ filament-stack │ inertia…  │
                    └───────────────────────────┬─────────────────────────┘
                                                ▼
                    ┌─────────────────────────────────────────────────────┐
                    │  مشروع Laravel حديث: Migrations, Models, Enums,     │
                    │  Policies, Requests, Livewire Components, Views,     │
                    │  Routes, Permissions, Lang (ar/en), Pest Tests        │
                    │  + manifest (.craft/manifest.json)                   │
                    └─────────────────────────────────────────────────────┘
```

## 2. بنية المستودع (Monorepo)

```
craftpanel/                        # المستودع الرئيسي (مفتوح المصدر)
├── packages/
│   ├── core/                      # craftpanel/core — المحرك (بلا أي اعتماد واجهات)
│   ├── stacks/
│   │   ├── livewire/              # craftpanel/stack-livewire — الستاك الأول: Livewire 3 + Tailwind
│   │   ├── blade/                 # craftpanel/stack-blade — Blade + Alpine.js بلا build step (المرحلة 3)
│   │   └── themes/                # craftpanel/themes — الثيمات المجانية المدمجة (لكل الستاكات)
│   ├── ui-builder/                # craftpanel/ui-builder — المحرر البصري المحلي
│   └── pro/                       # craftpanel/pro — مغلقة (مستودع خاص منفصل فعليًا*)
├── demo-app/                      # kitchen-sink: تطبيق عرض يُولَّد آليًا في CI
├── docs/                          # موقع توثيق (VitePress) عربي/إنجليزي
├── .github/workflows/            # CI matrix (يُنشئ demo-app من الصفر في كل بناء)
└── tests/                        # اختبارات snapshot للمخرجات
```

> *حزمة `pro` تُحفظ في مستودع خاص منفصل وتُوزع عبر composer repository خاص بعد الترخيص، حتى لا يسرّب Monorepo العام كودها.

### اعتماديات الحزم

```
craftpanel/core            → illuminate/* ^12|^13, PHP ^8.3 (بدون أي اعتماد واجهات أو JS)
craftpanel/stack-livewire  → core, livewire/livewire ^3 (Tailwind كتعليمات، لا كاعتماد إجباري)
craftpanel/stack-blade     → core (Alpine.js يُضمَّن كأصل جاهز — صفر اعتماد composer)
craftpanel/themes           → core (أصول CSS + توكنز تصميم لكل ستاك)
craftpanel/ui-builder       → core, livewire/livewire ^3 (تُفعَّل فقط في البيئة المحلية)
craftpanel/pro              → core (محتوى مغلق، يُفحص مفتاح الترخيص)
```

**قاعدة معمارية صارمة:** كل منطق التوليد يعيش في `core` ولا يعرف شيئًا عن Livewire أو Blade — الستاكات هي طبقات Stub Providers فقط. هذا ما يسمح لاحقًا بإضافة ستاك Filament/Inertia دون لمس المحرك.

## 3. فصل البعدين: الستاك (كيف يُولَّد الكود) × الثيم (كيف يبدو)

**الستاك** يحدد معمارية الملفات المولّدة، و**الثيم** يحدد المظهر — بعدين متعامدان يُختاران في `craft.yaml`:

```yaml
stack: livewire     # شكل الكود
theme: asil         # الشكل البصري
```

### 3.1 الستاكات

| الستاك | التقنية | المخرجات | الحالة |
|---|---|---|---|
| `livewire` | Livewire 3 + Tailwind | Components تفاعلية (Table/Form) + Views | ✅ alpha 0.1 |
| `blade` | Blade + Tailwind (Alpine اختياري) | Controllers + FormRequests + Blade views | ✅ alpha 0.1 |
| `api` | JSON:API Resources + Sanctum | API Controllers + Routes فقط (بلا واجهات) | ✅ alpha 0.1 |
| `filament` | توليد Filament 5 Resources | كود يعتمد Filament (بقرار واعٍ من المستخدم) | م.5 |
| `inertia` | React/Vue SPA | صفحات SPA + Controllers | م.5 |

قواعد النظام:
- **ستاك واحد لكل مشروع** في v1 (تبسيط مقصود)؛ التجاوز لكل موديول قد يُدرس لاحقًا كخيار متقدم فقط — الخلط داخل مشروع واحد يربك الصيانة والاختبارات.
- إضافة ستاك جديد = حزمة composer مستقلة تسجّل Stub Provider + Field Renderers في `StackRegistry` (عبر أحداث التحميل) — **دون أي تعديل في المحرك**. هذه هي إثبات قابلية التوسع المعمارية.
- كل موديول في الـ manifest يُسجَّل باسم الستاك الذي وُلِّد به (للترقية المستقبلية بين الستاكات).

### 3.2 الثيمات

الثيم = Layout الأساس + توكنز تصميم (ألوان/خطوط/زوايا) + أصول CSS جاهزة + دعم RTL/LTR. وهو **مستقل عن الستاك من حيث المفهوم** لكن كل ثيم يُبنى للستاكات التي تدعم markupها (v1: ثيمات Tailwind للستاكين livewire وblade؛ ثيمات بطابع Bootstrap — مثل Tabler — لستاك blade فقط).

| الثيم | المصدر/الترخيص | ملاحظات |
|---|---|---|
| **Asil** (الافتراضي) | ملكنا — MIT | RTL-first + دعم LTR كامل، هويتنا البصرية |
| **AdminLTE 4** | ColorlibHQ + Bootstrap — MIT | ثيم Bootstrap 5 مبني على Theme Contract v2، يعمل مع livewire وblade بلا تغيير في التوليد |
| Flowbite-based | Flowbite — MIT | مبني من المكونات المجانية |
| Windmill | Windmill — MIT | مرشح (فحص نهائي م.0) |
| قوالب Cruip المجانية | Cruip — MIT | مرشح (فحص نهائي م.0) |
| Tabler-flavored | Tabler — MIT | طابع Bootstrap لستاك blade (لعشاق الشكل التقليدي) |

قواعد النظام:
- **قاعدة ترخيص صارمة:** لا يُدمج أي ثيم إلا بترخيص MIT/Apache-2.0 مُتحقق منه، مع توثيق كامل في `THEMES.md` (الترخيص + الـ attribution + المصدر). "مجاني للاستخدام الشخصي" لا يكفي أبدًا.
- **تبديل الثيم بعد التوليد** = تغيير `theme:` في `craft.yaml` ثم `craft:generate` — إعادة التوليد الآمنة تحدّث الـ views الـ hybrid وتحفظ تعديلات المستخدم (ميزة بنيوية يستحيل تنفيذها في النموذج السحابي للتنزيل).
- المستخدم يستطيع **نشر ثيمه الخاص** (`craft:theme:publish`) — الثيم نفسه بيانات وقوالب قابلة للتعديل، والكود المولّد يظل ملكه.

## 4. مراحل محرك التوليد (Pipeline)

| المرحلة | المسؤولية | مخرجاتها |
|---|---|---|
| **1. Load** | قراءة `craft/modules/*.yaml` + `craft.yaml` (إعدادات المشروع) | كائنات Blueprint خام |
| **2. Validate** | تحقق بـ Schema صارم مع رسائل خطأ ودّية تحدد الملف والسطر والسبب | Blueprints سليمة |
| **3. Resolve** | تطبيق الافتراضات، استنباط أعمدة الترحيل، تحويل enums، بناء **رسم العلاقات البياني** وترتيب الترحيلات topologically (حتى لا تُنشأ FK لجدول غير موجود) | ModuleDefinition نهائية + MigrationPlan |
| **4. Plan** | بناء قائمة `FileOperation` (create/update/skip) لكل ملف سينتج | FilePlan |
| **5. Diff** | مقارنة مع `.craft/manifest.json` السابق + تحديد الملفات المتضاربة مع تعديلات يدوية | FilePlan مُعقّد + تقرير تضارب |
| **6. Render** | تنفيذ الـ stubs (محرك قوالب بسيط بلا اعتمادات — Blade قابل للاستخدام) وكتابة الملفات | ملفات المشروع + manifest جديد |
| **7. PostProcess** | تشغيل Pint على المولّد فقط، تحديث `bootstrap/providers.php` عند اللزوم، طباعة ملخص + الخطوات التالية | مشروع جاهز |

**أحداث التوسع (Hooks):** كل مرحلة تطلق Event (`CraftLoading`, `BlueprintResolved`, `FilesGenerated`, …) — أي حزمة طرف ثالث يمكنها إضافة أنواع حقول أو اعتماديات أو ملفات مخصصة. هذا ما يجعل النظام "منصة" لا "أداة مغلقة".

### 4.1 Reports Lite (مشروعي، مستقل عن الستاك)

`project.reports` يُقرأ في `ProjectConfig` ويُتحقق منه في `Validator` (اسم فريد،
موديول موجود، حقل تجميع/تجميع رقمي، granularity تاريخية، تعارض مع موديول
`Report`). ثم يُبنى عبر `BuildsReportCode` — trait مشترك بين ستاكي `livewire`
و`blade` — فيولّد `ReportController` يعتمد على Eloquent + SQL متوافق مع
SQLite/MySQL/PostgreSQL/SQL Server لتجميع التواريخ، وواجهة Blade واحدة ترسم
bar/line/donut/table بـ SVG مدمج (بلا Chart.js أو أي اعتماد). الستاك `api`
يتجاهل التقارير عمدًا حتى تتوفر واجهة JSON لاحقًا.

### 4.2 Settings (مشروعي، مستقل عن الستاك)

`project.settings` يُقرأ في `ProjectConfig` ويُتحقق منه في `Validator` (مفتاح
snake_case فريد، نوع معروف، `options` لـ `select` فقط، `default` متوافق مع
النوع، لغات معرّفة، تعارض مع موديول `Setting` أو جدول `craft_settings`). ثم
يُبنى عبر `BuildsSettingsCode` — trait مشترك بين `livewire` و`blade` — فيولّد
جدول `craft_settings` (key/value) ونموذج `Setting` بدوال `fetch()`/`store()`،
وصفحة إدارة واحدة على `craft/settings` محمية بـ `settings.manage`، وترجمات
واختبار Pest. القيم تُخزَّن كنصوص ويتم التحقق منها حسب تعريف النوع، والستاك
`api` يتجاهلها عمدًا.

### 4.3 Activity Log (مشروعي، مستقل عن الستاك)

`project.activity_log: true` يفعّل سجل تدقيق بلا أي اعتماد خارجي (بديل خفيف
لـ spatie/activitylog). يولّد `BuildsActivityCode` جدول `craft_activity_log`
(event, subject_type/id, causer_id/name, changes JSON) ونموذج `Activity`
وtrait `LogsActivity` يُحقن في كل موديل مولّد، فيسجّل created/updated/deleted
وrestored (فقط إذا كان الموديل يستخدم SoftDeletes). التعديلات تحفظ
`field => {old, new}` وتُستثنى حقول التواريخ. الصفحة `craft/activity` قراءة
فقط ومحمية بـ `activity.view` مع بحث وفلترة حسب الحدث، وترجمات واختبار Pest.
الستاك `api` يتجاهل السجل عمدًا.

## 5. إعادة التوليد الآمنة (التمايز الجوهري) 🔐

تصنيف كل ملف مولّد في الـ manifest:

| التصنيف | السلوك عند إعادة التوليد | أمثلة |
|---|---|---|
| `generated` | يُستبدل بالكامل بأمان | Migration, Policy, Requests, Route files |
| `hybrid` | يُدمج: النص خارج المناطق المحمية يُحدّث، وما داخلها يُحفظ | Views (المخصصة), Table component |
| `user-owned` | لا يُلمس أبدًا (يُنشأ مرة واحدة إن لم يوجد) | Model? لا — Model يُدار بالحدود أدناه، ملفات مثل helpers, خطافات |

آلية المناطق المحمية داخل الملفات الـ hybrid:

```php
class ProjectForm extends Component
{
    // ... كود مولّد يُحدَّث بأمان ...
    public array $customRules = [];

    // @craft:custom start — لا تُعدَّل يدويًا خارج هذا القسم، ولن يمسّها التوليد
    public function myCustomMethod(): void
    {
        // تعديلات المستخدم تعيش هنا وتنجو من كل إعادة توليد
    }
    // @craft:custom end
}
```

قواعد النموذج (Model) تحديدًا: المولّد يحدّث `$fillable`/`$casts`/علاقات Eloquent كتلوين دقيق داخل قائمة مُعلّمة `// @craft:relations`، وأي كود خارحها محفوظ.

**تدفق حل التضارب:** إن كشف الـ Diff تعديلًا يدويًا داخل منطقة ستُستبدل → لا كتابة صامتة أبدًا؛ يعرض خيارات: (احتفظ بنسختي / اعرض الـ diff / اكتب `.bak`) — ويُسجَّل في `craft.lock`.

## 6. سجل أنواع الحقول (Field Registry)

- كل نوع حقل عبارة عن Value Object يعرف: **قاعدة بيانات** (عمود الترحيل)، **قاعدة تحقق**، **Form input**، **عمود عرض**، **فلتر جدول**، **Cast**.
- الـ core يأتي بـ ~20 نوعًا (انظر المواصفات 04)، والستاكات تعرف "كيف يُرسم كل نوع" — الفصل يسمح بإضافة أنواع جديدة عبر plugins.
- أنواع حقل خاصة بالعالم العربي تُدعم أول-class: **هاتف عربي** (تحقق per-country)، **هجري/ميلادي** (عرض تاريخ هجري اختياري).

## 7. الملفات المولّدة لموديول واحد (stack-livewire, MVP)

| الملف | ملاحظات |
|---|---|
| `database/migrations/xxxx_create_projects_table.php` | مرتبة topologically مع باقي الموديولات |
| `app/Models/Project.php` | typed, casts, relations (مناطق معلّمة) |
| `app/Enums/ProjectStatus.php` | عند وجود حقول enum |
| `app/Policies/ProjectPolicy.php` | Policies كاملة + `#[Authorize]` في الستاكات الحديثة |
| `app/Http/Requests/StoreProjectRequest.php` + `Update…` | قواعد مشتقة من تعريف الحقول |
| `app/Livewire/Project/Table.php` + `Form.php` (+ `View.php` لاحقًا) | Livewire 3 components مع بحث/فلترة/ترقيم |
| `resources/views/livewire/projects/*.blade.php` | Tailwind، مترجمة عبر lang files |
| `routes/craft/projects.php` | autoloader يدعم attributes |
| `lang/ar/crud/projects.php` + `lang/en/crud/projects.php` | كل النصوص |
| `database/seeders/ProjectPermissionSeeder.php` | صلاحيات لكل موديول |
| `tests/Feature/Craft/ProjectTest.php` | Pest — اختبارات CRUD جاهزة |
| `.craft/manifest.json` (تحديث) | حالة التوليد |

## 8. UI Builder المحلي

- **التوجيه:** يُسجَّل مسار `/craft` **فقط** عند `CRAFT_UI_ENABLED=true` و`APP_ENV=local` (middleware مزدوج: بيئة + IP محلي) — يرفض العمل في الإنتاج بنيّة واضحة.
- **التقنية:** تطبيق Livewire 3 مضمن في الحزمة (لا Vite build مطلوب من المستخدم — أصول CSS/JS منشورة مسبقًا).
- **تدفق البيانات:** المحرر **يقرأ/يكتب ملفات YAML** مباشرة (المصدر الوحيد للحقيقة)، وزر "توليد" يستدعي `Artisan::call('craft:generate', [...])` ويعرض النتيجة streaming.
- **الميزات (v1):** محرر موديولات/حقول كنموذج ذكي، محرر علاقات رسومي (اختيار موديول + نوع العلاقة + حقول pivot)، معاينة شجرة الملفات قبل التوليد، فحص صحة blueprint مع أخطاء inline.
- **v2 (لاحقًا):** drag-drop لترتيب الحقول، قوالب مشاريع جاهزة (e-commerce, CRM…)، مشاركة blueprints كـ Gist.

## 9. الأمان

1. **التوليد لا ينفّذ كود المستخدم** — YAML بيانات فقط (لا `!php` tags مسموحة).
2. كل قيم الحقول تمر عبر escaping عند توليد Blade/PHP (حماية من حقن كود عبر الـ blueprint).
3. الـ UI Builder مقفول محليًا (يُفحص `request()->ip()` loopback + env) ولا يعمل خلف proxy عام.
4. الحزمة لا تتصل بأي endpoint خارجي — عدا فحص ترخيص PRO (اختياري عند التحديث فقط، مع مهلة سماح offline 14 يومًا).

## 10. مصفوفة الدعم و CI

| البعد | القيم |
|---|---|
| Laravel | `^12.4` ، `^13.0` (و`^14` عند صدوره) |
| PHP | 8.3 / 8.4 / 8.5 |
| قواعد البيانات | SQLite (اختبارات)، MySQL 8+، PostgreSQL 16+ |
| تنبيه التوافق | `composer.json` بالـ constraints أعلاه + فحص `composer why-not` في CI |

**استراتيجية Laravel 14 (يصدر ~Q1 2027 وسط خطتنا):** الـ stubs تُخزَّن داخل كل حزمة ستاك كـ `stubs/{laravel-version}/…` مع fallback للأقرب أقدم؛ نضيف سبرنتًا مخصصًا "Laravel 14 Day-One" بعد صدوره مباشرة، مع نشر مدونة "كيف جهزنا الحزمة في يوم" — **إعلان تسويقي بحد ذاته** لأنه يثبت وعد المنتج.

## 11. استراتيجية الاختبار

| الطبقة | الأداة | ماذا تغطي |
|---|---|---|
| Unit | Pest | الـ Parser/Validator/Resolver/Diff |
| Snapshot | Pest + snapshots | مخرجات التوليد مطابقة حرفيًا لملفات مرجعية (تمنع الانحدار في القوالب) |
| Feature (حزمة) | Orchestra Testbench | أوامر Artisan تنشئ الملفات المتوقعة في تطبيق sandbox |
| **E2E (الأقوى)** | CI job كامل | **إنشاء تطبيق Laravel جديد من الصفر → تثبيت الحزمة → توليد demo-app كاملة → `migrate --seed` → تشغيل اختباراتها المولّدة** على مصفوفة كاملة |
| Zero-Runtime check | CI job | تعطيل حزمة core بعد التوليد والتأكد أن التطبيق يعمل (يحمي الوعد #1) |

تغطية الكود المستهدفة للمحرك: **≥ 85%** (القوالب نفسها تُغطى بالـ snapshots).
