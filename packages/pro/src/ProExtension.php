<?php

namespace CraftPanel\Pro;

use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Pipeline\Extension;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Pro\Licensing\LicenseManager;
use CraftPanel\Resolve\ResolvedModule;
use Illuminate\Support\Str;

/**
 * The commercial PRO extension: project-level features that sit beside the
 * generated panel and are emitted only when `project.pro` asks for them.
 *
 * Everything is written as ordinary application code, so a generated app has
 * no runtime dependency on this package.
 */
final class ProExtension implements Extension
{
    public function __construct(
        protected readonly string $stubPath = __DIR__.'/../stubs',
        protected readonly ?LicenseManager $licenses = null,
    ) {}

    /**
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<string>
     */
    public function validate(ProjectConfig $config, array $modules): array
    {
        $pro = ProConfig::fromProject($config);

        if (! $pro->enabled) {
            return [];
        }

        // The API stack is headless: `project.pro` is ignored rather than
        // rejected so one blueprint can be generated for every stack.
        if (! in_array($config->stack, ['livewire', 'blade'], true)) {
            return [];
        }

        if ($pro->hasAnything()) {
            $blocked = $this->licenses?->blockingMessage();

            if ($blocked !== null) {
                return [$blocked];
            }
        }

        return $pro->validate($modules);
    }

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    public function files(array $modules, ProjectConfig $config): array
    {
        $pro = ProConfig::fromProject($config);

        if (! $pro->hasAnything() || ! in_array($config->stack, ['livewire', 'blade'], true)) {
            return [];
        }

        $operations = [
            $this->operation('resources/views/craft/pro-navigation.blade.php', 'pro-navigation.stub', [
                'notificationLink' => $pro->notifications ? $this->notificationLink() : '',
                'importExportLink' => $pro->importExportModules !== [] ? $this->importExportLink() : '',
                'approvalLink' => $pro->approvalModules !== [] ? $this->approvalLink() : '',
                'auditLink' => $pro->auditUi ? $this->auditLink() : '',
                'treeLinks' => $this->treeLinks($pro, $modules),
                'reportLink' => $pro->advancedReports !== [] ? $this->reportLink() : '',
                'tenantLink' => $pro->hasTenancy() ? $this->tenantLink() : '',
            ], FileOperation::HYBRID),
        ];

        foreach ($config->locales as $locale) {
            $lines = [];

            foreach ($this->langData($locale) as $key => $value) {
                $lines[] = '    '.var_export($key, true).' => '.var_export($value, true).',';
            }

            $operations[] = $this->operation(
                'lang/'.$locale.'/craft/pro.php',
                'lang-pro.stub',
                ['keys' => implode("\n", $lines)],
            );
        }

        if ($pro->notifications) {
            array_push($operations, ...$this->notificationOperations());
        }

        if ($pro->auditUi) {
            array_push($operations, ...$this->auditOperations());
        }

        if ($pro->importExportModules !== []) {
            array_push($operations, ...$this->importExportOperations($pro, $modules));
        }

        if ($pro->approvalModules !== []) {
            array_push($operations, ...$this->approvalOperations($pro, $modules));
        }

        if ($pro->treeModules !== []) {
            array_push($operations, ...$this->treeOperations($pro, $modules));
        }

        if ($pro->advancedReports !== []) {
            array_push($operations, ...$this->reportOperations($pro, $modules));
        }

        if ($pro->hasTenancy()) {
            array_push($operations, ...$this->tenancyOperations($pro, $modules));
        }

        return $operations;
    }

    // ── Notifications ─────────────────────────────────────────────────────

    /**
     * @return list<FileOperation>
     */
    protected function notificationOperations(): array
    {
        return [
            $this->operation('database/migrations/0000_00_00_000000_create_craft_notifications_table.php', 'notification-migration.stub'),
            $this->operation('app/Models/CraftNotification.php', 'notification-model.stub', [], FileOperation::HYBRID),
            $this->operation('app/Http/Controllers/CraftNotificationController.php', 'notification-controller.stub', [], FileOperation::HYBRID),
            $this->operation('resources/views/craft/notifications/index.blade.php', 'notification-view.stub', [], FileOperation::HYBRID),
            $this->operation('routes/craft/pro-notifications.php', 'notification-route.stub'),
            $this->operation('tests/Feature/Craft/NotificationCenterTest.php', 'notification-test.stub'),
        ];
    }

    // ── Audit UI ──────────────────────────────────────────────────────────

    /**
     * @return list<FileOperation>
     */
    protected function auditOperations(): array
    {
        return [
            $this->operation('app/Http/Controllers/CraftAuditController.php', 'audit-controller.stub', [], FileOperation::HYBRID),
            $this->operation('resources/views/craft/audit/index.blade.php', 'audit-index-view.stub', [], FileOperation::HYBRID),
            $this->operation('resources/views/craft/audit/show.blade.php', 'audit-show-view.stub', [], FileOperation::HYBRID),
            $this->operation('routes/craft/pro-audit.php', 'audit-route.stub'),
            $this->operation('tests/Feature/Craft/AuditUiTest.php', 'audit-test.stub'),
        ];
    }

    // ── Import / Export ───────────────────────────────────────────────────

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    protected function importExportOperations(ProConfig $pro, array $modules): array
    {
        $definitions = [];

        foreach ($pro->importExportModules as $name) {
            if (! isset($modules[$name])) {
                continue;
            }

            $definitions[$this->slug($modules[$name])] = $this->importExportDefinition($modules[$name]);
        }

        $routes = [];

        foreach (array_keys($definitions) as $slug) {
            $permission = $this->permissionPrefixForSlug($slug, $modules);

            $routes[] = "        Route::get('/".$slug."', [CraftImportExportController::class, 'show'])->name('".$slug."')->defaults('module', '".$slug."')->middleware('permission:".$permission.".view');";
            $routes[] = "        Route::get('/".$slug."/template', [CraftImportExportController::class, 'template'])->name('".$slug.".template')->defaults('module', '".$slug."')->middleware('permission:".$permission.".view');";
            $routes[] = "        Route::get('/".$slug."/export', [CraftImportExportController::class, 'export'])->name('".$slug.".export')->defaults('module', '".$slug."')->middleware('permission:".$permission.".view');";
            $routes[] = "        Route::post('/".$slug."/preview', [CraftImportExportController::class, 'preview'])->name('".$slug.".preview')->defaults('module', '".$slug."')->middleware('permission:".$permission.".create');";
            $routes[] = "        Route::post('/".$slug."/import', [CraftImportExportController::class, 'import'])->name('".$slug.".import')->defaults('module', '".$slug."')->middleware('permission:".$permission.".create');";
        }

        return [
            $this->operation('app/Http/Controllers/CraftImportExportController.php', 'import-export-controller.stub', [
                'definitions' => var_export($definitions, true),
            ], FileOperation::HYBRID),
            $this->operation('resources/views/craft/import-export/index.blade.php', 'import-export-view.stub', [], FileOperation::HYBRID),
            $this->operation('resources/views/craft/import-export/show.blade.php', 'import-export-show-view.stub', [], FileOperation::HYBRID),
            $this->operation('resources/views/craft/import-export/preview.blade.php', 'import-export-preview-view.stub', [], FileOperation::HYBRID),
            $this->operation('resources/views/craft/import-export/report.blade.php', 'import-export-report-view.stub', [], FileOperation::HYBRID),
            $this->operation('routes/craft/pro-import-export.php', 'import-export-route.stub', [
                'routes' => implode("\n", $routes),
            ]),
            $this->operation('tests/Feature/Craft/ImportExportTest.php', 'import-export-test.stub', [
                'definition' => var_export($definitions[array_key_first($definitions)] ?? null, true),
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function importExportDefinition(ResolvedModule $module): array
    {
        $columns = [];

        foreach ($module->fields as $field) {
            if ($field->migrationLine === null || $field->definition->type === 'password') {
                continue;
            }

            $columns[] = [
                'name' => $field->definition->name,
                'label' => Str::headline($field->definition->name),
                'required' => ! $field->nullable,
                'translatable' => $field->translatable,
            ];
        }

        return [
            'model' => $module->modelFqn,
            'label' => Str::headline($module->module),
            'plural' => Str::headline(Str::pluralStudly($module->module)),
            'slug' => $this->slug($module),
            'columns' => $columns,
            'display' => $this->displayField($module),
            'permission' => Str::snake($module->module),
        ];
    }

    // ── Approvals ─────────────────────────────────────────────────────────

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    protected function approvalOperations(ProConfig $pro, array $modules): array
    {
        $definitions = [];

        foreach ($pro->approvalModules as $name) {
            if (! isset($modules[$name])) {
                continue;
            }

            $definitions[$this->slug($modules[$name])] = [
                'model' => $modules[$name]->modelFqn,
                'label' => Str::headline($modules[$name]->module),
                'plural' => Str::headline(Str::pluralStudly($modules[$name]->module)),
                'slug' => $this->slug($modules[$name]),
                'display' => $this->displayField($modules[$name]),
                'permission' => Str::snake($modules[$name]->module),
            ];
        }

        $modules = var_export(array_keys($definitions), true);

        return [
            $this->operation('database/migrations/0000_00_00_000000_create_craft_approvals_table.php', 'approval-migration.stub'),
            $this->operation('app/Models/CraftApproval.php', 'approval-model.stub', [], FileOperation::HYBRID),
            $this->operation('app/Http/Controllers/CraftApprovalController.php', 'approval-controller.stub', [
                'definitions' => var_export($definitions, true),
            ], FileOperation::HYBRID),
            $this->operation('resources/views/craft/approvals/index.blade.php', 'approval-view.stub', [], FileOperation::HYBRID),
            $this->operation('routes/craft/pro-approvals.php', 'approval-route.stub', [
                'modules' => $modules,
            ]),
            $this->operation('tests/Feature/Craft/ApprovalWorkflowTest.php', 'approval-test.stub', [
                'definition' => var_export($definitions[array_key_first($definitions)] ?? ['model' => 'App\\Models\\Project', 'slug' => 'projects', 'display' => 'name'], true),
            ]),
        ];
    }

    // ── Tree / Nested Manager ─────────────────────────────────────────────

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    protected function treeOperations(ProConfig $pro, array $modules): array
    {
        $operations = [];
        $definitions = [];

        foreach ($pro->treeModules as $name) {
            if (! isset($modules[$name])) {
                continue;
            }

            $module = $modules[$name];
            $table = $module->table;

            $definitions[$this->slug($module)] = [
                'model' => $module->modelFqn,
                'label' => Str::headline($module->module),
                'plural' => Str::headline(Str::pluralStudly($module->module)),
                'slug' => $this->slug($module),
                'display' => $this->displayField($module),
                'table' => $table,
                'permission' => Str::snake($module->module),
            ];

            // Only add the columns the module does not already define; adding
            // `parent_id`/`sort_order` twice would break the migration.
            $missing = [];

            if ($module->field('parent_id') === null) {
                $missing[] = 'parent_id';
            }

            if ($module->field('sort_order') === null) {
                $missing[] = 'sort_order';
            }

            if ($missing !== []) {
                $lines = [];

                foreach ($missing as $column) {
                    $lines[] = $column === 'parent_id'
                        ? "            \$table->unsignedBigInteger('parent_id')->nullable()->index();"
                        : "            \$table->integer('sort_order')->default(0)->index();";
                }

                $operations[] = $this->operation(
                    'database/migrations/0000_00_00_000000_add_tree_columns_to_'.$table.'_table.php',
                    'tree-migration.stub',
                    [
                        'table' => var_export($table, true),
                        'columns' => implode("\n", $lines),
                        'dropColumns' => implode(', ', array_map(
                            static fn (string $column): string => var_export($column, true),
                            $missing,
                        )),
                    ],
                );
            }
        }

        $slugs = var_export(array_keys($definitions), true);

        array_push($operations,
            $this->operation('app/Http/Controllers/CraftTreeController.php', 'tree-controller.stub', [
                'definitions' => var_export($definitions, true),
            ], FileOperation::HYBRID),
            $this->operation('resources/views/craft/tree/index.blade.php', 'tree-view.stub', [], FileOperation::HYBRID),
            $this->operation('resources/views/craft/tree/branch.blade.php', 'tree-branch.stub', [], FileOperation::HYBRID),
            $this->operation('routes/craft/pro-tree.php', 'tree-route.stub', [
                'modules' => $slugs,
            ]),
            $this->operation('tests/Feature/Craft/TreeManagerTest.php', 'tree-test.stub', [
                'definition' => var_export($definitions[array_key_first($definitions)] ?? ['model' => 'App\\Models\\Category', 'slug' => 'categories', 'display' => 'name', 'table' => 'categories'], true),
            ]),
        );

        return $operations;
    }

    // ── Advanced Reports ──────────────────────────────────────────────────

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    protected function reportOperations(ProConfig $pro, array $modules): array
    {
        $definitions = [];

        foreach ($pro->advancedReports as $report) {
            $name = $report['module'];

            if (! isset($modules[$name])) {
                continue;
            }

            $module = $modules[$name];

            $definitions[] = [
                'name' => $report['name'],
                'model' => $module->modelFqn,
                'label' => $report['label']['en'] ?? Str::headline($module->module).' — '.Str::headline($report['name']),
                'labels' => $report['label'],
                'type' => $report['type'],
                'date_column' => $report['date_column'],
                'group_by' => $report['group_by'],
                'aggregate' => $report['aggregate'],
                'column' => $report['column'] ?? null,
                'permission' => Str::snake($module->module),
            ];
        }

        return [
            $this->operation('app/Http/Controllers/CraftAdvancedReportController.php', 'report-controller.stub', [
                'definitions' => var_export($definitions, true),
            ], FileOperation::HYBRID),
            $this->operation('resources/views/craft/pro-reports/index.blade.php', 'report-view.stub', [], FileOperation::HYBRID),
            $this->operation('routes/craft/pro-reports.php', 'report-route.stub'),
            $this->operation('tests/Feature/Craft/AdvancedReportTest.php', 'report-test.stub', [
                'definition' => var_export($definitions[0] ?? null, true),
            ]),
        ];
    }

    // ── Multi-Tenancy ─────────────────────────────────────────────────────

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    protected function tenancyOperations(ProConfig $pro, array $modules): array
    {
        $tables = [];
        $models = [];
        $definition = null;

        foreach ($modules as $module) {
            if ($module->module === $pro->tenancy['model']) {
                continue;
            }

            $models[] = $module->modelFqn;

            if ($module->field($pro->tenancy['foreign_key']) === null) {
                $tables[] = $module->table;
            }

            $definition ??= [
                'model' => $module->modelFqn,
                'label' => Str::headline($module->module),
                'plural' => Str::headline(Str::pluralStudly($module->module)),
                'slug' => $this->slug($module),
                'display' => $this->displayField($module),
                'table' => $module->table,
                'permission' => Str::snake($module->module),
            ];
        }

        $foreignKey = $pro->tenancy['foreign_key'];
        $tenantTable = Str::snake(Str::pluralStudly($pro->tenancy['model']));
        $tenantModel = 'App\\Models\\'.$pro->tenancy['model'];

        return [
            $this->operation('database/migrations/0000_00_00_000000_create_tenants_table.php', 'tenant-migration.stub', [
                'tenantTable' => var_export($tenantTable, true),
                'slugColumn' => var_export($pro->tenancy['slug_column'], true),
                'nameColumn' => var_export($pro->tenancy['name_column'], true),
            ]),
            $this->operation('database/migrations/0000_00_00_000001_add_tenancy_columns.php', 'tenancy-columns-migration.stub', [
                'foreignKey' => var_export($foreignKey, true),
                'tenantTable' => var_export($tenantTable, true),
                'tables' => var_export($tables, true),
            ]),
            $this->operation('app/Models/'.$pro->tenancy['model'].'.php', 'tenant-model.stub', [
                'model' => $pro->tenancy['model'],
                'slugColumn' => var_export($pro->tenancy['slug_column'], true),
                'nameColumn' => var_export($pro->tenancy['name_column'], true),
            ], FileOperation::HYBRID),
            $this->operation('app/Support/TenantContext.php', 'tenant-context.stub', [
                'tenantModel' => var_export($tenantModel, true),
                'tenantTable' => var_export($tenantTable, true),
            ], FileOperation::HYBRID),
            $this->operation('app/Models/Scopes/TenantScope.php', 'tenant-scope.stub', [
                'foreignKey' => var_export($foreignKey, true),
            ], FileOperation::HYBRID),
            $this->operation('app/Http/Middleware/ResolveTenant.php', 'tenant-middleware.stub', [
                'foreignKey' => var_export($foreignKey, true),
                'models' => var_export($models, true),
                'tenantModel' => var_export($tenantModel, true),
            ], FileOperation::HYBRID),
            $this->operation('app/Http/Controllers/CraftTenantController.php', 'tenant-controller.stub', [
                'tenantModel' => var_export($tenantModel, true),
                'tenantTable' => var_export($tenantTable, true),
                'slugColumn' => var_export($pro->tenancy['slug_column'], true),
                'nameColumn' => var_export($pro->tenancy['name_column'], true),
            ], FileOperation::HYBRID),
            $this->operation('resources/views/craft/tenants/index.blade.php', 'tenant-view.stub', [
                'slugColumn' => var_export($pro->tenancy['slug_column'], true),
                'nameColumn' => var_export($pro->tenancy['name_column'], true),
            ], FileOperation::HYBRID),
            $this->operation('routes/craft/pro-tenancy.php', 'tenant-route.stub'),
            $this->operation('tests/Feature/Craft/TenancyTest.php', 'tenant-test.stub', [
                'models' => var_export($models, true),
                'foreignKey' => var_export($foreignKey, true),
                'tenantTable' => var_export($tenantTable, true),
                'tenantModel' => var_export($tenantModel, true),
                'slugColumn' => var_export($pro->tenancy['slug_column'], true),
                'nameColumn' => var_export($pro->tenancy['name_column'], true),
                'definition' => var_export($definition, true),
            ]),
        ];
    }

    // ── Navigation ────────────────────────────────────────────────────────

    protected function navClass(): string
    {
        return 'craft-nav-link flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-100';
    }

    protected function notificationLink(): string
    {
        return '<a href="{{ route(\'craft.notifications.index\') }}" class="'.$this->navClass().'">{{ __(\'craft/pro.notifications\') }}</a>';
    }

    protected function importExportLink(): string
    {
        return '<a href="{{ route(\'craft.pro.import-export.index\') }}" class="'.$this->navClass().'">{{ __(\'craft/pro.import_export\') }}</a>';
    }

    protected function approvalLink(): string
    {
        return '<a href="{{ route(\'craft.pro.approvals.index\') }}" class="'.$this->navClass().'">{{ __(\'craft/pro.approvals\') }}</a>';
    }

    protected function auditLink(): string
    {
        return '<a href="{{ route(\'craft.audit.index\') }}" class="'.$this->navClass().'">{{ __(\'craft/pro.audit\') }}</a>';
    }

    /**
     * @param  array<string, ResolvedModule>  $modules
     */
    protected function treeLinks(ProConfig $pro, array $modules): string
    {
        $links = [];

        foreach ($pro->treeModules as $name) {
            if (! isset($modules[$name])) {
                continue;
            }

            $slug = $this->slug($modules[$name]);
            $label = Str::headline(Str::pluralStudly($modules[$name]->module));

            $links[] = '<a href="{{ route(\'craft.pro.tree.show\', [\'module\' => '.var_export($slug, true).']) }}" class="'.$this->navClass().'">{{ __(\'craft/pro.tree\') }}: '.e($label).'</a>';
        }

        return implode("\n        ", $links);
    }

    protected function reportLink(): string
    {
        return '<a href="{{ route(\'craft.pro.reports.index\') }}" class="'.$this->navClass().'">{{ __(\'craft/pro.reports\') }}</a>';
    }

    protected function tenantLink(): string
    {
        return '<a href="{{ route(\'craft.tenants.index\') }}" class="'.$this->navClass().'">{{ __(\'craft/pro.tenancy\') }}</a>';
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    /**
     * @param  array<string, string|null>  $data
     */
    protected function operation(string $path, string $stub, array $data = [], string $classification = FileOperation::GENERATED): FileOperation
    {
        return new FileOperation(
            path: $path,
            stub: $this->stubPath.'/'.$stub,
            data: $data,
            classification: $classification,
            module: null,
        );
    }

    protected function slug(ResolvedModule $module): string
    {
        return Str::snake(Str::pluralStudly($module->module));
    }

    /**
     * @param  array<string, ResolvedModule>  $modules
     */
    protected function permissionPrefixForSlug(string $slug, array $modules): string
    {
        foreach ($modules as $module) {
            if ($this->slug($module) === $slug) {
                return Str::snake($module->module);
            }
        }

        return Str::snake(Str::singular($slug));
    }

    protected function displayField(ResolvedModule $module): string
    {
        foreach ($module->fields as $field) {
            if (in_array($field->definition->type, ['string', 'text', 'email', 'url', 'phone', 'color'], true)) {
                return $field->definition->name;
            }
        }

        foreach ($module->fields as $field) {
            if ($field->definition->type === 'enum') {
                return $field->definition->name;
            }
        }

        return 'id';
    }

    /**
     * @return array<string, string>
     */
    protected function langData(string $locale): array
    {
        if ($locale === 'ar') {
            return [
                'notifications' => 'الإشعارات',
                'import_export' => 'استيراد وتصدير',
                'approvals' => 'طلبات الاعتماد',
                'audit' => 'تدقيق التغييرات',
                'tree' => 'الشجرة',
                'reports' => 'تقارير متقدمة',
                'tenancy' => 'المستأجرون',
                'common' => 'ملاحظات',
                'mark_read' => 'تعليم كمقروء',
                'mark_all_read' => 'تعليم الكل كمقروء',
                'unread' => 'غير مقروء',
                'read' => 'مقروء',
                'no_notifications' => 'لا توجد إشعارات.',
                'back' => 'رجوع',
                'status' => 'الحالة',
                'submit' => 'إرسال',
                'submit_for_approval' => 'إرسال للاعتماد',
                'approve' => 'اعتماد',
                'reject' => 'رفض',
                'pending' => 'قيد المراجعة',
                'approved' => 'معتمد',
                'rejected' => 'مرفوض',
                'draft' => 'مسودة',
                'notes' => 'ملاحظات',
                'submitted_by' => 'أرسله',
                'reviewed_by' => 'راجعه',
                'actions' => 'إجراءات',
                'preview' => 'معاينة',
                'import' => 'استيراد',
                'export' => 'تصدير',
                'template' => 'قالب',
                'mapping' => 'مطابقة الأعمدة',
                'upload' => 'رفع',
                'choose_file' => 'اختر ملف CSV',
                'rows' => 'الصفوف',
                'errors' => 'الأخطاء',
                'imported' => 'تم استيراد',
                'skipped' => 'تم تخطي',
                'download' => 'تنزيل',
                'cancel' => 'إلغاء',
                'save' => 'حفظ',
                'delete' => 'حذف',
                'confirm' => 'تأكيد',
                'tenant' => 'المستأجر',
                'name' => 'الاسم',
                'slug' => 'المعرّف',
                'switch' => 'تبديل',
                'current' => 'الحالي',
                'value' => 'القيمة',
                'count' => 'العدد',
                'sum' => 'المجموع',
                'avg' => 'المتوسط',
                'date_range' => 'النطاق الزمني',
                'from' => 'من',
                'to' => 'إلى',
                'group_by' => 'التجميع حسب',
                'aggregate' => 'الدالة',
                'no_data' => 'لا توجد بيانات.',
                'total' => 'الإجمالي',
                'changes' => 'التغييرات',
                'old' => 'قبل',
                'new' => 'بعد',
                'subject' => 'العنصر',
                'user' => 'المستخدم',
                'when' => 'التاريخ',
                'event' => 'الحدث',
                'diff' => 'فروقات',
                'filters' => 'عوامل التصفية',
                'apply' => 'تطبيق',
                'module' => 'الموديول',
                'record' => 'السجل',
                'record_id' => 'معرّف السجل',
                'up' => 'أعلى',
                'down' => 'أسفل',
                'parent' => 'الأب',
                'none' => 'بدون',
                'root' => 'الجذر',
                'children' => 'الأبناء',
                'move_up' => 'تحريك لأعلى',
                'move_down' => 'تحريك لأسفل',
                'created' => 'أُنشئ',
                'updated' => 'حُدّث',
                'deleted' => 'حُذف',
                'restored' => 'استُعيد',
                'system' => 'النظام',
                'empty' => 'لا توجد بيانات.',
                'title' => 'العنوان',
                'records' => 'السجلات',
                'mapping_hint' => 'طابق كل عمود في اللوحة مع عمود في الملف.',
                'csv_file' => 'ملف CSV',
                'columns' => 'الأعمدة',
                'target' => 'الهدف',
                'source' => 'المصدر',
                'preview_rows' => 'معاينة الصفوف',
                'import_report' => 'تقرير الاستيراد',
                'row' => 'الصف',
                'error' => 'خطأ',
                'notifications_subtitle' => 'كل الإشعارات الخاصة بحسابك.',
                'import_export_subtitle' => 'استيراد وتصدير بيانات الموديولات عبر CSV.',
                'approvals_subtitle' => 'دورة حياة المسودة والمراجعة والاعتماد.',
                'audit_subtitle' => 'استعرض سجل التغييرات مع فروقات قبل/بعد.',
                'tree_subtitle' => 'إدارة العناصر المتداخلة وترتيبها.',
                'reports_subtitle' => 'تقارير تجميع متقدمة مع نطاق زمني.',
                'tenancy_subtitle' => 'عزل بيانات كل مستأجر عبر مفتاح مشترك.',
                'all_read' => 'كل الإشعارات مقروءة.',
                'export_all' => 'تصدير الكل',
                'import_file' => 'استيراد ملف',
                'template_hint' => 'نزّل القالب لترى أسماء الأعمدة المتوقعة.',
                'rows_imported' => 'الصفوف المستوردة',
                'rows_failed' => 'الصفوف الفاشلة',
                'tenant_name' => 'اسم المستأجر',
                'tenant_slug' => 'معرّف المستأجر',
                'create_tenant' => 'إضافة مستأجر',
                'delete_tenant' => 'حذف المستأجر',
                'no_tenants' => 'لا يوجد مستأجرون.',
                'tree_empty' => 'لا توجد عناصر في هذه الشجرة.',
                'report_empty' => 'لا توجد تقارير متقدمة.',
                'all' => 'الكل',
                'not_found' => 'غير موجود.',
                'label' => 'التسمية',
                'submitted' => 'أُرسل السجل للاعتماد.',
                'flash_approved' => 'تم اعتماد السجل.',
                'flash_rejected' => 'تم رفض السجل.',
                'tree_moved' => 'تم تحديث ترتيب الشجرة.',
                'tenant_created' => 'تم إنشاء المستأجر.',
                'tenant_switched' => 'تم تبديل المستأجر.',
                'tenant_deleted' => 'تم حذف المستأجر.',
            ];
        }

        return [
            'notifications' => 'Notifications',
            'import_export' => 'Import / Export',
            'approvals' => 'Approvals',
            'audit' => 'Audit trail',
            'tree' => 'Tree',
            'reports' => 'Advanced reports',
            'tenancy' => 'Tenants',
            'common' => 'Common',
            'mark_read' => 'Mark as read',
            'mark_all_read' => 'Mark all as read',
            'unread' => 'Unread',
            'read' => 'Read',
            'no_notifications' => 'No notifications yet.',
            'back' => 'Back',
            'status' => 'Status',
            'submit' => 'Submit',
            'submit_for_approval' => 'Submit for approval',
            'approve' => 'Approve',
            'reject' => 'Reject',
            'pending' => 'Pending',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'draft' => 'Draft',
            'notes' => 'Notes',
            'submitted_by' => 'Submitted by',
            'reviewed_by' => 'Reviewed by',
            'actions' => 'Actions',
            'preview' => 'Preview',
            'import' => 'Import',
            'export' => 'Export',
            'template' => 'Template',
            'mapping' => 'Column mapping',
            'upload' => 'Upload',
            'choose_file' => 'Choose a CSV file',
            'rows' => 'Rows',
            'errors' => 'Errors',
            'imported' => 'Imported',
            'skipped' => 'Skipped',
            'download' => 'Download',
            'cancel' => 'Cancel',
            'save' => 'Save',
            'delete' => 'Delete',
            'confirm' => 'Confirm',
            'tenant' => 'Tenant',
            'name' => 'Name',
            'slug' => 'Slug',
            'switch' => 'Switch',
            'current' => 'Current',
            'value' => 'Value',
            'count' => 'Count',
            'sum' => 'Sum',
            'avg' => 'Average',
            'date_range' => 'Date range',
            'from' => 'From',
            'to' => 'To',
            'group_by' => 'Group by',
            'aggregate' => 'Aggregate',
            'no_data' => 'No data yet.',
            'total' => 'Total',
            'changes' => 'Changes',
            'old' => 'Before',
            'new' => 'After',
            'subject' => 'Subject',
            'user' => 'User',
            'when' => 'When',
            'event' => 'Event',
            'diff' => 'Diff',
            'filters' => 'Filters',
            'apply' => 'Apply',
            'module' => 'Module',
            'record' => 'Record',
            'record_id' => 'Record ID',
            'up' => 'Up',
            'down' => 'Down',
            'parent' => 'Parent',
            'none' => 'None',
            'root' => 'Root',
            'children' => 'Children',
            'move_up' => 'Move up',
            'move_down' => 'Move down',
            'created' => 'Created',
            'updated' => 'Updated',
            'deleted' => 'Deleted',
            'restored' => 'Restored',
            'system' => 'System',
            'empty' => 'Nothing here yet.',
            'title' => 'Title',
            'records' => 'Records',
            'mapping_hint' => 'Map each panel column to a column in the file.',
            'csv_file' => 'CSV file',
            'columns' => 'Columns',
            'target' => 'Target',
            'source' => 'Source',
            'preview_rows' => 'Preview rows',
            'import_report' => 'Import report',
            'row' => 'Row',
            'error' => 'Error',
            'notifications_subtitle' => 'Everything addressed to your account.',
            'import_export_subtitle' => 'Move module data in and out as CSV.',
            'approvals_subtitle' => 'Draft, review and approve records.',
            'audit_subtitle' => 'Inspect the activity log with before/after diffs.',
            'tree_subtitle' => 'Manage nested records and their order.',
            'reports_subtitle' => 'Aggregated reports with a date range.',
            'tenancy_subtitle' => 'Isolate each tenant with a shared key.',
            'all_read' => 'All notifications are read.',
            'export_all' => 'Export all',
            'import_file' => 'Import file',
            'template_hint' => 'Download the template to see the expected headers.',
            'rows_imported' => 'Rows imported',
            'rows_failed' => 'Rows failed',
            'tenant_name' => 'Tenant name',
            'tenant_slug' => 'Tenant slug',
            'create_tenant' => 'Add tenant',
            'delete_tenant' => 'Delete tenant',
            'no_tenants' => 'No tenants yet.',
            'tree_empty' => 'This tree is empty.',
            'report_empty' => 'No advanced reports configured.',
            'all' => 'All',
            'not_found' => 'Not found.',
            'label' => 'Label',
            'submitted' => 'Record submitted for approval.',
            'flash_approved' => 'Record approved.',
            'flash_rejected' => 'Record rejected.',
            'tree_moved' => 'Tree order updated.',
            'tenant_created' => 'Tenant created.',
            'tenant_switched' => 'Tenant switched.',
            'tenant_deleted' => 'Tenant deleted.',
        ];
    }
}
