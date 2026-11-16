<?php

namespace CraftPanel\Pro;

use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use Illuminate\Support\Str;

/**
 * Normalised `project.pro` configuration.
 *
 * The free core stores the raw `project` mapping on ProjectConfig, so PRO can
 * add features without teaching the open-source engine about them.
 */
final class ProConfig
{
    /**
     * @param  list<string>  $importExportModules
     * @param  list<string>  $approvalModules
     * @param  list<string>  $treeModules
     * @param  list<array<string, mixed>>  $advancedReports
     * @param  array<string, mixed>  $tenancy
     */
    public function __construct(
        public readonly bool $enabled,
        public readonly array $tenancy,
        public readonly array $importExportModules,
        public readonly array $approvalModules,
        public readonly bool $auditUi,
        public readonly bool $notifications,
        public readonly array $treeModules,
        public readonly array $advancedReports,
        public readonly bool $activityLog = false,
    ) {}

    public static function fromProject(ProjectConfig $config): self
    {
        $pro = $config->raw['pro'] ?? [];

        if (! is_array($pro) || $pro === []) {
            return self::disabled();
        }

        $tenancy = self::feature($pro['tenancy'] ?? false);
        $auditUi = self::feature($pro['audit_ui'] ?? false);
        $notifications = self::feature($pro['notifications'] ?? false);

        return new self(
            enabled: true,
            tenancy: $tenancy === false ? [] : self::normaliseTenancy($tenancy),
            importExportModules: self::modules($pro['import_export'] ?? []),
            approvalModules: self::modules($pro['approvals'] ?? []),
            auditUi: $auditUi !== false,
            notifications: $notifications !== false,
            treeModules: self::modules($pro['tree'] ?? []),
            advancedReports: self::reports($pro['advanced_reports'] ?? []),
            activityLog: $config->activityLog,
        );
    }

    public static function disabled(): self
    {
        return new self(
            enabled: false,
            tenancy: [],
            importExportModules: [],
            approvalModules: [],
            auditUi: false,
            notifications: false,
            treeModules: [],
            advancedReports: [],
            activityLog: false,
        );
    }

    public function hasTenancy(): bool
    {
        return $this->tenancy !== [];
    }

    public function hasAnything(): bool
    {
        return $this->enabled && (
            $this->hasTenancy()
            || $this->importExportModules !== []
            || $this->approvalModules !== []
            || $this->auditUi
            || $this->notifications
            || $this->treeModules !== []
            || $this->advancedReports !== []
        );
    }

    /**
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<string>
     */
    public function validate(array $modules): array
    {
        if (! $this->enabled) {
            return [];
        }

        $errors = [];

        foreach ([
            'import_export' => $this->importExportModules,
            'approvals' => $this->approvalModules,
            'tree' => $this->treeModules,
        ] as $feature => $names) {
            foreach ($names as $name) {
                if (! isset($modules[$name])) {
                    $errors[] = "project.pro.{$feature} references unknown module [{$name}].";
                }
            }
        }

        foreach ($this->advancedReports as $index => $report) {
            $module = Str::studly(strval($report['module'] ?? ''));

            if ($module === '' || ! isset($modules[$module])) {
                $errors[] = "project.pro.advanced_reports.{$index} references unknown module [{$module}].";
            }

            if (! in_array(strval($report['type'] ?? 'bar'), ['bar', 'line', 'donut', 'table'], true)) {
                $errors[] = "project.pro.advanced_reports.{$index}.type must be bar, line, donut or table.";
            }

            if (in_array(strval($report['aggregate'] ?? 'count'), ['sum', 'avg'], true) && ! isset($report['column'])) {
                $errors[] = "project.pro.advanced_reports.{$index}.column is required for sum/avg aggregates.";
            }
        }

        if ($this->auditUi && ! $this->activityLog) {
            $errors[] = 'project.pro.audit_ui requires project.activity_log: true.';
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $tenancy
     * @return array<string, mixed>
     */
    protected static function normaliseTenancy(array $tenancy): array
    {
        return [
            'model' => Str::studly(strval($tenancy['model'] ?? 'Tenant')),
            'foreign_key' => Str::snake(strval($tenancy['foreign_key'] ?? 'tenant_id')),
            'slug_column' => Str::snake(strval($tenancy['slug_column'] ?? 'slug')),
            'name_column' => Str::snake(strval($tenancy['name_column'] ?? 'name')),
        ];
    }

    /**
     * @return list<string>
     */
    protected static function modules(mixed $value): array
    {
        if (is_string($value)) {
            $value = [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        if (isset($value['modules']) && is_array($value['modules'])) {
            $value = $value['modules'];
        }

        if (isset($value['module'])) {
            $value = [$value['module']];
        }

        $names = [];

        foreach ($value as $name) {
            if (is_array($name)) {
                $name = $name['module'] ?? null;
            }

            if (is_string($name) && trim($name) !== '') {
                $names[] = Str::studly($name);
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected static function reports(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        if (isset($value['reports']) && is_array($value['reports'])) {
            $value = $value['reports'];
        }

        if (isset($value['name'])) {
            $value = [$value];
        }

        $reports = [];

        foreach ($value as $report) {
            if (! is_array($report) || ! isset($report['module'])) {
                continue;
            }

            $reports[] = [
                'name' => Str::snake(strval($report['name'] ?? $report['module'])),
                'module' => Str::studly(strval($report['module'])),
                'type' => strval($report['type'] ?? 'bar'),
                'date_column' => isset($report['date_column']) ? Str::snake(strval($report['date_column'])) : null,
                'group_by' => isset($report['group_by']) ? Str::snake(strval($report['group_by'])) : null,
                'column' => isset($report['column']) ? Str::snake(strval($report['column'])) : null,
                'aggregate' => strval($report['aggregate'] ?? 'count'),
                'label' => is_array($report['label'] ?? null) ? $report['label'] : [],
            ];
        }

        return $reports;
    }

    /**
     * @return array<string, mixed>|false
     */
    protected static function feature(mixed $value): array|false
    {
        if ($value === true) {
            return [];
        }

        if (is_array($value)) {
            return filter_var($value['enabled'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true
                ? $value
                : false;
        }

        return false;
    }
}
