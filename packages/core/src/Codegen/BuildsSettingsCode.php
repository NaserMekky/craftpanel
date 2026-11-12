<?php

namespace CraftPanel\Codegen;

use CraftPanel\Definitions\SettingDefinition;
use CraftPanel\Plan\FileOperation;

/**
 * Project-level Settings code shared by the Blade and Livewire stacks: a
 * key/value table, a model, one admin page, a route file and translations.
 *
 * A stack using this trait must expose `$modules`, `$config`, `$renderer`
 * and `$stubPath`.
 */
trait BuildsSettingsCode
{
    /**
     * @return list<FileOperation>
     */
    protected function settingsOperations(): array
    {
        if ($this->config->settings === []) {
            return [];
        }

        return [
            new FileOperation(
                path: 'database/migrations/0000_00_00_000000_create_craft_settings_table.php',
                stub: 'setting-migration.stub',
                data: [],
                classification: FileOperation::GENERATED,
                module: null,
            ),
            new FileOperation(
                path: 'app/Models/Setting.php',
                stub: 'setting-model.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'app/Http/Controllers/SettingController.php',
                stub: 'setting-controller.stub',
                data: $this->settingControllerData(),
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'resources/views/craft/settings/index.blade.php',
                stub: 'setting-view.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'routes/craft/settings.php',
                stub: 'setting-route.stub',
                data: [],
                classification: FileOperation::GENERATED,
                module: null,
            ),
            new FileOperation(
                path: 'tests/Feature/Craft/SettingsTest.php',
                stub: 'setting-test.stub',
                data: $this->settingTestData(),
                classification: FileOperation::GENERATED,
                module: null,
            ),
            ...array_map(
                fn (string $locale): FileOperation => new FileOperation(
                    path: 'lang/'.$locale.'/craft/settings.php',
                    stub: 'lang-settings.stub',
                    data: $this->settingLangData($locale),
                    classification: FileOperation::GENERATED,
                    module: null,
                ),
                $this->config->locales,
            ),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function settingControllerData(): array
    {
        $definitions = [];

        foreach ($this->config->settings as $setting) {
            $labels = $setting->label;

            if (! isset($labels['en'])) {
                $labels['en'] = $setting->labelFor('en');
            }

            $definitions[] = [
                'key' => $setting->key,
                'type' => $setting->type,
                'default' => $setting->defaultValue(),
                'required' => $setting->required,
                'options' => $setting->options,
                'labels' => $labels,
            ];
        }

        return [
            'settingDefinitions' => var_export($definitions, true),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function settingTestData(): array
    {
        $lines = [];

        foreach ($this->config->settings as $setting) {
            $lines[] = '            '.var_export($setting->key, true).' => '.var_export($this->settingTestValue($setting), true).',';
        }

        $first = $this->config->settings[0] ?? null;

        return [
            'payloadLines' => implode("\n", $lines),
            'testKey' => var_export($first?->key ?? 'site_name', true),
            'testValue' => var_export($first !== null ? $this->settingTestValue($first) : 'CraftPanel test', true),
        ];
    }

    protected function settingTestValue(SettingDefinition $setting): string
    {
        return match ($setting->type) {
            'boolean' => '1',
            'integer' => is_numeric($setting->default) ? strval($setting->default) : '42',
            'decimal' => is_numeric($setting->default) ? strval($setting->default) : '42.5',
            'date' => '2026-01-01',
            'email' => 'admin@example.com',
            'url' => 'https://example.com',
            'color' => '#4f46e5',
            'select' => $setting->options[0] ?? '',
            default => $setting->default !== null && strval($setting->default) !== ''
                ? strval($setting->default)
                : 'CraftPanel test',
        };
    }

    /**
     * @return array<string, string>
     */
    protected function settingLangData(string $locale): array
    {
        return match ($locale) {
            'ar' => [
                'title' => 'الإعدادات',
                'subtitle' => 'إعدادات المشروع المحفوظة في قاعدة البيانات.',
                'save' => 'حفظ الإعدادات',
                'saved' => 'تم حفظ الإعدادات.',
                'empty' => 'لا توجد إعدادات معرّفة بعد — أضفها تحت project.settings في craft.yaml.',
                'enabled' => 'مفعّل',
            ],
            default => [
                'title' => 'Settings',
                'subtitle' => 'Project-level settings stored in the database.',
                'save' => 'Save settings',
                'saved' => 'Settings saved.',
                'empty' => 'No settings defined yet — add them under project.settings in craft.yaml.',
                'enabled' => 'Enabled',
            ],
        };
    }
}
