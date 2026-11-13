<?php

namespace CraftPanel\Codegen;

use CraftPanel\Plan\FileOperation;
use Illuminate\Support\Str;

/**
 * Project-level Impersonation code shared by the Blade and Livewire stacks:
 * a user picker, start/stop actions backed by the session, a banner partial
 * included by the generated navigation, translations and a feature test.
 *
 * A stack using this trait must expose `$modules`, `$config`, `$renderer`,
 * `$stubPath` and a stack instance with `name()`.
 */
trait BuildsImpersonationCode
{
    /**
     * @return list<FileOperation>
     */
    protected function impersonationOperations(): array
    {
        if (! $this->config->impersonation || ! in_array($this->stack->name(), ['livewire', 'blade'], true)) {
            return [];
        }

        return [
            new FileOperation(
                path: 'app/Http/Controllers/ImpersonationController.php',
                stub: 'impersonation-controller.stub',
                data: $this->impersonationControllerData(),
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'resources/views/craft/impersonation/index.blade.php',
                stub: 'impersonation-view.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'resources/views/craft/partials/impersonation.blade.php',
                stub: 'impersonation-banner.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'routes/craft/impersonation.php',
                stub: 'impersonation-route.stub',
                data: [],
                classification: FileOperation::GENERATED,
                module: null,
            ),
            new FileOperation(
                path: 'tests/Feature/Craft/ImpersonationTest.php',
                stub: 'impersonation-test.stub',
                data: $this->impersonationTestData(),
                classification: FileOperation::GENERATED,
                module: null,
            ),
            ...array_map(
                fn (string $locale): FileOperation => new FileOperation(
                    path: 'lang/'.$locale.'/craft/impersonation.php',
                    stub: 'lang-impersonation.stub',
                    data: $this->impersonationLangData($locale),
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
    protected function impersonationControllerData(): array
    {
        return [
            'homeRoute' => var_export($this->impersonationHomeRoute(), true),
        ];
    }

    protected function impersonationHomeRoute(): string
    {
        if ($this->modules === []) {
            return '';
        }

        $module = $this->modules[array_key_first($this->modules)];

        return 'craft.'.Str::snake(Str::pluralStudly($module->module)).'.index';
    }

    /**
     * @return array<string, string>
     */
    protected function impersonationTestData(): array
    {
        $home = $this->impersonationHomeRoute();

        return [
            'homeRedirect' => $home === '' ? "url('/')" : "route('{$home}')",
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function impersonationLangData(string $locale): array
    {
        return match ($locale) {
            'ar' => [
                'title' => 'انتحال الهوية',
                'subtitle' => 'ادخل بصفة مستخدم آخر لتقديم الدعم، ثم ارجع لحسابك بأمان.',
                'banner' => 'أنت تتصفح بصفة :name.',
                'stop' => 'إنهاء الانتحال',
                'impersonate' => 'انتحال',
                'empty' => 'لا يوجد مستخدمون آخرون.',
                'user' => 'المستخدم',
                'email' => 'البريد',
                'self' => 'لا يمكنك انتحال هويتك.',
                'already' => 'أنت بالفعل في جلسة انتحال هوية.',
                'started' => 'بدأت جلسة انتحال الهوية.',
                'stopped' => 'انتهت جلسة انتحال الهوية.',
            ],
            default => [
                'title' => 'Impersonation',
                'subtitle' => 'Sign in as another user to help them, then safely return to your account.',
                'banner' => 'You are browsing as :name.',
                'stop' => 'Stop impersonating',
                'impersonate' => 'Impersonate',
                'empty' => 'There are no other users.',
                'user' => 'User',
                'email' => 'Email',
                'self' => 'You cannot impersonate yourself.',
                'already' => 'You are already impersonating a user.',
                'started' => 'Impersonation started.',
                'stopped' => 'Impersonation stopped.',
            ],
        };
    }
}
