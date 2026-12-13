# دليل CraftPanel الشامل

> **الإصدار:** `0.1.0` (alpha) — نسخة محلية؛ رقم الحزم في Composer هو `0.1.0`.
> **الترخيص:** النواة والستاكات والثيمات وUI Builder بترخيص MIT، وحزمة `craftpanel/pro` تجارية.
> **الفكرة:** تصف الموديولات في YAML، فيولّد CraftPanel لوحة إدارة Laravel كاملة — بكود عادي تملكه أنت، وبدون أي اعتماد على CraftPanel بعد التوليد.

هذا الملف يشرح الحزم كلها، التثبيت، صيغة الـ Blueprint كاملة، الميزات المجانية، ميزات PRO، الأوامر، إعادة التوليد الآمنة، والنشر. التوثيق التفصيلي لكل ميزة موجود أيضًا في مجلد [`docs/`](../) و[`docs/pro/`](../pro/README.md).

---

## المحتويات

1. [نظرة عامة](#1-نظرة-عامة)
2. [المتطلبات](#2-المتطلبات)
3. [الحزم](#3-الحزم)
4. [التثبيت](#4-التثبيت)
5. [سير عمل سريع](#5-سير-عمل-سريع)
6. [إعدادات المشروع `craft.yaml`](#6-إعدادات-المشروع-craftyaml)
7. [ملفات الموديولات](#7-ملفات-الموديولات)
8. [أنواع الحقول](#8-أنواع-الحقول)
9. [العلاقات](#9-العلاقات)
10. [الميزات المجانية الاختيارية](#10-الميزات-المجانية-الاختيارية)
11. [الستاكات والثيمات](#11-الستاكات-والثيمات)
12. [الصلاحيات](#12-الصلاحيات)
13. [الأوامر](#13-الأوامر)
14. [UI Builder](#14-ui-builder)
15. [إعادة التوليد الآمنة](#15-إعادة-التوليد-الآمنة)
16. [حزمة PRO](#16-حزمة-pro)
17. [النشر للإنتاج](#17-النشر-للإنتاج)
18. [استكشاف الأخطاء](#18-استكشاف-الأخطاء)
19. [سيناريوهات سؤال وجواب](#19-سيناريوهات-سؤال-وجواب)
20. [الأسئلة الشائعة](#20-الأسئلة-الشائعة)
21. [الترخيص والتسعير](#21-الترخيص-والتسعير)
22. [خريطة التوثيق](#22-خريطة-التوثيق)
23. [أدوات محلية إضافية (CLI وBuilder)](#23-أدوات-محلية-إضافية-cli-وbuilder)

---

## 1. نظرة عامة

CraftPanel مولد لوحات إدارة **محلي** (local-first) يعمل داخل تطبيق Laravel نفسه:

```
craft.yaml + craft/modules/*.yaml
            │
            ▼
   craft:validate → craft:diff → craft:generate
            │
            ▼
 Laravel app (migrations/models/controllers/views/routes/tests)
```

المبادئ الأساسية:

- **YAML هو مصدر الحقيقة الوحيد.** كل شيء — الحقول، العلاقات، الصلاحيات، التقارير — يُعرَّف في الملفات.
- **Zero Runtime Dependency.** بعد التوليد لا يحتاج التطبيق إلى `craftpanel/*` إطلاقًا؛ يمكنك إزالة الحزم واللوحة تعمل.
- **Open Core.** المجاني كامل وقابل للاستخدام تجاريًا بترخيص MIT. PRO إضافة تجارية اختيارية.
- **`stack` منفصل عن `theme`.** نفس الـ Blueprint ينتج Livewire أو Blade أو JSON API، وكل ستاك يقبل أكثر من ثيم.
- **إعادة توليد آمنة.** تعديلاتك اليدوية داخل المناطق المحمية تنجو، والتضارب يُكتشف قبل الكتابة.

---

## 2. المتطلبات

| المتطلب | الإصدار / ملاحظات |
|---|---|
| PHP | `^8.3` |
| Laravel | `^12.0` أو `^13.0` (حزم `illuminate/*`) |
| قاعدة بيانات | MySQL / PostgreSQL / SQLite (القارئ نفسه لا يفرض نوعًا) |
| `livewire/livewire` | مطلوب لستاك `livewire` فقط (تجلبه الحزمة) |
| `laravel/sanctum` | مطلوب لستاك `api` فقط (تجلبه الحزمة) |
| `spatie/laravel-permission` | تجلبه كل ستاكات الـ CRUD |
| Node + Vite | للستاكين البصريين عند بناء أصول الثيم (Tailwind/Bootstrap) |
| Composer | 2.x |

> لا حاجة لـ GD أو Imagick: رفع الصور والملفات يعمل بدون أي إضافة، واختبارات التوليد تستخدم PNG حقيقيًا مضمّنًا في الاختبار. تحويلات الصور الاختيارية تستخدم GD عند توفرها وتُتجاهل بصمت عند غيابه.

---

## 3. الحزم

المشروع Monorepo. كل حزمة قابلة للتثبيت منفصلة:

| الحزمة | الدور | تعتمد على |
|---|---|---|
| `craftpanel/core` | محرك الـ Blueprint، الـ Resolver، المولد، الأوامر، الـ manifest | `illuminate/*`, `symfony/yaml` |
| `craftpanel/stack-livewire` | توليد مكونات Livewire 3 للجداول والنماذج | core + Livewire |
| `craftpanel/stack-blade` | توليد Controllers + FormRequests + Blade views (بدون Livewire) | core |
| `craftpanel/stack-api` | توليد JSON Controllers + API Resources + routes | core + Sanctum |
| `craftpanel/themes` | ثيمات الواجهة: **Asil** (Tailwind، RTL-first) و**AdminLTE 4** (Bootstrap، MIT) | core |
| `craftpanel/ui-builder` | محرر محلي للـ Blueprints داخل المتصفح | core + Livewire |
| `craftpanel/pro` | إضافات تجارية (Multi-Tenancy، Import/Export، Approvals، …) | core — وقت التوليد فقط |

بنية الريبو:

```
packages/
  core/            # المحرك والأوامر
  stacks/
    livewire/      # ستاك Livewire
    blade/         # ستاك Blade
    api/           # ستاك JSON API
  themes/          # asil + adminlte4
  ui-builder/      # المحرر المحلي
  pro/             # الحزمة التجارية (منفصلة الترخيص)
demo-app/          # Blueprint تجريبي لكل الميزات المجانية
demo-app-pro/      # نفس المثال + كل ميزات PRO
docs/              # التوثيق
e2e/               # سيناريو التوليد والاختبار الكامل
```

---

## 4. التثبيت

### 4.1 من الريبو الحالي (نسخة ألفا)

الحزم **لم تُنشر على Packagist بعد**، والإصدار المحلي الحالي هو `0.1.0`.
ثبّتها من نسخة محلية من الريبو عبر Composer path repositories، مع تثبيت
الإصدارات حتى لا يعتمد الأمر على اسم فرع Git.

**أ) أضف مستودعَي المسار إلى `composer.json` في تطبيقك:**

```json
"repositories": [
    {
        "type": "path",
        "url": "/path/to/craftpanel/packages/*",
        "options": {
            "symlink": true,
            "versions": {
                "craftpanel/core": "0.1.0",
                "craftpanel/themes": "0.1.0",
                "craftpanel/ui-builder": "0.1.0",
                "craftpanel/pro": "0.1.0"
            }
        }
    },
    {
        "type": "path",
        "url": "/path/to/craftpanel/packages/stacks/*",
        "options": {
            "symlink": true,
            "versions": {
                "craftpanel/stack-livewire": "0.1.0",
                "craftpanel/stack-blade": "0.1.0",
                "craftpanel/stack-api": "0.1.0"
            }
        }
    }
]
```

> إذا كان لديك `repositories` مسبقًا، أضف العنصرين إلى نفس المصفوفة. وإذا
> أردت نسخًا مباشرًا بدل symlink، اجعل `symlink` بقيمة `false`.

**ب) اختر ستاكًا واحدًا وثبّته بإصداره:**

```bash
composer require "craftpanel/stack-livewire:^0.1" "craftpanel/themes:^0.1"
# أو
composer require "craftpanel/stack-blade:^0.1" "craftpanel/themes:^0.1"
# أو (بدون واجهات)
composer require "craftpanel/stack-api:^0.1"
```

`craftpanel/core` يُثبّت تلقائيًا كاعتماد لكل ستاك، فلا تحتاج إلى طلبه في
الأمر. وتحتاج حزمة `craftpanel/themes` إلى الستاكين البصريين فقط.

اختياريًا:

```bash
composer require "craftpanel/ui-builder:^0.1"   # المحرر المحلي
composer require "craftpanel/pro:^0.1"          # للمرخصين فقط (يتطلب ext-sodium)
```

> **بديل سريع بدون تثبيت إصدار:** استخدم `:@dev` مع الحزم، مثل
> `composer require craftpanel/stack-livewire:@dev craftpanel/themes:@dev`.
> هذا يثبّتها من فرع الريبو الحالي بدلًا من رقم إصدار محدد.

| الحزمة | الإصدار الحالي | ملاحظة |
|---|---|---|
| `craftpanel/core` | `0.1.0` | يُثبّت تلقائيًا |
| `craftpanel/stack-livewire` | `0.1.0` | يتطلب Livewire 3.5+ |
| `craftpanel/stack-blade` | `0.1.0` | بدون Livewire |
| `craftpanel/stack-api` | `0.1.0` | يتطلب Sanctum 4+ |
| `craftpanel/themes` | `0.1.0` | للستاكين البصريين |
| `craftpanel/ui-builder` | `0.1.0` | اختياري |
| `craftpanel/pro` | `0.1.0` | تجاري، للمرخصين |

**ج) إن ظهر خطأ «Could not find a version»:** تأكد أن كتلة `options.versions`
أعلاه موجودة فعلًا في `composer.json` (أو استخدم `:@dev`)، ثم أعد أمر
`composer require` نفسه (أو `composer update --no-interaction`).

### 4.2 بعد النشر على Packagist (لاحقًا)

```bash
composer require "craftpanel/stack-blade:^0.1" "craftpanel/themes:^0.1"
php artisan craft:install --stack=blade --theme=asil
```

### 4.3 تجهيز تسجيل الدخول

الستاكان البصريان يستخدمان `auth` middleware، فتحتاج صفحة تسجيل دخول. أسرع خيار هو Breeze:

```bash
composer require laravel/breeze --dev
php artisan breeze:install blade
npm install && npm run build
```

ستاك `api` لا يحتاج صفحة دخول: مساراته تستخدم `auth:sanctum`، وتصدر التوكنات من كودك.

### 4.4 تنفيذ `craft:install`

```bash
php artisan craft:install --stack=blade --theme=asil
```

يفعل التالي:

1. ينشئ `craft.yaml` و`craft/modules/` إن لم يكونا موجودين.
2. للستاكين البصريين: ينشر ملفات الثيم إلى `resources/views/craft/` و`resources/css/craft.css` و`resources/js/craft.js`، ويكتب `resources/views/craft/partials/livewire-{styles,scripts}.blade.php`، ويضيف CSS/JS إلى مدخلات Vite.
3. ينشئ `App\Providers\CraftPanelServiceProvider` الذي يحمّل `routes/craft/*.php` داخل `web` و`routes/api-craft/*.php` تحت `/api`.
4. يضيف `HasRoles` إلى `App\Models\User` (و`HasApiTokens` لستاك API).
5. يحمي تسجيل الحزمة الاختيارية للـ tenancy إذا كانت PRO مفعّلة.

خيارات:

| الخيار | المعنى |
|---|---|
| `--stack=livewire\|blade\|api` | الستاك |
| `--theme=asil\|adminlte4` | الثيم (الستاكات البصرية فقط) |
| `--force` | إعادة نشر ملفات الثيم الموجودة (عند تبديل الثيم) |
| `--skip-user-patch` | لا تعدّل موديل `User` (أضف الـ traits يدويًا) |

> بعد تثبيت PRO لاحقًا وتفعيل `project.pro.tenancy` أعد تشغيل `php artisan craft:install` مرة واحدة لتسجيل `ResolveTenant` في مجموعة `web`.

### 4.5 أول تشغيل

```bash
php artisan migrate
php artisan db:seed --class=CraftPermissionsSeeder
php artisan tinker --execute="App\Models\User::first()->assignRole('admin')"
php artisan serve
# افتح http://127.0.0.1:8000/craft/projects
```

---

## 5. سير عمل سريع

```bash
# 1) موديول جديد + حقول سريعة + توليد فوري
php artisan craft:make Project --fields="name:string, status:enum?options=draft|active|done"

# 2) عدّل الـ Blueprint أو أضف علاقات في craft/modules/project.yaml

# 3) تحقق ثم شوف الفرق ثم ولّد
php artisan craft:validate
php artisan craft:diff
php artisan craft:generate

# 4) قاعدة البيانات + الصلاحيات
php artisan migrate
php artisan db:seed --class=CraftPermissionsSeeder
```

الـ Blueprint التجريبي الكامل (كل الأنواع والعلاقات والميزات المجانية) في [`demo-app/`](../../demo-app/)، والنسخة التي تضيف PRO في [`demo-app-pro/`](../../demo-app-pro/).

---

## 6. إعدادات المشروع `craft.yaml`

```yaml
schema: 1
project:
  name: CraftFlow
  stack: blade                 # livewire | blade | api
  theme: asil                  # asil | adminlte4
  locales: [en, ar]
  default_locale: en

  activity_log: true
  impersonation: true

  reports:
    - name: projects_by_status
      module: Project
      type: bar
      group_by: status
      aggregate: count
      label: {en: Projects by status, ar: المشاريع حسب الحالة}

  settings:
    - key: site_name
      type: string
      default: CraftFlow
      required: true
      label: {en: Site name, ar: اسم الموقع}

  calendar:
    sources:
      - module: Task
        date_field: due_date
        title_field: title
        label: {en: Task due dates, ar: مواعيد المهام}

  pro:                          # اختياري — انظر القسم 16
    notifications: true
```

| المفتاح | القيم | ملاحظات |
|---|---|---|
| `schema` | `1` | إصدار صيغة الـ Blueprint |
| `name` | نص | اسم التطبيق/اللوحة |
| `stack` | `livewire`, `blade`, `api` | ستاك واحد لكل مشروع |
| `theme` | `asil`, `adminlte4` | للستاكين البصريين |
| `locales` | قائمة | كل لغة تُولَّد لها ملفات ترجمة |
| `default_locale` | لغة من القائمة | لغة النماذج والترجمة الافتراضية |
| `reports` | قائمة تقارير | Reports Lite — القسم 10.1 |
| `settings` | قائمة إعدادات | صفحة Settings — القسم 10.2 |
| `activity_log` | `true/false` | سجل النشاط — القسم 10.3 |
| `calendar` | `{sources: [...]}` أو قائمة | التقويم — القسم 10.4 |
| `impersonation` | `true/false` | انتحال الهوية — القسم 10.5 |
| `pro` | كائن | حزمة PRO — القسم 16 |

> مفاتيح المشروع غير المعروفة تُحفظ كما هي (مهم لـ PRO وللـ UI Builder)، لكنها لا تُنفَّذ.

---

## 7. ملفات الموديولات

كل موديول في ملف مستقل: `craft/modules/{Module}.yaml`، والاسم **مفرد** بصيغة `StudlyCase`.

```yaml
schema: 1
module: Project                 # مطلوب — مفرد StudlyCase
label: {en: project, ar: مشروع}   # اختياري — الاسم المفرد في عنواني إضافة/تعديل
navigation:                      # اختياري — موضع الرابط في الشريط الجانبي
  parent: Work                   # مجموعة نصية حرة
  parent_icon: briefcase
  icon: folder
  order: 10
table: projects                 # اختياري — يُستنبط
model: App\Models\Project       # اختياري — يُستنبط
softDeletes: true
timestamps: true
permissions: [view, create, update, delete, restore, forceDelete]

fields:
  - name: name
    type: string
    length: 191
    unique: true
    rules: [required, max:191]
    list: {show: true, searchable: true, sortable: true}
    form: {colSpan: 6, placeholder: "اسم المشروع"}
    label: {en: Name, ar: الاسم}

  - name: status
    type: enum
    options: [planning, active, done]
    default: planning
    rules: [required]
    list: {show: true, badge: true, filter: true}
    label: {en: Status, ar: الحالة}

relations:
  - type: belongsTo
    related: Client
    display: name

  - type: belongsToMany
    related: Tag
    display: name
    pivot:
      fields:
        - {name: note, type: string, default: ''}

  - type: hasMany
    related: Task
    foreignKey: project_id

  - type: morphMany
    related: Comment
    name: commentable
```

| المفتاح | مطلوب | ملاحظات |
|---|---|---|
| `schema` | نعم | `1` |
| `module` | نعم | مفرد StudlyCase، ويُشتق منه الجدول/الموديل/المسارات/الصلاحيات |
| `label` | لا | اسم مفرد لكل لغة، يُستخدم في عنواني `Add …` / `Edit …`؛ عند الغياب يُشتق من اسم الموديول |
| `table` | لا | اسم جدول مخصص |
| `model` | لا | FQCN مخصص للموديل |
| `softDeletes` | لا | يضيف `deleted_at` ويدعم `restore` |
| `timestamps` | لا | افتراضي `true` |
| `permissions` | لا | الافتراضي `[view, create, update, delete]`؛ القيم المسموحة: `view`, `create`, `update`, `delete`, `restore`, `forceDelete` |
| `fields` | نعم عمليًا | قائمة الحقول |
| `relations` | لا | كل العلاقات تُعرَّف هنا (وليس كحقل `type: relation`) |
| `navigation` | لا | `parent` و`parent_icon` و`icon` و`order` للشريط الجانبي بالأيقونات |

> `softDeletes: true` + صلاحية `restore` يولّدان زر استعادة ومسار `restore` في الستاكين البصريين وواجهة API.

### 7.1 التنقل والعناوين

يجمع `navigation.parent` عدة موديولات تحت مجموعة قابلة للطي في الشريط الجانبي.
يمكن استخدام أي اسم نصي للمجموعة، وعند تشارك أكثر من موديول في المجموعة نفسها
يُستخدم `parent_icon` الخاص بالموديول الأول. بدون `parent` يظهر الموديول كرابط
مستقل. الأيقونات من مجموعة `CraftPanel\Support\Icons` المدمجة دون أي تبعية
خارجية (ويعرضها UI Builder)، و`order` يضبط الترتيب داخل المجموعة. يُصدر زر المجموعة الآن `aria-expanded="true|false"` صريحًا، والظهور مسؤولية CSS عبر hooks الثيم (`craft-*`)، فلا تُفتح المجموعة إلا في صفحتها النشطة أو بعد نقرة صريحة.

تستخدم شاشتا الإضافة والتعديل قيمة `label` المفردة عند وجودها:

```yaml
label: {en: governorate, ar: محافظة}
```

فيُولَّد `Add governorate` / `Edit governorate` بالإنجليزية،
و`إضافة محافظة` / `تعديل محافظة` بالعربية. بدون `label` يُشتق الاسم الإنجليزي
من اسم الموديول.

### 7.2 أدوات الجدول المدمجة

تتضمن شاشة القائمة أزرار أيقونات لكل صف (عرض، تعديل، حذف، استعادة) وشريط أدوات
بدون أي إطار عمل: **طباعة**، **تصدير CSV**، **نسخ**، و**إظهار/إخفاء الأعمدة**.
يعمل الشريط على عناصر الجدول المُولّدة مباشرة، لذلك لا يحتاج DataTables ولا jQuery
ولا خط ويب ولا CDN، ويستمر التطبيق في العمل دون تثبيت CraftPanel. يصدّر الخياران
CSV والنسخ الأعمدة والصفوف الظاهرة فقط، وتخفي الطباعة شريط الأدوات وأزرار الصفوف
والقائمة الجانبية.

### 7.3 DataTables اختياري

الافتراض يبقى بدون أطر عمل. لتفعيل واجهة البحث والفرز الكاملة في DataTables،
فعّلها من الـ blueprint:

```yaml
project:
  tables:
    engine: datatables   # الافتراضي: builtin
    page_length: 25      # اختياري، عدد صحيح موجب
    searching: true      # اختياري، الافتراضي true
    ordering: true       # اختياري، الافتراضي true
    info: false          # اختياري، الافتراضي false
```

عندها يكتب `craft:generate` نسخة **محلية مرخّصة MIT من DataTables 3** داخل
`public/vendor/craft/datatables/` (بدون CDN وخطوة npm و jQuery)، مع جزء Blade صغير
يهيّئها على `[data-craft-table]`. تُولَّد سلاسل اللغة لكل لغة مُهيّأة في
`lang/{locale}/craft/datatables.php`، وتحصل صفحات `dir="rtl"` على تخطيط RTL
ومحاذاة يمين لمربع البحث. جداول Livewire تُدمّر وتُعاد تهيئتها بعد كل تحديث DOM.
يبقى البحث والترشيح والترقيم في جهة السيرفر هو المرجع، لذا إعداد `paging` يظل
`false` افتراضيًا لتجنب ترقيم ثانٍ داخل الصفحة الواحدة.

ستاك `api` يتجاهل `project.tables` تمامًا، فيمكن لملف blueprint واحد أن يولّد
الستاكات الثلاثة. التطبيق المولّد يملك الملفات المنسوخة ويستمر في العمل بعد إلغاء
تثبيت CraftPanel.

---

## 8. أنواع الحقول

| النوع | عمود قاعدة البيانات | عنصر النموذج | ملاحظات |
|---|---|---|---|
| `string` | varchar | نص | `length` اختياري |
| `text` | text | textarea | يظهر بعرض كامل |
| `rich-editor` | longText | textarea | HTML |
| `markdown` | longText | textarea | Markdown |
| `integer` | integer | رقم | |
| `decimal` | decimal | رقم | `precision` / `scale` |
| `currency` | decimal | رقم | تنسيق عملة في العرض |
| `boolean` | boolean | toggle | فلتر افتراضي |
| `date` | date | منتقي تاريخ | |
| `datetime` | dateTime | منتقي تاريخ ووقت | |
| `time` | time | منتقي وقت | |
| `enum` | varchar | select | يولّد PHP Enum + badge افتراضي |
| `select` | varchar | select | يحتاج `options` بدون Enum |
| `multiselect` | json | متعدد | cast `array` |
| `tags` | json | وسوم | cast `array` |
| `email` | varchar | بريد | |
| `phone` | varchar | هاتف | |
| `url` | varchar | رابط | |
| `password` | varchar | كلمة مرور | يُستثنى من Import/Export |
| `color` | varchar(7) | منتقي لون | |
| `json` | json | محرر JSON | cast `array` |
| `uuid` | uuid | نص | |
| `image` | varchar أو json | رفع صورة | `multiple: true` يخزّن مصفوفة |
| `file` | varchar أو json | رفع ملف | نفس المنطق |

### 8.1 مفاتيح الحقل

| المفتاح | المعنى |
|---|---|
| `name` | اسم الحقل snake_case |
| `type` | أحد الأنواع أعلاه |
| `length` | طول عمود النص |
| `precision` / `scale` | لدقة `decimal`/`currency` |
| `nullable` | يسمح بالقيمة الفارغة |
| `unique` | فهرس فريد + `Rule::unique()->ignore()` عند التعديل |
| `default` | القيمة الافتراضية |
| `options` | قائمة قيم `enum`/`select` (إلزامية لهما) |
| `rules` | قواعد تحقق Laravel القياسية |
| `list` | إعدادات عمود الجدول |
| `form` | إعدادات حقل النموذج |
| `label` | خريطة ترجمة `{en: …, ar: …}` |
| `translatable` | JSON لكل لغة — للنصوص فقط |
| `multiple` | للـ `image`/`file` فقط |
| `conversions` | للـ `image` فقط — أحجام مشتقة بأسماء (انظر 8.6) |

### 8.2 إعدادات `list`

| المفتاح | الافتراضي |
|---|---|
| `show` | `true` إلا للنصوص الطويلة والملفات والـ JSON |
| `searchable` | `false` (يُعطَّل تلقائيًا للحقول المترجمة والوسائط) |
| `sortable` | `true` للأنواع القابلة للفرز |
| `filter` | `true` لـ `enum`/`select`/`boolean` |
| `badge` | `true` لـ `enum` |

### 8.3 إعدادات `form`

| المفتاح | الافتراضي |
|---|---|
| `colSpan` | `6` (و`12` للنصوص الطويلة)، من 1 إلى 12 |
| `help` | نص مساعدة تحت الحقل |
| `placeholder` | نص مؤقت |
| `rows` | عدد صفوف الـ textarea |

### 8.4 قواعد التحقق

`rules` تُمرَّر إلى FormRequest/مكوّن Livewire كما هي (قواعد Laravel: `required`, `nullable`, `string`, `integer`, `numeric`, `email`, `url`, `min`, `max`, `in`, `date`, `after`, `before`, `regex`, …). مع ملاحظات:

- `unique` تُعالج ككائن `Rule::unique(table, column)->ignore($record)` عند التعديل.
- الحقول المترجمة تتحول إلى قاعدة لكل لغة: `headline` → `array`، و`headline.en` → `required` (أو `nullable`)، وباقي اللغات `nullable`.
- ملفات الوسائط تُتحقق كـ `image`/`file` مع حد 2MB للصور و10MB للملفات افتراضيًا، و`string` في API.
- `max` على النص يُستخدم أيضًا لضبط طول العمود عند غياب `length`.

### 8.5 الحقول المترجمة

```yaml
fields:
  - name: headline
    type: string
    translatable: true
    rules: [required, max:160]
    label: {en: Headline, ar: العنوان}
```

- تُخزَّن في عمود JSON واحد: `{"en":"…","ar":"…"}` مع cast `array`.
- يولّد `App\Models\Concerns\HasTranslations`:

```php
$project->getTranslation('headline');        // اللغة الحالية ثم fallback
$project->getTranslation('headline', 'ar');
$project->setTranslation('headline', 'ar', 'العنوان');
$project->getTranslations('headline');
```

- النماذج تعرض حقلًا لكل لغة، والـ API يعيد خريطة اللغات كما هي.
- لا يمكن دمج `translatable` مع `unique`، ولا البحث/الفرز/الفلترة عليه.

### 8.6 الوسائط

```yaml
fields:
  - name: cover
    type: image
    rules: [required, max:2048]
    conversions:
      thumb: {width: 320, height: 240}
      card: {width: 640, quality: 80}
  - name: attachments
    type: file
    multiple: true
    nullable: true
```

- التخزين على قرص `public` عبر `App\Support\MediaStore` (بدون أي حزمة).
- `HasMediaFields` على الموديل، والحذف الفعلي للملفات عند force delete.
- استبدال الملف عند الحفظ، ومعاينة الموجود مسبقًا.
- `php artisan storage:link` مرة واحدة بعد التوليد.
- في API تُرسَل/تُعاد المسارات النصية فقط.

**تحويلات الصور (اختيارية).** أضف `conversions` إلى حقل `image` لتوليد أحجام
مصغّرة بعد كل رفع. كل إدخال يقبل `width` و`height` و`quality` (1–100)، مع
اشتراط أحدهما على الأقل (`width` أو `height`). تُصغَّر الصورة بنسبة ثابتة ولا
تُكبَّر أبدًا. تُكتب المشتقات بجانب الأصل باسم `photo_thumb.jpg`، وتفضّل
معاينة الواجهة نسخة `thumb` ثم ترجع إلى الأصل عند غيابها. استبدال الملف أو
حذف السجل نهائيًا يحذف المشتقات مع الأصل.

تعتمد التحويلات على امتداد GD وتُتجاهل بصمت عند غيابه، لذا يبقى الرفع
واختبارات التوليد تعمل على خوادم بلا GD (يُخزَّن الملف الأصلي دائمًا). يحافظ
محرر الواجهة (UI Builder) على التحويلات المعرَّفة في YAML؛ عدّلها في ملف
الـ blueprint.

---

## 9. العلاقات

كل العلاقات تُعرَّف تحت `relations`، وليس كحقل `type: relation` (هذا النوع مرفوض من `craft:validate`).

| النوع | المفاتيح المطلوبة | ما يولّده | الواجهة |
|---|---|---|---|
| `belongsTo` | `related` | عمود FK + index + دالة `belongsTo` | select في النموذج، وعرض في الجدول |
| `hasMany` | `related` | لا يضيف عمودًا | لوح قراءة فقط في صفحة العرض/التعديل |
| `hasOne` | `related` | لا يضيف عمودًا | لوح قراءة فقط |
| `hasOneThrough` | `related`, `through` | لا يضيف عمودًا | لوح قراءة |
| `hasManyThrough` | `related`, `through` | لا يضيف عمودًا | لوح قراءة |
| `belongsToMany` | `related` | جدول pivot (+ `pivot.fields`) | multiselect + تحرير أعمدة الـ pivot |
| `morphOne` | `related`, `name` | أعمدة morph على الجانب الآخر | لوح قراءة |
| `morphMany` | `related`, `name` | أعمدة morph على الجانب الآخر | لوح قراءة |
| `morphTo` | `name` | يستخدم أعمدة morph الموجودة | select حسب النوع |
| `morphToMany` | `related`, `name` | جدول pivot polymorphic | multiselect + pivot |
| `morphedByMany` | `related`, `name` | يستخدم نفس جدول الـ pivot (يُولَّد مرة واحدة) | multiselect + pivot |

### 9.1 صياغة العلاقة

```yaml
relations:
  - type: belongsTo
    related: Client
    foreignKey: client_id       # اختياري — يُستنبط
    display: name               # الحقل المعروض في القائمة المنسدلة
    nullable: true              # اختياري — يسمح بأن يكون المفتاح الأجنبي NULL

  - type: hasMany
    related: Task
    foreignKey: project_id

  - type: hasManyThrough
    related: Task
    through: Project            # موديول وسيط موجود

  - type: belongsToMany
    related: Tag
    display: name
    pivot:
      fields:
        - {name: order, type: integer, default: 0}
        - {name: note, type: string, default: ''}

  - type: morphMany
    related: Comment
    name: commentable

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

المفاتيح:

| المفتاح | الاستخدام |
|---|---|
| `type` | نوع العلاقة |
| `related` | اسم الموديول المرتبط (StudlyCase) |
| `name` | اسم الـ morph (إلزامي لعلاقات morph) |
| `display` | عمود العرض في القوائم المنسدلة |
| `foreign_key` (أو `foreignKey` القديم) | اسم عمود المفتاح الأجنبي لـ `belongsTo`/`hasOne`/`hasMany` |
| `local_key` | المفتاح المحلي لـ `hasOne`/`hasMany`؛ وعلى `belongsTo` يعمل كاسم FK إذا لم يُحدَّد `foreign_key` |
| `owner_key` | مفتاح المالك في `belongsTo` (يُستخدم في `constrained()` وقاعدة `exists`) |
| `first_key` / `second_key` | مفاتيح through في `hasOneThrough`/`hasManyThrough` |
| `pivot_table` | اسم جدول الربط في `belongsToMany`/`morphToMany`/`morphedByMany` |
| `morph_type` | اسم عمود نوع الـ morph (اختياري؛ الافتراضي هو الاسم التقليدي) |
| `with` | مسار أو قائمة مسارات لتحميل العلاقات المتداخلة (`project.owner`) |
| `through` | الموديول الوسيط في علاقات through |
| `nullable` | يجعل مفتاح `belongsTo` الأجنبي قابلًا لـ NULL (في الترحيل والتحقق) |
| `pivot.fields` | أعمدة إضافية في جدول الربط (`name`/`type`/`default`) |
| `quickCreate` | `true` على علاقة `belongsTo` لإضافة نافذة إنشاء سريع (انظر أدناه) |

### 9.2 إنشاء سريع اختياري

إضافة `quickCreate: true` على علاقة `belongsTo` تسمح بإنشاء السجل المرتبط دون
مغادرة النموذج:

```yaml
relations:
  - type: belongsTo
    related: Client
    display: name
    quickCreate: true
```

القواعد:

- علاقات `belongsTo` فقط مؤهّلة؛ بقية الأنواع تتجاهل المفتاح.
- يجب أن يكون لدى المستخدم صلاحية `<related>.create` (مثل `client.create`)؛
  بدونها تُخفى النافذة ويُمنع الوصول إلى نقطة النهاية.
- تعرض النافذة الحقول القابلة للملء في الموديول المرتبط، وتستخدم رسائل التحقق
  المساحة `quick.<column>.<field>` حتى لا تتأثر قواعد النموذج العادية.
- بعد النجاح يُحدَّث حقل الاختيار ويُختار السجل الجديد. في Livewire تُستخدم
  `wire:submit`/`wire:model`، وفي Blade مسار POST ونافذة مخفية يظهرها
  `data-craft-quick-open`.
- ستاك `api` يتجاهل `quickCreate` لعدم وجود نموذج HTML يُوسَّع.

قواعد يفرضها `craft:validate`:

- `related` و`through` يجب أن يشيرا إلى موديولات معرّفة.
- يجب ألا تسبب العلاقات دورات FK غير قابلة للترتيب.
- `pivot` مسموح فقط لـ `belongsToMany`/`morphToMany`/`morphedByMany` ويجب أن يحتوي `fields`.
- العلاقات العكسية تُعرض **للقراءة فقط** في اللوحة، مع روابط للسجلات المرتبطة.
- جدول pivot متعدد الأشكال يُولَّد مرة واحدة فقط.

### 9.3 تحكّم دقيق في المفاتيح والتحميل المتداخل

عندما لا تكفي أسماء الأعمدة الافتراضية، يمكنك تحديد مفاتيح Eloquent صراحةً؛ فيُكتب المعامل الثالث والرابع في دالة العلاقة، ويظهر العمود في الميجريشن وقواعد التحقق:

```yaml
relations:
  - type: belongsTo
    related: Client
    foreign_key: client_uuid
    owner_key: uuid
    with: [country.clients]

  - type: hasMany
    related: Project
    foreign_key: client_uuid
    local_key: code

  - type: hasManyThrough
    related: Task
    through: Project
    first_key: client_uuid
    second_key: project_uuid

  - type: belongsToMany
    related: Tag
    pivot_table: project_tags_v2
    with: tags.media

  - type: morphMany
    related: Comment
    name: commentable
    morph_type: owner_type
```

- `with` يقبل نصًا أو قائمة، ويُدمج ويُكرَّر تلقائيًا في استعلامات القائمة والعرض وواجهة API وLivewire. المسارات النقطية مثل `country.clients` تعمل كما في Eloquent.
- `morph_type` هو **اسم عمود النوع** في قاعدة البيانات؛ عند تحديده يُولَّد عمودا `owner_type`/`owner_id` مع فهرس بدل `nullableMorphs()`، ويُمرَّر صراحةً إلى `morphTo`/`morphOne`/`morphMany` /`morphToMany`. تركه `null` يحافظ على الإخراج القديم.
- `pivot_table` يُنتقل إلى الجانب العكسي لأزواج morph، فلا ينشأ جدول pivot مزدوج.
- يتحقق `craft:validate` من موضع كل مفتاح وشكل اسم العمود والمسار النقطي، ويرفض المفاتيح غير المعروفة. الأنواع الإحدى عشر موجودة كما هي.

---

## 10. الميزات المجانية الاختيارية

كل الميزات التالية تعمل على `livewire` و`blade`، ويتجاهلها ستاك `api` بهدوء.

### 10.1 Reports Lite

```yaml
project:
  reports:
    - name: tasks_by_priority
      module: Task
      type: bar                 # bar | line | donut | table
      group_by: priority        # حقل، أو created_at/updated_at/deleted_at
      aggregate: count          # count | sum | avg | min | max
      label: {en: Tasks by priority, ar: المهام حسب الأولوية}

    - name: budget_by_status
      module: Project
      type: bar
      group_by: status
      aggregate: sum
      field: budget             # مطلوب لغير count

    - name: tasks_created_monthly
      module: Task
      type: line
      group_by: created_at
      date_granularity: month   # day | week | month | year
      aggregate: count
      limit: 12                 # 1..100
```

- يولّد `ReportController` + صفحة `/craft/reports` + routes + ترجمات + اختبار.
- رسوم SVG مدمجة بدون Chart.js.
- الصلاحية: `report.view` (تُمنح لـ `admin` في الـ seeder).
- `field` مطلوب لـ `sum`/`avg`/`min`/`max` ويجب أن يكون `integer`/`decimal`/`currency`.
- `deleted_at` يتطلب `softDeletes: true`.

### 10.2 Settings

```yaml
project:
  settings:
    - key: site_name
      type: string
      default: CraftFlow
      required: true
      label: {en: Site name, ar: اسم الموقع}

    - key: default_currency
      type: select
      options: [USD, EUR, SAR]
      default: USD

    - key: maintenance_mode
      type: boolean
      default: false
```

- الأنواع: `string`, `text`, `email`, `url`, `integer`, `decimal`, `boolean`, `date`, `color`, `select`.
- يولّد جدول `craft_settings`، موديل `App\Models\Setting`، صفحة `/craft/settings`، routes، ترجمات، اختبار.
- الصلاحية: `settings.manage`.

```php
Setting::fetch('site_name');
Setting::store('site_name', 'CraftFlow');
```

### 10.3 Activity Log

```yaml
project:
  activity_log: true
```

- جدول `craft_activity_log` + موديل `Activity` + trait `LogsActivity` يُضاف لكل موديول مولَّد.
- يسجل `created` / `updated` / `deleted` / `restored` مع المستخدم المسؤول وفرق `field => {old, new}`.
- صفحة قراءة فقط: `/craft/activity`.
- الصلاحية: `activity.view`.
- حزمة PRO `audit_ui` تبني فوق نفس الجدول بدون أي ترحيل إضافي.

### 10.4 Calendar

```yaml
project:
  calendar:
    sources:
      - module: Task
        date_field: due_date
        title_field: title
        label: {en: Task due dates, ar: مواعيد المهام}

      - module: Project
        date_field: start_date
        end_field: due_date      # حدث متعدد الأيام (اختياري)
        title_field: name
        color: '#0ea5e9'
        label: {en: Projects, ar: المشاريع}
```

- يولّد `CalendarController` + شبكة شهرية بدون مكتبات + تنقل سابق/تالي/اليوم + مفتاح مصادر.
- المسار: `/craft/calendar`، الصلاحية: `calendar.view`.
- يمكن استخدام `created_at`/`updated_at`/`deleted_at` كحقل تاريخ.

### 10.5 Impersonation

```yaml
project:
  impersonation: true
```

- يولّد `ImpersonationController` + صفحة `/craft/impersonation` + بدء/إنهاء + شريط تنبيه في القائمة + ترجمات + اختبار.
- الصلاحية: `impersonation.manage` لبدء الانتحال.
- يمنع انتحال النفس أو الانتحال المتداخل، ويحفظ المستخدم الأصلي في الـ session، ويظل زر العودة متاحًا للمستخدم المنتحَل.

---

## 11. الستاكات والثيمات

### 11.1 مقارنة الستاكات

| | `livewire` | `blade` | `api` |
|---|---|---|---|
| الواجهة | مكونات Livewire 3 + Blade | Controllers + Blade | JSON فقط |
| Livewire | مطلوب | غير مطلوب | غير مطلوب |
| المصادقة | session (`auth`) | session (`auth`) | Sanctum (`auth:sanctum`) |
| المسارات | `/craft/{modules}` | `/craft/{modules}` | `/api/craft/{modules}` |
| المناسب لـ | لوحات تفاعلية سريعة | تطبيقات خفيفة/كلاسيكية | موبايل/SPA/تكاملات |

المولَّد المشترك في كل ستاك:

- Migrations, Models, Enums, Policies, Factories.
- FormRequests (للستاكين البصريين) أو تحقق داخل الكونترولر.
- `CraftPermissionsSeeder` و`tests/Craft/CraftTestSupport.php` واختبار Pest لكل موديول.
- ملفات ترجمة لكل `locales`.

ملاحظات API:

- كل قائمة تدعم `search`, `sort`, `direction`, فلاتر الحقول، و`trashed=1`، بصفحات من 15 سجلًا.
- استخدم توكن Sanctum:

```php
$token = App\Models\User::first()->createToken('mobile')->plainTextToken;
```

```bash
curl -H "Authorization: Bearer $TOKEN" \
  "http://127.0.0.1:8000/api/craft/projects?search=alpha&sort=name&direction=asc"
```

### 11.2 الثيمات

| الثيم | التقنية | ملاحظات |
|---|---|---|
| `asil` | Tailwind CSS | الافتراضي، RTL-first، يدعم LTR |
| `adminlte4` | Bootstrap 5 (AdminLTE 4) | مدمج بترخيص MIT، لا يحمّل Tailwind |

الأوامر:

```bash
php artisan craft:install --stack=blade --theme=adminlte4
# لتبديل ثيم موجود:
php artisan craft:install --stack=blade --theme=asil --force
php artisan craft:generate
```

- الثيم يملك **Blade views وCSS فقط**؛ لا منطق أعمال ولا صلاحيات.
- الثيمات تلتزم بعقد **Theme Contract v2**: أصناف `craft-*` ثابتة (`craft-card`, `craft-btn`, `craft-table`, `craft-page-header`, …) وتُستخدمhooks لتخصيص المظهر دون كسر المولد.
- يمكن تسجيل ثيم خاص عبر `ThemesServiceProvider::registerTheme('name', $root)` ونشره تحت tag `craft-theme-name`؛ التفاصيل في [`docs/adr/005-theme-contract-v2.md`](../adr/005-theme-contract-v2.md).
- تخصيص الواجهة اليدوي داخل `@craft:custom` في views ينجو من إعادة التوليد.

---

## 12. الصلاحيات

- صيغة كل صلاحية: `Str::snake(module).'.'.ability` — مثال: `project.view`, `project.update`.
- القدرات: `view`, `create`, `update`, `delete`, `restore`, `forceDelete` (الأخيران مرتبطان بـ `softDeletes`).
- `CraftPermissionsSeeder`:

```bash
php artisan db:seed --class=CraftPermissionsSeeder
php artisan tinker --execute="App\Models\User::first()->assignRole('admin')"
```

- الـ seeder ينشئ كل الصلاحيات ودور `admin` ويمنحه إياها.
- كل مسارات CRUD محمية بـ `permission:{module}.{ability}`، ومسارات API بنفس الصلاحيات + `auth:sanctum`.
- صلاحيات صفحات المشروع:

| الصفحة | الصلاحية |
|---|---|
| `/craft/reports` | `report.view` |
| `/craft/settings` | `settings.manage` |
| `/craft/activity` | `activity.view` |
| `/craft/calendar` | `calendar.view` |
| `/craft/impersonation` | `impersonation.manage` (للبدء) |
| `/craft/audit` (PRO) | `activity.view` |

- PRO يعيد استخدام صلاحيات الموديول (`project.update` …) بدل نظام صلاحيات ثانٍ.

---

## 13. الأوامر

| الأمر | الوظيفة |
|---|---|
| `craft:install` | تهيئة التطبيق: Blueprint، ثيم، Provider، patch المستخدم |
| `craft:make {Module}` | إنشاء Blueprint موديول ثم توليده فورًا |
| `craft:validate` | التحقق من كل الملفات مع أخطاء ودّية (ملف + سطر) |
| `craft:diff [module]` | معاينة ما سيتغير بدون كتابة |
| `craft:generate [module]` | التوليد أو إعادة التوليد الآمنة |
| `craft:status [--json]` | صحة المشروع: موديولات، تعديلات متضاربة، ملفات يتيمة، تغييرات غير مولَّدة |
| `craft:rollback {module}` | حذف ملفات موديول واحد المولَّدة مع الاحتفاظ بنسخ `.bak` |
| `craft:delete-module {module} [--force] [--keep-table]` | حذف كامل للموديول: الـ blueprint، الملفات المولَّدة ونسخها، مسارات Routes، رابط الشريط الجانبي، الصلاحيات، جداول قاعدة البيانات وسجلات الميجريشن ومراجع `craft.yaml` |
| `craft:schema [module] [--all] [--drop-only] [--fresh] [--force] [--dry-run]` | إعادة بناء جداول Craft أو حذفها من الـ blueprints (آمن مع قيود Foreign Keys، ويحفظ صفوف الأعمدة المشتركة افتراضيًا) |
| `craft:schema-diff [module] [--all] [--json] [--apply] [--allow-destructive]` | مقارنة مخطط قاعدة البيانات بالـ blueprints؛ إضافة آمنة افتراضيًا والحذف صريح |
| `craft:schema-json [--output=]` | توليد JSON Schema للـ blueprints |
| `craft:quality [--pint] [--analyse] [--tests] [--timeout=] [--json]` | تشغيل أدوات الجودة المحلية للمشروع |
| `craft:ui [--serve] [--host] [--port]` | فتح UI Builder المحلي |
| `craft:license [--key=] [--json] [--remove]` | عرض/تفعيل/حذف مفتاح PRO (PRO فقط) |

أمثلة:

```bash
# موديول بحقول سريعة (الصيغة: name:type أو name:type?options=a|b)
php artisan craft:make Invoice --fields="number:string, total:currency, due_date:date"

# معاينة فقط
php artisan craft:diff
php artisan craft:generate --dry-run

# تجاوز التضاربات مع نسخة احتياطية .bak
php artisan craft:generate --force

# موديول واحد فقط
php artisan craft:generate Project

# فحص آلي
php artisan craft:status --json

# حذف موديول وكل مراجعه المولَّدة
php artisan craft:delete-module Project --force

# تطبيق تعديلات الـ blueprint على قاعدة البيانات (مع حفظ صفوف الأعمدة المشتركة)
php artisan craft:schema --force

# إعادة إنشاء جدول واحد مع الجداول المعتمدة عليه
php artisan craft:schema Project --force

# إعادة بناء من الصفر، أو حذف الجداول وسجلات الميجريشن فقط
php artisan craft:schema --fresh --force
php artisan craft:schema Tag --drop-only --force
```

يحتفظ `craft:delete-module` بملفات الإطار الثابتة (provider، أصول الثيم المثبَّتة،
هيكل المصادقة)، ويعيد توليد الملفات العامة للمشروع والموديولات التي كانت تشير
إلى الموديول المحذوف فقط، لذلك تبقى الموديولات غير المعنية وتعديلاتها اليدوية
دون مساس. كذلك يحذف صفوف `migrations` القديمة، ويمسح كاش المسارات والتهيئة
والـ views والصلاحيات، ويعطّل قيود Foreign Keys أثناء الحذف، ويُنظّف العلاقات في
الـ blueprints المتبقية، ثم يعيد بناء الجداول المعتمدة مع حفظ صفوفها المشتركة.
احذف `--force` للحصول على تأكيد تفاعلي، أو مرّر `--keep-table` للاحتفاظ بجداول
الموديول نفسه مع تنظيف الجداول المعتمدة.

> `craft:generate` يعيد استخدام تواريخ الميجريشن المسجلة في `.craft/manifest.json`، فلا تظهر ميجريشنات مكررة عند التوليد في يوم آخر. أمّا `craft:schema` فيحذف سجلات الميجريشن الخاصة بالجداول التي يعيد بناءها ثم يُعيد تشغيل ميجريشناتها فقط.

---

## 14. UI Builder

محرر محلي يكتب نفس ملفات YAML:

```bash
composer require "craftpanel/ui-builder:^0.1"
php artisan craft:ui --serve
# → http://127.0.0.1:8000/craft-builder
```

- يعرض الموديولات، ينشئ Blueprint جديدًا، ويحرر الحقول والعلاقات (بما فيها `quickCreate` وأعمدة pivot) والصلاحيات وأيقونات/مجموعات التنقل والاسم المفرد وإعدادات المشروع.
- معاينة حية لملف YAML النهائي، و`Save & generate` يشغّل التوليد، و`Sync database` يطبّق نفس إعادة البناء التي يقوم بها `craft:schema --force`. وحذف موديول ينفّذ نفس التنظيف الكامل الذي يقوم به `craft:delete-module`.
- **محلي فقط** افتراضيًا (`local`)، ويُفعَّل/يُعطَّل عبر `CRAFT_BUILDER_ENABLED`.
- لا يخزّن حالة في مكان آخر: `craft/modules/*.yaml` هو المصدر الوحيد.
- يحافظ على مفاتيح المشروع غير المعروفة (بما فيها `pro`) عند الحفظ، ويعرض محرك الجداول الاختياري (`builtin` / `datatables`) في إعدادات المشروع.
- واجهة المحرر نفسها تستخدم نسخة **محلية من Font Awesome Free** تُقدَّم من الحزمة (بدون CDN وبدون خطوة npm). اللوحة المولّدة لا تتأثر وتستمر في استخدام أيقونات SVG المدمجة بدون تبعيات. الترخيص والإسناد في `packages/ui-builder/resources/fontawesome/LICENSE.txt`.
- قبل فتحه على الشبكة أضف middleware مصادقة في `config/craft-builder.php`.

---

## 15. إعادة التوليد الآمنة

كل ملف يكتبه CraftPanel له تصنيف:

| التصنيف | المعنى |
|---|---|
| `GENERATED` | ملك المولد؛ أي تعديل يدوي يُكتشف كتضارب |
| `HYBRID` | يُعاد توليده، لكن ما بين علامات `@craft:custom start/end` ينجو |
| `USER` | يُنشأ مرة واحدة ولا يُمَس (مثل `tests/Craft/CraftTestSupport.php`) |

علامات المناطق المحمية:

```blade
{{-- @craft:custom start --}}
{{-- أضف تعديلاتك هنا — تنجو من إعادة التوليد --}}
{{-- @craft:custom end --}}
```

```php
// @craft:custom start
// أضف كودك هنا
// @craft:custom end
```

سلوك التضارب:

```bash
php artisan craft:status          # اعرض التضاربات والتغييرات غير المولَّدة
php artisan craft:diff            # شوف الفرق قبل أي كتابة
php artisan craft:generate --force  # انسخ الملف المتضارب إلى .bak ثم اكتب
php artisan craft:schema --force    # طبّق الميجريشنات المولَّدة على قاعدة البيانات
php artisan craft:rollback Client   # احذف ملفات موديول (بعد تأكيد الحذف)
```

- تتبّع كل الملفات في `.craft/manifest.json` (الموديول، التصنيف، المسار).
- إزالة موديول من الـ Blueprint **لا تحذف ملفاته تلقائيًا**: `craft:status` يعرضها كملفات يتيمة، و`craft:rollback Module` يحذفها مع نسخة `.bak`. نفس القاعدة تنطبق على ميزات PRO: إيقاف الميزة يوقف كتابة ملفاتها، لكن الملفات القديمة تبقى حتى تحذفها يدويًا (راجع المسارات في الـ manifest).
- تغيير الحقول أو إضافة علاقات أو تغيير اسم جدول لم يعد يحتاج SQL يدويًا: `craft:schema --force` يعيد توليد ميجريشنات الإنشاء، ويحذف جداول Craft المعنية مع تعطيل قيود Foreign Keys، ثم يُعيد تشغيل ميجريشناتها فقط ويستعيد الصفوف التي تناسب الأعمدة الجديدة. استخدم `--fresh` عندما تريد تجاهل البيانات عمدًا، أو `--drop-only` لحذف الجداول وسجلات الميجريشن دون إعادة إنشائها.

---

## 16. حزمة PRO

`craftpanel/pro` حزمة تجارية منفصلة الترخيص، تعمل **وقت التوليد فقط**. الكود الناتج لا يعتمد عليها، ويمكن إزالتها بعد التوليد.

### 16.1 التثبيت

```bash
# من الريبو الحالي (للمرخصين) — أضف مستودع المسار أولًا كما في 4.1
composer require "craftpanel/pro:^0.1"

# لتفعيل tenancy: أعد تشغيل install لتسجيل middleware
php artisan craft:install
php artisan craft:validate
php artisan craft:generate
php artisan migrate
```

`ProServiceProvider` يُكتشف تلقائيًا عبر Laravel package discovery ويسجّل الامتداد في `craft:generate`.

### 16.2 الإعداد

كل شيء تحت `project.pro`:

```yaml
project:
  activity_log: true            # مطلوب لـ audit_ui
  pro:
    notifications: true
    audit_ui: true
    import_export: [Client, Project]
    approvals: [Project]
    tree: [Category]
    tenancy:
      model: Tenant
      foreign_key: tenant_id
      slug_column: slug
      name_column: name
    advanced_reports:
      - name: projects_by_status
        module: Project
        type: bar
        group_by: status
        aggregate: count
        label: {en: Projects by status, ar: المشاريع حسب الحالة}
```

أشكال مختصرة مقبولة:

- `notifications: true` أو `{enabled: false}`.
- `import_export: Client` أو `{modules: [Client]}` أو `{module: Client}`.
- `tenancy: true` للقيم الافتراضية.
- `advanced_reports: {...}` لتقرير واحد، أو قائمة، أو `{reports: [...]}`.

### 16.3 الميزات

| الميزة | ما تضيفه | المسار |
|---|---|---|
| **Multi-Tenancy** | موديل/جدول Tenant، عمود `tenant_id` لكل جدول، `TenantContext`، `TenantScope`، middleware، شاشة تبديل | `/craft/tenants` |
| **Import / Export** | قالب CSV، تصدير، رفع → معاينة 5 صفوف → ربط أعمدة → استيراد مع تحقق لكل صف | `/craft/import-export` |
| **Approvals** | جدول `craft_approvals`، `CraftApproval`، إرسال/موافقة/رفض وقائمة مراجعة | `/craft/approvals` |
| **Notifications** | جدول `craft_notifications`، `CraftNotification::notify()`، صندوق وارد لكل مستخدم | `/craft/notifications` |
| **Audit UI** | متصفح سجل النشاط مع فلاتر وفرق old/new | `/craft/audit` |
| **Tree Manager** | إضافة `parent_id`/`sort_order` الناقصين فقط + شاشة شجرة بإعادة الترتيب والنقل | `/craft/tree/{module}` |
| **Advanced Reports** | تقارير SVG (bar/line/donut/table) مع نطاق تاريخ وتجميعات | `/craft/advanced-reports` |

ملاحظات مهمة:

- `audit_ui` يتطلب `project.activity_log: true`، ويقرأ نفس جدول النشاط.
- `tree` يضيف فقط الأعمدة الناقصة؛ إن كان الموديول يعرّفها فلا ميجريشن.
- `import_export` يستثني كلمات المرور، ويدعم الحقول المترجمة (JSON أو قيمة واحدة).
- `approvals` يعيد استخدام صلاحية `{module}.update`؛ لا صلاحية منفصلة.
- `tenancy`: `null` في `TenantContext` يعني «كل المستأجرين» (للـ seed/console)، و`terminate()` ينظف السياق بعد كل طلب.
- **`api` يتجاهل `project.pro` بالكامل**، فتولّد API نقيًا من نفس الـ Blueprint.
- التقارير المتقدمة تستخدم `column` (وليس `field` مثل Reports Lite) للحقل الرقمي.
- التوثيق الكامل: [`docs/pro/`](../pro/README.md).

### 16.4 الفرق بين التقارير المجانية وPRO

| | Reports Lite | Advanced Reports (PRO) |
|---|---|---|
| المكان | `/craft/reports` | `/craft/advanced-reports` |
| التجميعات | count/sum/avg/min/max | count/sum/avg |
| نطاق تاريخ | لا | نعم (`date_column`) |
| الأنواع | bar/line/donut/table | bar/line/donut/table |
| الصلاحية | `report.view` | `{module}.view` لكل تقرير |

### 16.5 الترخيص والتفعيل

المفتاح **موقّع ومكتفٍ ذاتيًا**، ويُتحقق منه محليًا بدون أي اتصال بالشبكة:

```bash
# مرة واحدة على جهاز التطوير أو السيرفر
php artisan craft:license --key="CPRO1...."
php artisan craft:license --json    # مناسب للـ CI

# أو عبر البيئة
CRAFTPANEL_PRO_LICENSE_KEY="CPRO1...."
```

- الصيغة: `CPRO1.<payload>.<signature>`؛ الحمولة JSON موقّعة بـ Ed25519 (الخطة، المقاعد، تاريخ الانتهاء، licensee).
- يُخزَّن المفتاح في `storage/craftpanel/license.key` بصلاحية `0600`، ومتغير البيئة له الأولوية دائمًا.
- **بدون phone-home**: لا فحص لكل طلب ولا تتبّع؛ التفعيل يعمل على أجهزة معزولة.
- عند انتهاء التاريخ يبدأ **سماح offline 14 يومًا** يعمل خلاله التوليد مع تحذير.
- في نسخة ألفا التحقق **soft**: مفتاح مفقود/منتهٍ/غير صالح يُظهر تحذيرًا فقط. للمنع الصارم: `CRAFTPANEL_PRO_LICENSE_ENFORCE=true`.
- `--remove` يحذف المفتاح المخزَّن. و`api` غير متأثر دائمًا لأنه يتجاهل `project.pro`.
- الأدوات الداخلية لإصدار المفاتيح في `packages/pro/tools/`، والمفتاح الخاص للتوقيع لا يدخل الريبو أبدًا.
- المرجع الكامل: [`docs/pro/licensing.md`](../pro/licensing.md).

---

## 17. النشر للإنتاج

1. **ولّد واختبر محليًا**:

```bash
php artisan craft:validate
php artisan craft:generate
php artisan test
```

2. **جهّز الأصول والترحيلات**:

```bash
npm ci && npm run build
php artisan migrate --force
php artisan db:seed --class=CraftPermissionsSeeder --force
php artisan storage:link
```

3. **الكاش**:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

4. **أمان اللوحة**:
   - عطّل UI Builder في الإنتاج (`CRAFT_BUILDER_ENABLED=false` أو اتركه غير محلي).
   - راجع صلاحيات الأدوار؛ لا تمنح `admin` لكل المستخدمين.
   - استخدم HTTPS وحدّث `APP_URL`.
   - راجع `CraftPanelServiceProvider` وتأكد أن مسارات اللوحة محمية.

5. **إزالة الحزم (اختياري)**:
   بما أن التطبيق المولَّد لا يعتمد على CraftPanel وقت التشغيل، يمكنك إزالة `craftpanel/*` من `composer.json` والنشر بدونها. لكن إن كنت ستولّد مستقبلًا فاحتفظ بها في بيئة التطوير.

6. **API**:
   - أصدر التوكنات من كودك (`createToken`).
   - راجع `config/sanctum.php` وحدود المعدل (rate limiting).

---

## 18. استكشاف الأخطاء

| المشكلة | السبب المحتمل | الحل |
|---|---|---|
| 403 على صفحة | دور المستخدم لا يملك الصلاحية | `db:seed --class=CraftPermissionsSeeder` ثم `assignRole('admin')` |
| 404 على `/craft/...` | Provider غير مسجل أو route cache قديم | `php artisan craft:install` ثم `route:clear` / `optimize:clear` |
| صفحة بدون تنسيق | لم يُبنَ Vite أو الثيم لم يُنشر | `npm install && npm run build` أو `craft:install --force` |
| `Class "App\Http\Middleware\ResolveTenant" not found` | فعّلت tenancy قبل إعادة install | `php artisan craft:install` ثم `composer dump-autoload` |
| `craft:validate` يرفض مفتاحًا | مفتاح غير مدعوم أو خطأ إملائي | اقرأ اسم الملف والسطر في الخطأ؛ راجع جداول هذا الدليل |
| ميجريشن مكرر | تشغيل مولّد آخر/تعديل يدوي للأسماء | لا تعدّل أسماء الميجريشنات المولَّدة؛ راجع `.craft/manifest.json` |
| رفع الصور يعطي 404 | `storage:link` غير منفَّذ | `php artisan storage:link` |
| فشل تحقق `unique` عند التعديل | الحقل غير معلَّم `unique` | أضف `unique: true` ثم أعد التوليد |
| API يعيد 401 | لا يوجد توكن أو ترويسة خاطئة | `Authorization: Bearer …` + `auth:sanctum` |
| Livewire غير موجود | ثبّت `stack-blade` بدل `stack-livewire` | ثبّت `craftpanel/stack-livewire` أو بدّل الستاك |
| UI Builder معطّل | البيئة ليست `local` | `CRAFT_BUILDER_ENABLED=true` (تطوير فقط) |
| تعارض عند التوليد | عدّلت ملف `GENERATED` | انقل تعديلك إلى `@craft:custom` أو استخدم `--force` مع مراجعة `.bak` |

---

## 19. سيناريوهات سؤال وجواب

الصيغة في هذا القسم: **المشكلة/السؤال → الحل → هل تُحل من الواجهة أم التيرمنال**. المقصود بالـ«واجهة» هو UI Builder على `/craft-builder`، وجميع أوامر التيرمنال تُنفَّذ من جذر تطبيق Laravel.

**قاعدة ذهبية سريعة:** الواجهة تحرّر ملفات `craft.yaml` و`craft/modules/*.yaml`، وتستطيع استدعاء `craft:validate` و`craft:generate` و`craft:schema --force` و`craft:delete-module`. أمّا `composer` و`npm`، ونشر أصول الثيم، وتبديل الستاك، ومسح الكاش، وتفعيل الترخيص، وإصدار التوكنات، واستعادة الملفات المتعارضة فهي مهام تيرمنال.

- **تُحل بالكامل من الواجهة:** تعديل الحقول والعلاقات (بما فيها أعمدة pivot و`quickCreate`)، التحقق من الـ Blueprint، التوليد الخالي من التعارضات، مزامنة قاعدة البيانات، حذف موديول، وتبديل محرك الجداول إلى DataTables.
- **الاثنان معًا:** تغيير الثيم أو الستاك أو إعدادات المشروع (الواجهة تكتب القيمة، والتيرمنال ينفّذ التثبيت/البناء).
- **التيرمنال فقط:** تثبيت الحزم، بناء Vite، `craft:install --force`، `--force` عند التعارض، `--fresh`/`--drop-only`، الكاش، الصلاحيات في قاعدة البيانات، الترخيص، `storage:link`، وتنظيف ملفات الستاك القديم.

### قبل أي سيناريو: تحقّق من حالتك الحالية

أضفنا شاشة **Status** داخل UI Builder على `/craft-builder/status`، وهي نفس بيانات الأمر:

```bash
php artisan craft:status
php artisan craft:status --json
```

تعرض الشاشة ثلاث طبقات جنبًا إلى جنب:

1. **ما المضبوط في `craft.yaml`:** الاسم، الستاك، الثيم، اللغات، محرك الجداول، وحالة PRO/tenancy.
2. **ما المولَّد فعليًا:** الستاك المسجّل في `.craft/manifest.json`، وقت آخر توليد، الملفات المتعقَّبة، التعارضات، الملفات الناقصة، التغييرات غير المولَّدة، والملفات اليتيمة.
3. **ما المنشور فعليًا على القرص:** الثيم المُكتشَف من ملفات الثيم نفسها (وليس من قيمة الـ YAML فقط)، مداخل Vite، أصول AdminLTE/DataTables، الـ provider، مسارات اللوحة، و`public/storage`.

كل فحص في الجدول يوضّح **المتوقع / الفعلي**، وخطورة المشكلة، والخطوة التالية، ومكان الإصلاح: `UI` أو `TERMINAL` أو `BOTH`. مثال: إن كان `craft.yaml` يقول `adminlte4` لكن الملفات المطابقة لـ `asil` منشورة، يظهر فحص `theme-active` بالقيمة الفعلية `asil` والحل `craft:install --theme=adminlte4 --force` من التيرمنال. وإن كان محرك DataTables مفعّلًا لكن الأصول غير موجودة، يظهر الحل `Save & generate` من الواجهة أو `craft:generate` من التيرمنال.

في صيغة JSON تجد كل ذلك تحت `diagnostics`:

```bash
php artisan craft:status --json | grep -A 20 '"diagnostics"'
```

```json
{
  "settings": { "stack": "blade", "theme": "asil", "tables_engine": "builtin" },
  "published": { "theme": { "expected": "asil", "detected": "asil", "matches": true } },
  "checks": [{ "id": "theme-active", "ok": true, "where": "terminal" }],
  "capabilities": [{ "where": "ui" }, { "where": "both" }, { "where": "terminal" }]
}
```

> ملاحظة: رسالة «Everything is up to date.» تعني أن **الملفات المولَّدة** محدثة. قد تظل هناك تحذيرات في جدول الفحوصات تحتاج install/publish من التيرمنال؛ اقرأ الجدول قبل النشر.

### س1: أريد تبديل الثيم من `asil` إلى `adminlte4` (أو العكس)

**المشكلة/السؤال:** غيّرت `project.theme` لكن شكل اللوحة لم يتغير، أو ما زلت ترى تنسيق Tailwind بعد اختيار AdminLTE.

**السبب:** الواجهة تكتب `craft.yaml` فقط. أصول الثيم تُنسخ إلى `resources/views/craft/` و`public/vendor/craft/` عبر `craft:install --force`، ثم يحتاج Vite إلى بناء جديد.

**الحل:**

```bash
php artisan craft:install --stack=blade --theme=adminlte4 --force
npm ci && npm run build
php artisan optimize:clear
```

استبدل `blade` بـ `livewire` إن كان مشروعك كذلك. لا تحتاج `craft:generate` لمجرد تبديل المظهر؛ الثيم يعمل عبر أصناف `craft-*` الثابتة. خذ نسخة من أي تعديل يدوي داخل ملفات الثيم قبل `--force` لأن إعادة النشر ستستبدلها.

**الواجهة أم التيرمنال:** الاثنان جزئيًا — الواجهة تضبط اسم الثيم في Project settings، والتيرمنال ينشر الأصول ويبني Vite.

### س2: أريد التبديل بين الستاكات `livewire` / `blade` / `api`

**المشكلة/السؤال:** أريد تشغيل نفس الـ Blueprint على ستاك آخر، أو أنصفح `/craft/projects` فأجد 404 بعد التبديل إلى API.

**السبب:** الستاك يحدد **شكل الكود**، وليس ملفات الثيم. ثبّت حزمة الستاك الجديد ثم أعد `craft:install` و`craft:generate`. ستاك `api` يضع مساراته تحت `/api/craft` ولا ينشر ثيمًا أو أصول Vite.

**الحل:**

```bash
composer require "craftpanel/stack-blade:^0.1" "craftpanel/themes:^0.1"
# غيّر project.stack إلى blade من الواجهة أو في craft.yaml
php artisan craft:install --stack=blade
php artisan craft:generate
php artisan craft:status
php artisan craft:diff
```

للتبديل إلى API استخدم `composer require "craftpanel/stack-api:^0.1"` ثم `php artisan craft:install --stack=api`. ملفات الستاك القديم لا تُحذف تلقائيًا؛ راجع `.craft/manifest.json` واحذف غير المستخدم يدويًا. ستاك `api` يتجاهل `project.tables` و`project.pro`، فلا تشترط ترخيص PRO لتوليده.

**الواجهة أم التيرمنال:** الاثنان جزئيًا — الواجهة تستطيع تغيير حقل `stack` والتوليد، لكن `composer require` و`craft:install` وتنظيف الملفات القديمة من التيرمنال.

### س3: أريد تثبيت كل الحزم معًا ثم التبديل بينها

**المشكلة/السؤال:** هل يسبب تثبيت `core` وكل الستاكات والثيمات وUI Builder وPRO تعارضًا؟ وكيف أختار واحدًا؟

**السبب:** لا تعارض في التثبيت؛ كل الحزم تُكتشف تلقائيًا عبر Composer، لكن مشروعًا واحدًا يستخدم **ستاكًا واحدًا نشطًا** هو `project.stack`. وجود حزم إضافية لا يعني توليدها كلها.

**الحل:**

```bash
# بعد إضافة مستودع المسار كما في 4.1
composer require \
  "craftpanel/stack-livewire:^0.1" \
  "craftpanel/stack-blade:^0.1" \
  "craftpanel/stack-api:^0.1" \
  "craftpanel/themes:^0.1" \
  "craftpanel/ui-builder:^0.1" \
  "craftpanel/pro:^0.1"
php artisan craft:status
```

احذف `craftpanel/pro` من الأمر إن لم تكن مرخصًا؛ وتتطلب حزمة PRO إضافة `ext-sodium`. ثم شغّل `craft:install --stack=...` مرة واحدة للستاك المختار، ولا تشغّل install لكل ستاك على حدة. واجهة UI Builder تحتاج Livewire (تجلبه الحزمة)، والثيمات مطلوبة للستاكين البصريين فقط.

**الواجهة أم التيرمنال:** التيرمنال فقط لسلسلة `composer`؛ الواجهة تُستخدم بعد ذلك لتحرير المشروع وتوليده.

### س4: أمر `craft:*` غير موجود أو الـ Provider غير مكتشف

**المشكلة/السؤال:** `php artisan craft:status` يعيد «command not found»، أو لا تُحمّل مسارات اللوحة رغم تثبيت الحزم.

**السبب:** الحزمة غير مطلوبة في `composer.json`، أو discovery معطّل، أو `App\Providers\CraftPanelServiceProvider` غير مسجّل، أو الكاش قديم.

**الحل:**

```bash
composer show craftpanel/core
composer dump-autoload
php artisan package:discover
php artisan craft:install
php artisan optimize:clear
```

تحقق من وجود `App\Providers\CraftPanelServiceProvider::class` في `bootstrap/providers.php`، ومن أن `composer.json` لا يعطّل `laravel.discover`. الواجهة لا تستطيع تثبيت الحزم ولا إصلاح autoload.

**الواجهة أم التيرمنال:** التيرمنال فقط.

### س5: 404 على `/craft/...` أو `/api/craft/...`

**المشكلة/السؤال:** الصفحة غير موجودة بعد التوليد أو بعد تغيير الستاك.

**السبب:** ملفات `routes/craft/*.php` تُحمّل عبر `CraftPanelServiceProvider`، وقد يكون الـ provider غير مسجّل أو route cache قديمًا. كما أن بادئة المسار تختلف حسب الستاك.

**الحل:**

```bash
php artisan craft:install
php artisan route:clear
php artisan route:list --path=craft
```

الستاكان البصريان يستخدمان `/craft/...`، وستاك API يستخدم `/api/craft/...`. إن كانت الأوامر نفسها مفقودة فطبّق س4 أولًا.

**الواجهة أم التيرمنال:** التيرمنال فقط.

### س6: 403 أو «ليس لديك صلاحية»

**المشكلة/السؤال:** المستخدم مسجّل الدخول لكنه ممنوع من صفحة اللوحة، أو ظهر الخطأ بعد إضافة موديول جديد.

**السبب:** أدوار وصلاحيات Spatie غير مزروعة في قاعدة البيانات، أو دور المستخدم لا يملك صلاحية الفعل، أو كاش الصلاحيات قديم.

**الحل:**

```bash
php artisan db:seed --class=CraftPermissionsSeeder --force
php artisan tinker --execute="App\Models\User::first()->assignRole('admin')"
php artisan permission:cache-reset
```

بعد إضافة موديول أعد التوليد وزرع الصلاحيات مرة أخرى. الواجهة تستطيع تعديل قائمة `permissions` في الموديول، لكنها لا تزرع الصفوف في قاعدة البيانات ولا تُسند الأدوار.

**الواجهة أم التيرمنال:** الاثنان جزئيًا — الواجهة تضبط الصلاحيات في الـ Blueprint، والتيرمنال ينفّذ `db:seed` و`assignRole`.

### س7: صفحة بدون تنسيق أو أصول الثيم/DataTables تعطي 404

**المشكلة/السؤال:** اللوحة تظهر كنص عادي، أو ملفات CSS/JS و`public/vendor/craft/...` غير موجودة.

**السبب:** لم يُبنَ Vite، أو أصول الثيم لم تُنشر، أو محرك الجداول فُعّل دون إعادة التوليد.

**الحل:**

```bash
npm ci && npm run build
php artisan craft:install --stack=blade --theme=asil --force
php artisan craft:generate
php artisan view:clear
```

تحقق من `public/build/manifest.json`، ومن `public/vendor/craft/adminlte4/` عند استخدام AdminLTE، ومن `public/vendor/craft/datatables/` عند تفعيل DataTables. الواجهة تستطيع تبديل محرك الجداول لكنها لا تبني Vite ولا تنشر أصول الثيم.

**الواجهة أم التيرمنال:** التيرمنال فقط.

### س8: تغيّرت الإعدادات لكن التطبيق ما زال يستخدم القيم القديمة

**المشكلة/السؤال:** غيّرت الثيم أو `CRAFT_BUILDER_ENABLED` أو متغيرات `.env` ولم يظهر الأثر.

**السبب:** `config:cache` و`route:cache` و`view:cache` تحتفظ بالقيم القديمة.

**الحل:**

```bash
php artisan optimize:clear
# أو بشكل محدد:
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

أعد `php artisan config:cache` فقط بعد استقرار القيم الجديدة. الواجهة لا تمسح كاش Laravel.

**الواجهة أم التيرمنال:** التيرمنال فقط.

### س9: تعارض عند `craft:generate --force` وملفات `.bak`

**المشكلة/السؤال:** يرفض المولد الكتابة ويخبرك بوجود تعديلات يدوية في ملف `GENERATED`.

**السبب:** عدّلت ملفًا يملكه المولد. الملفات `HYBRID` تحفظ تعديلاتك داخل `@craft:custom start/end`، أمّا `GENERATED` فتُعتبر تضاربًا.

**الحل:**

```bash
php artisan craft:status
php artisan craft:diff
# انقل تعديلك إلى @craft:custom إن أمكن
php artisan craft:generate --force
```

قارن كل ملف `.bak` بالجديد قبل حذف النسخة الاحتياطية. واجهة UI Builder تعرض رسالة التعارض لكن زر التوليد لا يمرّر `--force`، لذا الاستعادة النهائية من التيرمنال.

**الواجهة أم التيرمنال:** الاكتشاف من الواجهة، والحل النهائي من التيرمنال.

### س10: عدّلت حقلًا أو علاقة فلم يظهر التغيير في قاعدة البيانات

**المشكلة/السؤال:** أضفت حقلًا، أو علاقة `belongsToMany` بأعمدة pivot، أو فعّلت `quickCreate`، لكن الصفحة أو الجدول لم يتغير.

**السبب:** حفظ الـ Blueprint وحده لا يكفي؛ يجب التوليد ثم إعادة بناء مخطط قاعدة البيانات. كذلك فشل تحقق `unique` عند التعديل يعني أن الحقل غير معلَّم `unique: true`.

**الحل:**

```bash
php artisan craft:validate
php artisan craft:generate
php artisan craft:schema --force
```

أو من الواجهة: افتح الموديول، عدّل الحقل/العلاقة، ثم **Save & generate** ثم **Sync database**. الواجهة تدعم أعمدة pivot و`quickCreate` وتحفظ تحويلات الصور `conversions` الموجودة.

**الواجهة أم التيرمنال:** الاثنان — الواجهة تكفي في الحالات العادية، والتيرمنال مفيد للتحقق اليدوي وللتعافي من التعارضات (س9).

### س11: ما الفرق بين حذف الـ Blueprint و`craft:rollback` و`craft:delete-module`؟

**المشكلة/السؤال:** حذفت ملف YAML للموديول فبقيت الملفات والجدول، أو أردت حذف الموديول دون فقدان بياناته.

**السبب:** كل إجراء يحذف شيئًا مختلفًا:

| الإجراء | النتيجة |
|---|---|
| حذف `craft/modules/module.yaml` فقط | الملفات المولّدة تصبح يتيمة ويُبلغ عنها `craft:status` |
| `craft:rollback Module` | يحذف الملفات المولّدة مع `.bak`، ويبقى الـ Blueprint والجدول والصلاحيات |
| `craft:delete-module Module --force` | تنظيف كامل: Blueprint، ملفات، روابط شريط، صلاحيات، جدول وسجلات ميجريشن، ومراجع `craft.yaml` |
| `craft:delete-module Module --force --keep-table` | نفس التنظيف مع الإبقاء على الجدول وبياناته |

```bash
php artisan craft:status
php artisan craft:rollback Module
php artisan craft:delete-module Module --force
```

زر الحذف في الواجهة ينفّذ `craft:delete-module --force`، أي أن حذف الموديول من الواجهة **يشمل حذف الجدول وبياناته**. خيار `--keep-table` متاح من التيرمنال فقط.

**الواجهة أم التيرمنال:** الاثنان — الواجهة تنفّذ الحذف الكامل، والتيرمنال للخيارات الدقيقة ولتنظيف الملفات اليتيمة.

### س12: كيف أعيد بناء الجدول بعد تغيير المخطط بدون SQL يدوي؟

**المشكلة/السؤال:** أضفت/حذفت أعمدة أو غيّرت اسم جدول أو علاقة، وتريد تحديث قاعدة البيانات مع الحفاظ على البيانات.

**السبب:** `craft:schema` يعيد توليد ميجريشنات الإنشاء، ويحذف جداول Craft المعنية مع تعطيل قيود Foreign Keys، ثم يُعيد تشغيلها ويستعيد الصفوف التي تناسب الأعمدة الجديدة.

**الحل:**

```bash
php artisan craft:schema --dry-run
php artisan craft:schema --force
php artisan craft:schema Module --force
php artisan craft:schema --fresh --force          # يتجاهل البيانات عمدًا
php artisan craft:schema --drop-only --force      # يحذف الجداول وسجلات الميجريشن دون إعادة إنشاء
```

الافتراضي يحفظ الصفوف المشتركة. `--fresh` يُفقد البيانات، و`--drop-only` يُزيل الجداول وسجلاتها من `migrations`. زر **Sync database** في الواجهة ينفّذ الوضع الافتراضي فقط.

**الواجهة أم التيرمنال:** الاثنان — الواجهة للمزامنة المعتادة، والتيرمنال لـ `--dry-run` و`--fresh` و`--drop-only` و`--all`.

### س13: UI Builder معطّل أو صفحته غير متاحة

**المشكلة/السؤال:** `/craft-builder` يعطي 404 أو رسالة «Builder disabled».

**السبب:** الواجهة مفعّلة افتراضيًا في بيئة `local` فقط، أو أن الكاش يحمل القيمة القديمة.

**الحل:**

```bash
# في .env أثناء التطوير فقط:
CRAFT_BUILDER_ENABLED=true
php artisan config:clear
php artisan craft:ui --serve
# افتح http://127.0.0.1:8000/craft-builder
```

لا تُبقِه مفعّلًا في الإنتاج؛ أضف middleware للمصادقة في `config/craft-builder.php` قبل عرضه على الشبكة.

**الواجهة أم التيرمنال:** التيرمنال/`.env` فقط — الواجهة لا تستطيع تفعيل نفسها.

### س14: تحذيرات ترخيص PRO أو فشل تفعيل المفتاح

**المشكلة/السؤال:** `craft:generate` يحذّر من غياب الترخيص أو انتهائه، أو يرفض مفتاح PRO.

**السبب:** المفتاح غير مضبوط، أو غير صالح، أو أن إضافة `sodium` غير مثبّتة. التحقق محلي بالكامل عبر Ed25519 ولا يوجد اتصال بالإنترنت؛ بعد الانتهاء هناك مهلة سماح 14 يومًا، والتحقق في ألفا تحذيري (Soft).

**الحل:**

```bash
php artisan craft:license --status
php artisan craft:license --key="CPRO1...."
php artisan craft:license --status
# أو: CRAFTPANEL_PRO_LICENSE_KEY=CPRO1....
```

ستاك `api` يتجاهل `project.pro` بالكامل، والملفات المولّدة لا تحتاج حزمة PRO وقت التشغيل. الواجهة تحفظ مفاتيح `pro` في الـ Blueprint ولا تُسقطها عند الحفظ، لكنها لا تُفعّل الترخيص.

**الواجهة أم التيرمنال:** التيرمنال فقط للتفعيل والفحص.

### س15: خطأ `Class "App\Http\Middleware\ResolveTenant" not found`

**المشكلة/السؤال:** فعّلت `project.pro.tenancy` ثم ظهر الخطأ عند فتح اللوحة.

**السبب:** ملف الـ middleware يُولَّد مع `craft:generate`، بينما تسجيله في مجموعة `web` يحدث في `craft:install`. إن نُفّذ install قبل التوليد فسيجد الـ provider أن الصنف غير موجود بعد.

**الحل:**

```bash
php artisan craft:generate
php artisan craft:install --stack=blade
composer dump-autoload
php artisan optimize:clear
```

احتفظ بالترتيب: فعّل tenancy → ولّد → شغّل install → امسح الكاش. الواجهة تستطيع تفعيل المفتاح في إعدادات المشروع، لكنها لا تستطيع تسجيل middleware ولا تشغيل dump-autoload.

**الواجهة أم التيرمنال:** الاثنان جزئيًا — الإعداد من الواجهة، والتسجيل والإصلاح من التيرمنال.

### س16: DataTables لا يظهر أو يوجد شريط صفحات مكرر

**المشكلة/السؤال:** فعلت محرك الجداول لكن الجدول لم يتغير، أو ظهر pager ثانٍ أسفل الجدول.

**السبب:** `project.tables.engine` يحتاج إعادة توليد ليكتب الملفات المحلية وpartial الخاص بـ DataTables. البحث والفرز والصفحات تُدار في الخادم من جانب CraftPanel، و`paging: false` هو الافتراضي لتفادي pager ثانٍ.

**الحل:**

```bash
# من الواجهة: Project settings → tables_engine = datatables ثم Save & generate
php artisan craft:generate
php artisan view:clear
```

تُكتب الأصول محليًا في `public/vendor/craft/datatables/` بدون jQuery أو CDN. الواجهة تحفظ `page_length` وبقية مفاتيح `tables` عند تبديل المحرك. ستاك `api` يتجاهل هذا الإعداد تمامًا، والمحرك `builtin` يبقى الافتراضي.

**الواجهة أم التيرمنال:** الاثنان — التبديل والتوليد من الواجهة، والتيرمنال للتوليد اليدوي أو استعادة الأصول.

### س17: API يعيد 401

**المشكلة/السؤال:** طلب `/api/craft/projects` مرفوض رغم صحة البيانات.

**السبب:** المسارات محمية بـ `auth:sanctum`، ولا يوجد توكن صالح أو الترويسة خاطئة.

**الحل:**

```bash
php artisan tinker --execute="echo App\Models\User::first()->createToken('panel')->plainTextToken;"
curl -H "Authorization: Bearer YOUR_TOKEN" http://127.0.0.1:8000/api/craft/projects
```

تحقق من تثبيت `laravel/sanctum` ومن أن `App\Models\User` يستخدم `HasApiTokens` (يضيفه `craft:install --stack=api`). الواجهة لا تُصدر توكنات.

**الواجهة أم التيرمنال:** التيرمنال فقط.

### س18: Livewire غير موجود رغم اختيار ستاك `livewire`

**المشكلة/السؤال:** أخطاء `Livewire` أو صفحات فارغة بعد التوليد.

**السبب:** ثبّت `stack-blade` أو `stack-api` بدل `stack-livewire`، أو أن الحزمة لم تُثبّت في التطبيق المضيف.

**الحل:**

```bash
composer require "craftpanel/stack-livewire:^0.1"
php artisan craft:install --stack=livewire --force
php artisan craft:generate
```

إن كنت تستخدم ستاك `blade` فلا تحتاج Livewire إطلاقًا؛ هذه ليست مشكلة بل سلوك متوقع. الواجهة لا تستطيع تنفيذ `composer require`.

**الواجهة أم التيرمنال:** التيرمنال فقط.

### س19: مجموعة الشريط الجانبي لا تُفتح، أو زر الإنشاء السريع لا يستجيب

**المشكلة/السؤال:** ظلّت مجموعة القائمة مغلقة/مفتوحة خطأً، أو أن زر `quickCreate` لا يفتح النافذة.

**السبب:** هذه سلوكيات في ملفات الثيم المولَّدة: حالة المجموعة تُقرأ من `aria-expanded`، وأزرار الإنشاء السريع تستخدم مستمع أحداث مُفوَّض (delegated). نسخة قديمة من `craft.js`/CSS أو تعديل يدوي في الملفات المولَّدة يكسر السلوك.

**الحل:**

```bash
php artisan craft:generate
php artisan craft:install --stack=blade --theme=asil --force
npm ci && npm run build
php artisan view:clear
```

يمكنك ضبط `navigation.parent` والأيقونة من محرر الموديول ثم التوليد، لكن لا تعدّل الـ views المولَّدة يدويًا؛ انقل تعديلك إلى `@craft:custom`.

**الواجهة أم التيرمنال:** الاثنان — الإعداد من الواجهة، ونشر أصول الثيم وبناء Vite من التيرمنال.

### س20: الصور لا تظهر أو تحويلات المصغّرات (thumbnails) غير موجودة

**المشكلة/السؤال:** رفع الصورة ناجح لكن رابطها يعطي 404، أو لا توجد نسخة `thumb`.

**السبب:** الرابط العام `@storage` يحتاج `storage:link`، والتحويلات تحتاج امتداد GD. غياب GD يعني أن التحويلات تُتجاهل بصمت ويبقى الملف الأصلي معروضًا.

**الحل:**

```bash
php artisan storage:link
```

أضف في حقل `image`:

```yaml
conversions:
  thumb: { width: 320, height: 240 }
```

الواجهة تحفظ `conversions` الموجودة في الحقل ولا تُسقطها عند تعديل الموديول، لكن创建 حقل تحويل جديد أو تثبيت GD يتم من الملف/التيرمنال.

**الواجهة أم التيرمنال:** الاثنان — الواجهة تحفظ التحويلات، والتيرمنال لـ `storage:link` ولتثبيت GD.

### س21: `craft:validate` يرفض مفتاحًا أو يظهر ميجريشن مكرر

**المشكلة/السؤال:** رسالة تقول إن مفتاحًا غير مدعوم، أو تظهر ميجريشنات مكررة بعد التوليد في يوم آخر.

**السبب:** خطأ إملائي في الـ YAML أو مفتاح غير مدعوم، أو أن اسم ميجريشن مولَّد غيّره شخص يدويًا. الأوامر تعرض اسم الملف ورقم السطر.

**الحل:**

```bash
php artisan craft:validate
php artisan craft:status
php artisan craft:schema --force
```

لا تُغيّر أسماء الميجريشنات المولَّدة؛ `.craft/manifest.json` هو سجل التواريخ. الواجهة تعرض أخطاء التحقق قبل التوليد وتمنع أنواع الحقول غير المدعومة، لكن إصلاح YAML يدويًا أو استعادة manifest من Git يتم من التيرمنال.

**الواجهة أم التيرمنال:** الاثنان — الواجهة للتحقق، والتيرمنال لإصلاح الملفات واستعادة السجل.

### س22: لماذا تظهر أيقونات Font Awesome في الواجهة ولا تظهر في التطبيق المولَّد؟

**المشكلة/السؤال:** الأيقونات مختلفة بين `/craft-builder` واللوحة الناتجة.

**السبب:** سلوك متوقع: UI Builder يستخدم نسخة محلية من Font Awesome Free (مغلفة في الحزمة، بلا CDN)، أمّا التطبيق المولَّد فيستخدم أيقونات SVG مضمّنة عبر `CraftPanel\Support\Icons` ليبقى بلا أي اعتماد خارجي.

**الحل:** لا يوجد إصلاح مطلوب. لا تحمّل FontAwesome في التطبيق المولَّد إلا إن أردت ذلك بنفسك.

**الواجهة أم التيرمنال:** لا شيء — سلوك تصميمي مقصود.

### س23: هل يمكن حذف حزم CraftPanel بعد التوليد؟

**المشكلة/السؤال:** تريد نشر التطبيق بدون حزم المولد وتتخوف من كسره وقت التشغيل.

**السبب:** الكود المولَّد Laravel عادي، ولا يشير إلى `craftpanel/*` وقت التشغيل؛ حتى ملفات PRO المولَّدة مستقلة. اختبارات E2E تعطّل الـ providers بعد التوليد وتُمرّر كل الاختبارات.

**الحل:**

```bash
composer remove craftpanel/core craftpanel/stack-blade craftpanel/themes
```

احتفظ بالحزم في بيئة التطوير إن كنت ستعيد التوليد، وراجع `composer.json` و`.craft/manifest.json` قبل الحذف. الواجهة لا تستطيع تعديل `composer.json`.

**الواجهة أم التيرمنال:** التيرمنال فقط.

### مقترحات لتطوير الحزمة (خارطة طريق مقترحة، غير مطبقة بعد)

الهدف هو نفس الهدف الحالي: **local-first**، والتطبيق المولَّد يبقى بلا اعتماد وقت التشغيل. كل مكتبة أدناه تُثبَّت وتُضمَّن محليًا إن لزم الأمر، ولا تُحمَّل من CDN.

| الأولوية | المقترح | الفائدة | مكتبة محلية مقترحة |
|---|---|---|---|
| P0 | **مقارنة مخطط قاعدة البيانات الفعلي بالـ Blueprint** وتوليد `ALTER` آمن بدل إعادة بناء الجدول | تقليل فقدان البيانات وتجنّب `--fresh` | `doctrine/dbal` كأداة وقت تطوير داخل الحزمة |
| P0 | **استعادة نسخة `.bak` من الواجهة** مع معاينة الفرق قبل الاستعادة | حل تعارضات التوليد دون التيرمنال | `diff2html` مضمّن محليًا لعرض الفروق |
| P0 | **سجل تدقيق محلي لأفعال UI Builder** (من غيّر ماذا ومتى) في `.craft/audit.log` | قابلية التتبع في الفرق | لا يحتاج مكتبة؛ ملف JSONL محلي |
| P1 | **محرر YAML ذو إكمال تلقائي وتحقق فوري** داخل الواجهة | تقليل أخطاء المفاتيح | `CodeMirror 6` أو `Monaco` مضمّنان محليًا |
| P1 | **مولّد JSON Schema للمشروع** (`craft:schema-json`) لإعطاء IntelliSense في IDE | اكتشاف الخطأ قبل تشغيل الأوامر | `symfony/yaml` الحالية + مخطط JSON مولَّد |
| P1 | **أزرار إصلاح ذكية في شاشة Status** تنفّذ `craft:install`/`craft:generate` بعد تأكيد | تقليل التنقل بين الواجهة والتيرمنال | `symfony/process` (موجود فعليًا في `craft:ui`) |
| P1 | **فحص جودة للتطبيق المولَّد**: Pint + PHPStan + اختبارات الدخان بضغطة زر | جودة أعلى قبل النشر | `laravel/pint` و`larastan` كأدوات تطوير محلية |
| P2 | **ثيم واجهة_builder احترافي** بواجهة موحّدة مع اللوحة المولَّدة | تجربة مستخدم أفضل للمطور | `Tabler` أو `AdminLTE` مضمّن محليًا |
| P2 | **معرض موديولات/قوالب محلي** (CRUD، Blog، Inventory) يُستورد كـ Blueprint | تسريع البداية | قوالب YAML + أيقونات SVG محلية |
| P2 | **تصدير تقرير حالة PDF/طباعة** من شاشة Status | مشاركة الحالة مع العميل | `dompdf` مضمّن محليًا، أو طباعة المتصفح كما هو معمول به في التوثيق |

> كل المقترحات تحترم القاعدة: لا CDN، ولا خدمة خارجية، ولا اعتماد وقت التشغيل في التطبيق المولَّد. المكتبات المقترحة تُستخدم داخل أدوات التطوير/البناء فقط.

---

## 20. الأسئلة الشائعة

**هل أحتاج CraftPanel بعد التوليد؟**
لا. الكود المولَّد Laravel عادي وبدون أي اعتماد على `craftpanel/*` وقت التشغيل. احتفظ بالحزم فقط إن كنت ستولّد/تعيد التوليد لاحقًا.

**ما الفرق بين `stack` و`theme`؟**
الستاك يحدد **شكل الكود** (Livewire/Blade/API). الثيم يحدد **المظهر** فقط (Blade + CSS). يمكن تغيير الثيم مع الحفاظ على نفس الستاك والمنطق.

**هل يمكنني تغيير الستاك لاحقًا؟**
نعم نظريًا: ثبّت حزمة الستاك الجديد، غيّر `project.stack`، ثم `craft:install --stack=...` و`craft:generate`. راجع `craft:status` و`craft:diff` واحذف ملفات الستاك القديم غير المستخدمة يدويًا عند الحاجة.

**هل يدعم RTL والعربية؟**
نعم. ثيم Asil مبني RTL-first، والترجمات تُولَّد لكل لغة في `locales`، والحقول المترجمة تحفظ قيمة لكل لغة.

**هل يعمل مع Laravel 13؟**
نعم، قيود الحزم `illuminate ^12|^13`. دعم Laravel 14 مخطط له كسبرنت «Day-One».

**هل يوجد دعم لتحويلات الصور (thumbnails)؟**
نعم. أضف `conversions` إلى حقل `image` مثل `thumb: {width: 320, height: 240}`، وسيولّد `MediaStore` المشتقات عبر GD عند الرفع، وتفضّل المعاينة نسخة `thumb`. إذا لم يكن GD مثبتًا تُتجاهل التحويلات بصمت ويظل الملف الأصلي يُخزَّن ويُعرض.

**هل يعمل PRO بدون حزمة `craftpanel/pro` في الإنتاج؟**
نعم، ملفات PRO المولَّدة عادية ولا تشير إلى الحزمة. الـ E2E يثبت ذلك بتشغيل اختبارات التطبيق بعد تعطيل providers.

**هل يوجد تفعيل/فحص ترخيص؟**
نعم. مفتاح موقّع (Ed25519) يُتحقق منه **محليًا بدون أي اتصال**: `php artisan craft:license --key="CPRO1...."` أو `CRAFTPANEL_PRO_LICENSE_KEY`. بعد انتهاء الصلاحية يعمل التوليد 14 يومًا كسماح offline، والتحقق في ألفا soft (تحذيرات) ويمكن جعله صارمًا بـ `CRAFTPANEL_PRO_LICENSE_ENFORCE=true`. راجع [docs/pro/licensing.md](../pro/licensing.md).

**هل يمكن استخدامه لعدة مشاريع/مستأجرين؟**
نعم. Multi-Tenancy في PRO يعزل البيانات لكل مستأجر داخل نفس التطبيق. لفصل كامل، شغّل نسخة تطبيق لكل عميل.

---

## 21. الترخيص والتسعير

| الخطة | السعر | تشمل |
|---|---|---|
| Community | **0$** | MIT: كل الستاكات، الثيمات، CLI، UI Builder، وكل الميزات المجانية |
| PRO Individual | **79$/سنة** أو **149$ مدى الحياة** | كل ميزات PRO، مقعد مطور واحد، تطبيق إنتاج واحد |
| PRO Agency | **199$/سنة** | 5 مقاعد، تطبيقات عملاء غير محدودة، دعم أولوية (48 ساعة) |
| Enterprise | من **1,500$/سنة** | SLA، تدريب/تأهيل، تطوير موديولات مخصصة، فواتير PO |

- ملفات PRO **المولَّدة** ملكك ويمكنك تعديلها ونشرها بحرية.
- لا يُسمح بإعادة توزيع حزمة `craftpanel/pro` نفسها أو stubsها.
- لا يوجد phone-home أو فحص لكل طلب.
- التفاصيل الكاملة: [`docs/pro/pricing-licensing.md`](../pro/pricing-licensing.md).

---

## 22. خريطة التوثيق

| الملف | المحتوى |
|---|---|
| [`docs/quick-start.md`](../quick-start.md) | البدء السريع خطوة بخطوة |
| [`docs/plan/04-blueprint-spec.md`](../plan/04-blueprint-spec.md) | مواصفات الـ Blueprint التفصيلية |
| [`docs/THEMES.md`](../../THEMES.md) | الثيمات وتراخيصها |
| [`docs/adr/`](../adr/) | قرارات المعمارية (ADR) |
| [`docs/pro/README.md`](../pro/README.md) | فهرس PRO الكامل |
| [`docs/pro/configuration.md`](../pro/configuration.md) | مرجع `project.pro` |
| [`docs/pro/licensing.md`](../pro/licensing.md) | تفعيل الترخيص والمهلة والتحقق |
| [`docs/pro/tenancy.md`](../pro/tenancy.md) | Multi-Tenancy |
| [`docs/pro/import-export.md`](../pro/import-export.md) | Import/Export |
| [`docs/pro/approvals.md`](../pro/approvals.md) | Approval Workflows |
| [`docs/pro/notifications.md`](../pro/notifications.md) | Notification Center |
| [`docs/pro/audit-ui.md`](../pro/audit-ui.md) | Audit UI |
| [`docs/pro/tree.md`](../pro/tree.md) | Tree Manager |
| [`docs/pro/advanced-reports.md`](../pro/advanced-reports.md) | Advanced Reports |
| [`docs/pro/pricing-licensing.md`](../pro/pricing-licensing.md) | التسعير والترخيص |
| [`demo-app/`](../../demo-app/) | Blueprint كل الميزات المجانية |
| [`demo-app-pro/`](../../demo-app-pro/) | Blueprint كل الميزات + PRO |

---

## 23. أدوات محلية إضافية (CLI وBuilder)

هذه المجموعة تُكمل أدوات التشخيص دون أن تضيف أي اعتماد وقت التشغيل على التطبيق المولَّد. كلها تعمل محليًا: لا CDS، لا اتصال شبكي، ولا حزم Composer جديدة.

### 23.1 توافق Tailwind v4 مع Vite

ثيم **Asil** يستخدم Tailwind v4 (`@import "tailwindcss"` و`@source`). لذلك يحتاج إلى إضافة `@tailwindcss/vite` إلى `plugins` في `vite.config.js`، وإزالة إعدادات Tailwind القديمة من PostCSS، وترحيل `resources/css/app.css` من `@tailwind base/components/utilities` إلى `@import "tailwindcss";`.

`craft:install` يفعل ذلك تلقائيًا عند نشر ثيم v4، ويطبع ملخصًا لما عدّله. إذا كنت تصلح تطبيقًا موجودًا يدويًا:

```bash
php artisan craft:install --force
npm install
npm run build
```

ومع ذلك يبقى فحص `tailwind-vite-plugin` ظاهرًا في `craft:status --json` تحت `diagnostics.checks` ليخبرك بالضبط إن كانت الحزمة أو الـ plugin مفقودين.

> الخطأ المعروف: `Unknown word "use strict"` أو «You're trying to use tailwindcss directly as a PostCSS plugin» يعني أن PostCSS يحاول قراءة `tailwindcss/lib/index.js` كملف CSS. السبب دائمًا إعداد v3 قديم مع Tailwind v4.

### 23.2 UI Builder: قوالب، نسخ احتياطي، ثيم داكن، طباعة

- **معرض قوالب محلي:** ثلاثة Blueprints جاهزة (`crud`, `blog`, `inventory`) داخل الحزمة. زر «Templates» ينشئ نسخة في `craft/modules/` برعاية `BlueprintRepository`، ويرفض الكتابة فوق موديول موجود.
- **شاشة Backups:** تعرض ملفات `.bak` المسجَّلة في الـ manifest فقط، مع معاينة diff محلية (LCS) قبل الاستعادة. الاستعادة تحل محل الملف وتحذف `.bak` وتسجّل حدثًا في سجل التدقيق. التحقق من `realpath` يمنع الخروج من جذر المشروع أو اتباع symlinks.
- **ثيم Builder فاتح/داكن:** يُحفظ في `localStorage`، ويحترم تفضيل النظام عند أول زيارة، ويعمل بدون أي مكتبة JavaScript خارجية.
- **طباعة/حفظ PDF:** زر `window.print()` مع تنسيق `@media print` يخفي أشرطة الأدوات ويطبع المحتوى فقط.
- **مرجع مفاتيح YAML:** لوحة صغيرة في Project settings ومحرر الموديول تعرض المفاتيح الشائعة وتنسخها بنقرة واحدة، مع تذكير بأن التحقق يعمل عند الحفظ.

### 23.3 سجل التدقيق المحلي

`CraftPanel\Audit\AuditLog` يكتب سجل JSONL في `.craft/audit.log` (بصلاحية `0600`) عند كل إجراء مؤثر في Builder: إنشاء/حفظ/حذف/توليد موديول، مزامنة قاعدة البيانات، حفظ الإعدادات، وأزرار الإصلاح في Status. القيم الحساسة (`token`, `license`, `password`, `secret`, `key`) تُستبدل بـ `[redacted]`. السجل للاستخدام المحلي ولا يُرسل لأي مكان.

### 23.4 أوامر الجودة وJSON Schema

| الأمر | الوصف |
|---|---|
| `craft:schema-json [--output=...]` | يولّد JSON Schema (draft 2020-12) لـ `craft.yaml` وللموديولات (تحت `#/$defs/module`) من الـ Validator وFieldRegistry الفعليين. الافتراضي `.craft/craft.schema.json` عند تحديد `--output`، وإلا يُطبع على stdout. |
| `craft:quality [--pint] [--analyse] [--tests] [--timeout=120] [--json]` | يشغّل أدوات المشروع المحلية: `pint --test`، `phpstan analyse` (إذا وُجد إعداد له)، و`pest`/`phpunit`. الأدوات الغائبة تُعرض `skipped` ولا تُفشل الأمر. بإضافة `--json` تحصل على نتيجة قابلة للاستهلاك برمجيًا. |
| `craft:schema-diff [module] [--all] [--json] [--apply] [--allow-destructive]` | يقارن مخطط قاعدة البيانات الحقيقي بالجداول المطلوبة من الـ Blueprints. يقترح فقط إضافات آمنة (إنشاء جدول، إضافة عمود، تخفيف `NOT NULL`، إضافة فهرس) بشكل افتراضي. الحذف لا يظهر إلا مع `--allow-destructive` ولا يُنفَّذ إلا مع `--apply --allow-destructive`. لا يضيف `doctrine/dbal`، ولا يحذف بيانات صامتًا. |

مثال مراجعة آمنة قبل تطبيق أي تغيير:

```bash
php artisan craft:schema-diff --json
php artisan craft:schema-diff --apply
```

### 23.5 إصلاحات Status الذكية

شاشة Status في Builder أصبحت تنفّذ إجراءاتها الخاصة بدل الاكتفاء برسائل التوصية: إعادة نشر الثيم، توليد اللوحة (بغير `--force` افتراضيًا)، `storage:link`، وإعادة تثبيت ستاك Vite مع تذكير بتشغيل `npm install && npm run build`. كل إجراء يسجَّل في سجل التدقيق ويعيد تحليل التقرير فورًا. الأزرار الخطرة محمية بـ `wire:confirm`، وهناك زر طباعة مستقل عن أي مكتبة.

### 23.6 منتقي أيقونات Font Awesome محلي

- ⁧محرر الموديول يفتح منتقيًا قابلًا للبحث يعرض أيقونات **Font Awesome Free** المضمّنة في الحزمة (Solid / Regular / Brands) مرتبة في شبكة، مع بحث فوري وتبويبات. الـ CSS والخطوط تُقدَّم من مسار Builder نفسه؛ لا CDN ولا اتصال شبكي.⁩
- ⁧عند اختيار أيقونة لها نظير SVG في `⁦Icons⁩` يُحفظ الاسم في `⁦navigation.icon⁩` (تستخدمه اللوحة المولَّدة) ويُحفظ صنف Font Awesome في `⁦navigation.fa_icon⁩` (يستخدمه Builder فقط). الأيقونة التي ليس لها نظير SVG تُستخدم داخل Builder فقط وتبقى اللوحة المولَّدة على أيقونتها السابقة؛ النقطة الخضراء في الشبكة تميّز الأيقونات المدعومة في اللوحة.⁩
- ⁧المفتاحان الجديدان `⁦fa_icon⁩` و`⁦parent_fa_icon⁩` مقبولان من `⁦craft:validate⁩` مع التحقق من صيغة الصنف مثل `⁦fa-solid fa-house⁩`، ولا يضيفان أي اعتماد إلى التطبيق المولَّد الذي يظل يرسم الأيقونات كـ SVG مضمّن.⁩

---

> **ملاحظة ألفا:** واجهات الـ Blueprint والأوامر مستقرة نسبيًا لكنها قد تتغير قبل `1.0`. راجع `CHANGELOG.md` قبل الترقية، وثبّت إصدار الحزم في مشاريعك.
