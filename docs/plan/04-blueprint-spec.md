# 4️⃣ مواصفات صيغة الـ Blueprint (v1)

---

## 1. الفلسفة

- **YAML لأنها:** بشرية القراءة والتحرير، diff-friendly في الـ Git، بدون حالة خفية.
- ملف واحد لكل موديول في `craft/modules/<module>.yaml` + ملف `craft.yaml` عام للمشروع.
- الصيغة **مُرقّمة** (`schema: 1`) مع مسار ترقية (`craft:upgrade-blueprints`) — لن نكسر ملفات المستخدمين أبدًا.

## 2. مثال كامل موثّق (موديول Project بعلاقات)

```yaml
# craft.yaml — إعدادات المشروع العامة
schema: 1
project:
  name: TaskFlow
  stack: livewire          # livewire | blade | api | filament | inertia (لاحقًا) — ستاك واحد لكل مشروع
  theme: asil              # asil (افتراضي RTL-first) | tabler-lite | windmill … — التبديل = إعادة توليد آمنة
  locale:
    default: en
    extra: [ar]            # يولّد lang/en + lang/ar لكل موديول
  auth:
    scaffold: true         # يولّد تسجيل دخول/استعادة كلمة مرور لوحة الإدارة
  navigation:
    brand: TaskFlow Admin
  reports:                 # اختياري — لوحات Reports Lite (livewire/blade)
    - name: tasks_by_priority
      module: Task
      type: bar            # bar | line | donut | table
      group_by: priority   # حقل عادي، أو created_at/updated_at/deleted_at
      aggregate: count     # count | sum | avg | min | max
      label: {en: Tasks by priority, ar: المهام حسب الأولوية}
  settings:                # اختياري — صفحة إعدادات key/value (livewire/blade)
    - key: site_name
      type: string
      default: TaskFlow
      required: true
      label: {en: Site name, ar: اسم الموقع}
  activity_log: true       # اختياري — سجل تدقيق تلقائي (livewire/blade)
  calendar:                # اختياري — تقويم شهري يجمع تواريخ عدة موديولات
    sources:
      - module: Task
        date_field: due_date
        title_field: title
        label: {en: Task due dates, ar: مواعيد المهام}
  impersonation: true      # اختياري — دخول بصفة مستخدم آخر للدعم (livewire/blade)
```

```yaml
# craft/modules/project.yaml
schema: 1
module: Project            # مفرد — يُشتق منه كل الأسماء تلقائيًا
label: {en: project, ar: مشروع}  # اختياري — المفرد في عناوين إضافة/تعديل
table: projects            # اختياري — يُستنبط
model: App\Models\Project  # اختياري — يُستنبط
softDeletes: true
timestamps: true
uuid: false                # أو ulid: true
permissions: [view, create, update, delete, restore]   # أو all
navigation:
  parent: Operations       # أو group (قديم) — مجموعة شريط جانبي نص حر
  parent_icon: folder
  icon: folder             # من مجموعة أيقونات CraftPanel المدمجة
  order: 10
fields:
  - name: title
    type: string           # انظر جدول الأنواع أدناه
    length: 191
    unique: true
    rules: [required, min:3, max:191]
    list:                  # إعدادات عمود الجدول
      show: true
      searchable: true
      sortable: true
    form:
      colSpan: 2           # من 12 (شبكة Tailwind)
    label:                 # ترجمات — تلقائية عند الغياب
      en: Title
      ar: العنوان
  - name: description
    type: rich-editor      # محرر نصوص غني
    list: {show: false}
    rules: [nullable]
  - name: headline
    type: string
    translatable: true     # خريطة JSON لكل لغة (انظر 5.1)
    rules: [required, max:160]
    form: {colSpan: 12}
    label: {en: Headline, ar: العنوان}
  - name: status
    type: enum
    options: [draft, active, archived]
    default: draft
    list: {show: true, badge: true}
    rules: [required]
  - name: deadline
    type: date
    nullable: true
    list: {sortable: true}
  - name: budget
    type: currency         # decimal 10,2 + تنسيق عرض
    nullable: true
  - name: client_id        # علاقة → حقل select
    type: relation
    relation: belongsTo
    related: Client
    display: name          # الحقل المعروض في القائمة المنسدلة
    foreignKey: client_id
    rules: [required]
  - name: tags
    type: relation
    relation: belongsToMany
    related: Tag
    display: name
    pivot:                # إصلاح ضعف QuickAdminPanel الشهير
      fields:
        - {name: order, type: integer, default: 0}
    list: {show: false}
  - name: attachments
    type: file             # spatie medialibrary عند تفعيل موديول الوسائط
    multiple: true
    list: {show: false}
  - name: is_featured
    type: boolean
    default: false
    list: {show: true}
relations:                # علاقات بدون حقول نموذج (تظهر كألواح قراءة فقط في صفحة العرض)
  - type: belongsTo
    related: Client
    display: name
    quickCreate: true     # اختياري — نافذة إنشاء سريعة (مع client.create فقط)
  - type: hasMany
    related: Task
    foreignKey: project_id            # يظهر كقائمة مهام داخل صفحة المشروع
  - type: morphMany
    related: Comment
    name: comments
```

> `quickCreate` يعمل مع `belongsTo` فقط، ويحترم صلاحية `<related>.create`،
> وينتج نافذة Livewire/Blade بدون أي مكتبة واجهة. ستاك `api` يتجاهله.

### Reports Lite (اختياري)

`project.reports` يضيف لوحة تقارير مشتركة بين الستاكين `livewire` و`blade`
(ستاك `api` يتجاهلها حاليًا). كل تقرير يجمّع موديولًا واحدًا حسب حقل أو تاريخ:

| المفتاح | القيم | ملاحظات |
|---|---|---|
| `name` | snake_case فريد | يُستخدم كمعرّف داخلي |
| `module` | اسم موديول موجود | StudlyCase |
| `type` | `bar` / `line` / `donut` / `table` | الرسم SVG مدمج بلا Chart.js |
| `group_by` | حقل على الموديول أو `created_at`/`updated_at`/`deleted_at` | `deleted_at` يتطلب softDeletes |
| `aggregate` | `count` / `sum` / `avg` / `min` / `max` | |
| `field` | حقل رقمي (`integer`/`decimal`/`currency`) | مطلوب لغير `count` |
| `date_granularity` | `day` / `week` / `month` / `year` | للحقول التاريخية فقط؛ الافتراضي `day` للتاريخ و`month` للـ timestamp |
| `label` | نص أو خريطة لغات | |
| `limit` | 1–100 (افتراضي 12) | أقصى عدد مجموعات |

يولّد ذلك: `ReportController` + `resources/views/craft/reports/index.blade.php`
+ `routes/craft/reports.php` + ترجمات + اختبار Pest، ويضيف رابط «التقارير»
إلى القائمة و`report.view` إلى الـ seeder.

### Settings (اختياري)

`project.settings` يولّد صفحة إعدادات key/value مشتركة بين `livewire` و`blade`
(ستاك `api` يتجاهلها حاليًا)، مع جدول `craft_settings` ونموذج `Setting`
(`Setting::fetch()` / `Setting::store()`) ومسار `craft/settings` محميًا
بصلاحية `settings.manage`:

| المفتاح | القيم | ملاحظات |
|---|---|---|
| `key` | snake_case فريد | معرّف الإعداد |
| `type` | `string` / `text` / `email` / `url` / `integer` / `decimal` / `boolean` / `date` / `color` / `select` | يحدد حقل النموذج والتحقق |
| `default` | قيمة مناسبة للنوع | تُستخدم قبل أول حفظ |
| `required` | `true` / `false` | يمنع الحفظ بقيمة فارغة |
| `options` | قائمة نصوص | مطلوبة لـ `select` فقط |
| `label` | نص أو خريطة لغات | |

يُرفض في التحقق: مفتاح مكرر أو غير snake_case، نوع غير معروف، `options` على
غير `select` أو غيابها عن `select`، `default` غير متوافق مع النوع أو خارج
الخيارات، لغة غير معرّفة، وموديول باسم `Setting` أو جدول `craft_settings`.

### Activity Log (اختياري)

`project.activity_log: true` يفعّل سجل تدقيق بلا اعتماد خارجي بين `livewire`
و`blade` (ستاك `api` يتجاهله). يولّد جدول `craft_activity_log` ونموذج
`Activity` وtrait `LogsActivity` يُحقن في كل الموديلات المولّدة، وصفحة قراءة
فقط على `craft/activity` محمية بـ `activity.view`:

- يسجّل `created` / `updated` / `deleted`، و`restored` للموديلات التي تستخدم
  SoftDeletes فقط.
- في `updated` يحفظ `changes` كـ `field => {old, new}` ويستثني حقول التواريخ.
- يحفظ `causer_id` و`causer_name` تلقائيًا من المستخدم الحالي.
- يُرفض موديول باسم `Activity` أو جدول `craft_activity_log` عند التفعيل.

### Calendar (اختياري)

`project.calendar.sources` يولّد تقويمًا شهريًا مشتركًا بين `livewire` و`blade`
(ستاك `api` يتجاهله). كل مصدر يجمع أحداث موديول من حقل تاريخ:

| المفتاح | القيم | ملاحظات |
|---|---|---|
| `module` | اسم موديول موجود | StudlyCase |
| `date_field` | حقل `date`/`datetime` أو `created_at`/`updated_at`/`deleted_at` | بداية الحدث |
| `end_field` | حقل تاريخ اختياري | يجعل الحدث متعدد الأيام |
| `title_field` | حقل نصي اختياري | الافتراضي: `name` ثم `title` ثم أول حقل نصي |
| `color` | لون hex سداسي مثل `#4f46e5` | الافتراضي: لوحة ألوان تلقائية |
| `label` | نص أو خريطة لغات | يظهر في مفتاح المصادر |

يولّد ذلك: `CalendarController` + `resources/views/craft/calendar/index.blade.php`
+ `routes/craft/calendar.php` + ترجمات + اختبار Pest، ويضيف رابط «التقويم»
إلى القائمة و`calendar.view` إلى الـ seeder. الشبكة بلا أي مكتبة خارجية، وتدعم
التنقل بين الشهور ومصادر متعددة وروابط لصفحات التفاصيل. يُرفض في التحقق:
موديول/حقل غير معروف، حقل غير تاريخي، تكرار المصدر، لون غير صالح، لغة غير
معرّفة، وموديول باسم `Calendar`.

### Impersonation (اختياري)

`project.impersonation: true` يفعّل أداة دعم بين `livewire` و`blade` (ستاك
`api` يتجاهلها): صفحة اختيار مستخدم على `craft/impersonation`، وبدء/إنهاء
جلسة انتحال هوية محفوظة في الجلسة، وشريط تنبيه يُحقن في القائمة المولّدة:

- `GET craft/impersonation` و`POST craft/impersonation/{user}` محميان بـ
  `impersonation.manage` (يُمنح لـ `admin`).
- `DELETE craft/impersonation` متاح لأي مستخدم مسجّل أثناء الانتحال، حتى يعود
  صاحب الجلسة الأصلي بأمان.
- يمنع انتحال النفس والانتحال المتداخل، ويحفظ `craft.impersonator_id` في
  الجلسة لاستعادة الحساب الأصلي.
- يُرفض موديول باسم `Impersonation` عند التفعيل.

## 3. جدول أنواع الحقول (الـ MVP بالخط العريض)

| النوع | عمود DB | Widget في النموذج | عمود القائمة | ملاحظات |
|---|---|---|---|---|
| **string** | varchar(n) | input text | نص | |
| **text** | text | textarea | نص مقطوع | |
| **rich-editor** | longText | محرر تيني/تريكس | HTML آمن | |
| **markdown** | longText | محرر ماركداون | rendered | |
| **integer** / **decimal** / **currency** | int / decimal | number / currency input | قيمة منسّقة | currency يدعم رموز عربية |
| **boolean** | boolean | toggle | ✓/✗ | |
| **date** / **datetime** / **time** | date / dateTime / time | picker | منسّق حسب اللocale | عرض هجري اختياري |
| **enum** | string + PHP Enum | select | badge ملوّن | يولّد `app/Enums/*` |
| **select** (من مصفوفة) | string | select | نص | بدون Enum |
| **multiselect** / **tags** | json | checkboxes / tags-input | عدد | |
| **email** / **phone** / **url** / **password** | varchar | inputs مخصصة | قيمة | phone بتحقق عربي اختياري |
| **image** / **file** | varchar (أو json مع `multiple`) | upload + preview | thumbnail / اسم الملف | تخزين dependency-free على قرص `public`؛ `conversions` اختيارية للصور |
| **relation** | FK حسب العلاقة | select / multiselect | اسم العرض | انظر جدول العلاقات |
| **color** | char(7) | color picker | نقطة لون | |
| **json** | json | key-value editor | — | |
| **uuid** | uuid | نص للقراءة | نص | |

> الأنواع المتبقية للمرحلة 2–3 (key-value مركّب، repeater، builder blocks، computed (readonly من accessor)…)

## 4. العلاقات المدعومة

كل أنواع علاقات Eloquent القياسية مدعومة (11 نوعًا)، بما فيها العلاقات العميقة
(through) والعلاقات متعددة الأشكال (polymorphic):

| النوع | المفاتيح المطلوبة | توليد DB | دالة النموذج | الواجهة |
|---|---|---|---|---|
| `belongsTo` | `related` | عمود FK (+ index) | `belongsTo` | select في النموذج، عمود عرض في الجدول |
| `hasMany` | `related` | عمود FK في الجانب الآخر | `hasMany` | tab تفاصيل داخل صفحة العرض/التعديل |
| `hasOne` | `related` | عمود FK فريد في الجانب الآخر | `hasOne` | حقول مضمّنة في نفس النموذج |
| `hasOneThrough` | `related`, `through` | لا يضيف عمودًا | `hasOneThrough` | حقل مضمّن للقراءة |
| `hasManyThrough` | `related`, `through` | لا يضيف عمودًا | `hasManyThrough` | tab تفاصيل للقراءة |
| `belongsToMany` | `related` | جدول pivot (+ `pivot.fields`) | `belongsToMany` + `withPivot` | multiselect مع تحرير pivot |
| `morphOne` | `related`, `name` | أعمدة morph في الجانب الآخر | `morphOne` | حقل مضمّن |
| `morphMany` | `related`, `name` | أعمدة morph في الجانب الآخر | `morphMany` | tab تفاصيل |
| `morphTo` | `name` | أعمدة morph موجودة في نفس الجدول | `morphTo` | select حسب النوع |
| `morphToMany` | `related`, `name` | جدول pivot polymorphic (+ `pivot.fields`) | `morphToMany` + `withPivot` | multiselect مع تحرير pivot |
| `morphedByMany` | `related`, `name` | يستخدم نفس جدول الـ pivot (يُولّد مرة واحدة) | `morphedByMany` | multiselect مع تحرير pivot |

### 4.1 صياغة العلاقة

داخل ملف الموديول، إمّا كحقل نموذج (`type: relation`) أو كقائمة `relations`
بدون حقل:

```yaml
relations:
  - type: hasMany
    related: Task
    foreignKey: project_id
  - type: hasManyThrough
    related: Task
    through: Project          # الموديول الوسيط — يجب أن يكون معرّفًا
  - type: morphMany
    related: Comment
    name: commentable         # اسم الـ morph — مطلوب
  - type: morphToMany
    related: Tag
    name: taggable
    display: name
    pivot:
      fields:
        - {name: note, type: string, default: ''}
  - type: morphedByMany       # الجانب العكسي في موديول Tag
    related: Project
    name: taggable
```

**قواعد ذكية في مرحلة Resolve:** اكتشاف التبعيات الدائرية بين الجداول، ترتيب الترحيلات topologically، منع FK لجدول غير معرف، اقتراح `index()` تلقائيًا لكل عمود FK وحقول البحث. جدول الـ pivot للعلاقات متعددة الأشكال يُولّد مرة واحدة فقط من جانب `morphToMany`، و`through` يجب أن يشير إلى موديول موجود وإلا يفشل `craft:validate`.

## 5. من `rules` إلى كل شيء (مبدأ المصدر الواحد)

كتابة الحقل مرة واحدة تولّد:
1. **قيد الترحيل:** `required` → ليس nullable؛ `unique` → فهرس فريد؛ `min/max` → طول العمود؛ `in:…` → enum.
2. **قواعد الـ Request:** حرفيًا + قواعد علاقة (`exists:clients,id`).
3. **تحقق الواجهة (Livewire):** `#[Validate]` attributes أو rules property.
4. **ملفات الترجمة:** مفاتيح الأسماء والرسائل لكل لغة مفعّلة.

### 5.1 الحقول المترجمة (`translatable: true`)

أي حقل نصي يمكن أن يحمل قيمة مستقلة لكل لغة مفعّلة في المشروع، بدلًا من
تكرار الحقل يدويًا (`title_en`, `title_ar`…):

```yaml
project:
  locales: [en, ar]
  default_locale: en

fields:
  - name: headline
    type: string           # string | text | rich-editor | markdown
    translatable: true
    rules: [required, max:160]
```

ما يولّده CraftPanel:

| الطبقة | الناتج |
|---|---|
| الترحيل | عمود `json` واحد قابل لـ `null` (`$table->json('headline')->nullable()`). |
| النموذج | cast `'headline' => 'array'` + استخدام `App\Models\Concerns\HasTranslations`. |
| الـ concern | `getTranslation($field, $locale = null)` مع fallback إلى `app.fallback_locale`، و`setTranslation()` و`getTranslations()`. |
| قواعد الـ Request | `headline` → `['array']` (أو `['nullable','array']`)، ثم قاعدة لكل لغة: اللغة الافتراضية `required` ما لم يكن الحقل nullable، وبقية اللغات `nullable`. |
| الواجهة (livewire/blade) | مدخل مستقل لكل لغة مع عرض الخطأ `headline.en`، والجدول/العرض يستخدمان `getTranslation()`. |
| الـ API | يعيد خريطة اللغات الخام كما هي: `{"en": "…", "ar": "…"}`. |
| Factory/Test | قيمة اختبارية لكل لغة. |

قيود مقصودة:

- الأنواع المسموحة فقط: `string`, `text`, `rich-editor`, `markdown`.
- لا يجوز الجمع بين `translatable` و`unique` (لا معنى لقيود فريدة على خريطة JSON).
- البحث/الفرز/الفلترة تُعطّل تلقائيًا لهذه الحقول؛ استخدم حقلًا عاديًا للبحث.
- الحقل يبقى `nullable` على مستوى قاعدة البيانات حتى لو كانت اللغة الافتراضية
  مطلوبة؛ التحقق يتم في طبقة الطلب.

### 5.2 حقول الوسائط (`image` / `file`)

لا يحتاج CraftPanel إلى `spatie/laravel-medialibrary`؛ الرفع والتخزين والحذف
كلها مولّدة اعتمادًا على Laravel فقط:

```yaml
fields:
  - name: cover
    type: image            # صورة واحدة
    rules: [required, max:2048]
    list: {show: true}
    conversions:           # اختياري، للصور فقط
      thumb: {width: 320, height: 240}
      card: {width: 640, quality: 80}

  - name: attachments
    type: file
    multiple: true         # مصفوفة JSON من المسارات
    nullable: true
```

ما يولّده CraftPanel:

| الطبقة | الناتج |
|---|---|
| الترحيل | `string('cover')->nullable()` لصورة واحدة، و`json('attachments')->nullable()` مع `multiple: true`. |
| النموذج | cast `'attachments' => 'array'` + `App\Models\Concerns\HasMediaFields` مع `mediaFields()`. |
| الـ concern | يحذف الملفات من قرص `public` عند الحذف النهائي فقط (force delete)، ويحتفظ بها مع soft deletes. |
| المساعد | `App\Support\MediaStore` (`store`, `storeMany`, `convert`, `conversionPath`, `src`, `delete`, `deleteMany`, `url`, `name`) — بلا أي حزمة خارجية. |
| التحويلات | `conversions` على حقل `image` يضيف `mediaConversions()` للنموذج، ويكتب المشتقات مثل `photo_thumb.jpg` عبر GD بعد الرفع (تُتجاهل بصمت بلا GD). |
| قواعد الطلب | في livewire/blade: `image` أو `file` مع حد أقصى افتراضي (2MB للصور، 10MB للملفات)؛ في API: مسار نصي `string`. الحقل المطلوب يصبح `nullable` عند التعديل. |
| الواجهة | `enctype="multipart/form-data"` تلقائيًا في blade، ومعاينة الملفات الحالية، و`multiple` للمصفوفات. |
| الـ API | يستقبل ويعيد مسارات مخزّنة كنصوص (أو مصفوفة نصوص)، ولا يولّد واجهة رفع. |
| الاختبارات | `Storage::fake('public')` + ملف PNG حقيقي صغير (بدون الحاجة إلى GD) للتأكد من الرفع والحذف. |

قيود مقصودة:

- `multiple` مسموح فقط على `image` و`file`.
- الأعمدة تبقى `nullable` على مستوى قاعدة البيانات؛ اشتراط الرفع قاعدة طلب.
- البحث/الفرز/الفلترة تُعطّل تلقائيًا لحقول الوسائط.
- شغّل `php artisan storage:link` مرة واحدة بعد التوليد ليصل المتصفح إلى الملفات.

## 6. أوامر الـ CLI (عقد الواجهة للمطور)

| الأمر | الوظيفة |
|---|---|
| `craft:install` | تثبيت الأساس (config, providers, Tailwind preset, auth scaffold اختياري, قوائم) |
| `craft:make Project` | إنشاء `craft/modules/project.yaml` مبدئي + توليد فوري |
| `craft:generate` | توليد/تحديث **كل** الموديولات (يمر بالـ Pipeline كاملًا) |
| `craft:generate project` | توليد موديول واحد فقط |
| `craft:diff` | **معاينة بدون كتابة** — ماذا سيتغير بالضبط (dry-run) |
| `craft:validate` | فحص الـ blueprints وإظهار كل الأخطاء دفعة واحدة |
| `craft:rollback project` | حذف ملفات موديول (مع حماية المناطق المحمية + `.bak`) |
| `craft:delete-module project` | حذف الموديول بالكامل: blueprint، ملفات، علاقات، صلاحيات، جداول وسجلات ميجريشن، مع إعادة بناء الجداول المعتمدة |
| `craft:schema [--force] [--fresh] [--drop-only]` | مزامنة قاعدة البيانات مع الـ blueprints: إعادة بناء الجداول مع حفظ الصفوف المشتركة، أو حذفها عند الطلب |
| `craft:module:export / import` | تصدير/استيراد موديول كـ YAML واحد (مشاركة القوالب) |

## 7. أدوات إدارة دورة الحياة (ما يجعله "نظام إدارة مشاريع" وليس سكربت توليد)

- `craft:status` — لوحة نصية: الموديولات، آخر توليد، ملفات متضاربة مع تعديلات يدوية، تحديثات blueprint غير مولّدة بعد.
- `craft.lock` + `.craft/manifest.json` — نقطة مرجعية لإعادة التوليد (تُضاف للـ Git).
- تكامل Git موصى به: الـ blueprints والـ manifest وملفات اللغة تُراجع كـ PR عادي — **التوليد نفسه يمكن أن يكون خطوة CI** (توليد ثم `git diff --exit-code` لضمان أن المُصرف متزامن مع الـ blueprints — مثل `swiftlint`/`openapi generate` في ثقافات الفرق).
