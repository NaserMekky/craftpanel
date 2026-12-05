{{--
    AdminLTE 4 — CraftPanel Bootstrap theme (MIT).
    This layout was published into YOUR app by
    `craft:install --theme=adminlte4`. You may edit it freely; CraftPanel
    will never overwrite it unless you re-install a theme with --force.

    Theme Contract v2: every visual element keeps the semantic `craft-*`
    hooks, so the same generated views work here and under Asil. AdminLTE 4
    and Bootstrap 5 are MIT-licensed; their CSS lives in
    public/vendor/craft/adminlte4/.
--}}
@php
    $isRtl = in_array(app()->getLocale(), ['ar', 'he', 'fa', 'ur'], true);
    $adminlte = $isRtl ? 'adminlte.rtl.min.css' : 'adminlte.min.css';
    $user = auth()->user();
    $initials = $user ? mb_strtoupper(mb_substr(trim($user->name ?? 'C'), 0, 2)) : '';
@endphp
<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    dir="{{ $isRtl ? 'rtl' : 'ltr' }}"
>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@hasSection('title')@yield('title') — @endif{{ config('app.name', 'Craft Panel') }}</title>

        {{-- AdminLTE 4 (Bootstrap 5 + AdminLTE), published with the theme. --}}
        <link rel="stylesheet" href="{{ asset('vendor/craft/adminlte4/css/'.$adminlte) }}">
        <link rel="stylesheet" href="{{ asset('vendor/craft/fontawesome/css/all.min.css') }}">

        @vite(['resources/css/craft.css', 'resources/js/craft.js'])

        @includeIf('craft.partials.livewire-styles')
    </head>

    <body class="craft-app layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
        <div class="app-wrapper craft-shell">
            {{-- Mobile overlay (AdminLTE toggles it via body.sidebar-open) --}}
            <div
                class="sidebar-overlay craft-sidebar-backdrop"
                data-craft-sidebar-backdrop
            ></div>

            {{-- Sidebar --}}
            <aside
                id="craft-sidebar"
                class="app-sidebar craft-sidebar bg-body-secondary shadow"
                data-craft-sidebar
                data-bs-theme="dark"
            >
                {{-- Brand --}}
                <div class="sidebar-brand craft-sidebar-brand">
                    <a href="{{ url('/') }}" class="brand-link">
                        <span class="craft-brand-mark brand-image">
                            {{ mb_substr(trim(config('app.name', 'Craft')), 0, 1) }}
                        </span>
                        <span class="craft-brand-name brand-text fw-semibold">
                            {{ __('craft/global.panel') }}
                        </span>
                    </a>
                </div>

                {{-- Generated module navigation --}}
                <div class="sidebar-wrapper">
                    <nav class="mt-2 craft-sidebar-nav" aria-label="{{ __('craft/global.panel') }}">
                        @include('craft.navigation')
                    </nav>
                </div>

                {{-- User + logout --}}
                <div class="craft-sidebar-footer border-top p-3">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center gap-2 craft-min-0">
                            <span class="craft-avatar rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center">
                                {{ $initials }}
                            </span>
                            <div class="craft-min-0">
                                <p class="craft-user-name text-truncate mb-0 small fw-semibold">
                                    {{ $user?->name }}
                                </p>
                                <p class="craft-user-email text-truncate mb-0 text-body-secondary small">
                                    {{ $user?->email }}
                                </p>
                            </div>
                        </div>

                        @if ($user && \Illuminate\Support\Facades\Route::has('logout'))
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf

                                <button
                                    type="submit"
                                    class="craft-btn craft-btn-secondary craft-btn-sm"
                                    title="{{ __('craft/global.logout') }}"
                                >
                                    {{ __('craft/global.logout') }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </aside>

            {{-- Main column --}}
            <main class="app-main craft-main">
                {{-- Topbar --}}
                <header class="app-header navbar craft-topbar bg-body border-bottom px-3">
                    <button
                        type="button"
                        data-craft-sidebar-toggle
                        class="craft-icon-button btn btn-link nav-link"
                        aria-controls="craft-sidebar"
                        aria-expanded="false"
                        aria-label="{{ __('craft/global.panel') }}"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                    </button>

                    <span class="craft-topbar-title navbar-text ms-2 mb-0">
                        {{ __('craft/global.dashboard') }}
                    </span>

                    <span class="craft-locale badge text-bg-secondary ms-auto">
                        {{ strtoupper(app()->getLocale()) }}
                    </span>
                </header>

                <div class="app-content craft-content">
                    <div class="container-fluid py-3">
                        {{-- Flash message --}}
                        @if (session('craft.message'))
                            <div
                                data-craft-flash
                                role="status"
                                class="craft-flash craft-flash-success alert alert-success d-flex align-items-center justify-content-between gap-2"
                            >
                                <span>{{ session('craft.message') }}</span>

                                <button
                                    type="button"
                                    data-craft-flash-close
                                    class="craft-flash-close btn-close"
                                    aria-label="×"
                                ></button>
                            </div>
                        @endif

                        {{ $slot }}
                    </div>
                </div>

                <footer class="app-footer craft-footer border-top px-3 py-2 text-body-secondary small">
                    <span>{{ config('app.name', 'Craft Panel') }}</span>
                    <span class="ms-auto">{{ strtoupper(app()->getLocale()) }}</span>
                </footer>
            </main>
        </div>

        @includeIf('craft.partials.livewire-scripts')
    </body>
</html>
