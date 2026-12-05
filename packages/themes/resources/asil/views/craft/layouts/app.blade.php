{{--
    Asil — CraftPanel default theme (MIT).
    This layout was published into YOUR app by `craft:install --theme=asil`.
    You may edit it freely; CraftPanel will never overwrite it unless you
    re-install a theme with --force.

    Theme Contract v2: every visual element carries a semantic `craft-*`
    class in addition to the Tailwind utilities. A different theme (Bootstrap,
    AdminLTE, Tabler…) can restyle the same generated views by targeting the
    hooks listed in THEMES.md instead of copying the stack templates.
--}}
<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    dir="{{ in_array(app()->getLocale(), ['ar', 'he', 'fa', 'ur'], true) ? 'rtl' : 'ltr' }}"
>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@hasSection('title')@yield('title') — @endif{{ config('app.name', 'Craft Panel') }}</title>

        @vite(['resources/css/craft.css', 'resources/js/craft.js'])
        <link rel="stylesheet" href="{{ asset('vendor/craft/fontawesome/css/all.min.css') }}">

        @includeIf('craft.partials.livewire-styles')
    </head>

    <body class="craft-app min-h-screen bg-gray-100 font-sans text-gray-900 antialiased">
        {{-- Backdrop shown while the mobile sidebar is open --}}
        <div
            data-craft-sidebar-backdrop
            class="craft-sidebar-backdrop fixed inset-0 z-30 bg-gray-900/40 lg:hidden"
        ></div>

        <div class="craft-shell flex min-h-screen">
            {{-- Sidebar --}}
            <aside
                id="craft-sidebar"
                data-craft-sidebar
                class="craft-sidebar fixed inset-y-0 start-0 z-40 flex w-64 transform flex-col border-e border-gray-200 bg-white transition-transform duration-200 lg:static lg:translate-x-0"
            >
                {{-- Brand --}}
                <div class="craft-sidebar-brand flex h-16 shrink-0 items-center gap-3 border-b border-gray-200 px-5">
                    <div class="craft-brand-mark flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-sm font-bold text-white">
                        {{ mb_substr(trim(config('app.name', 'Craft')), 0, 1) }}
                    </div>
                    <span class="craft-brand-name truncate text-sm font-semibold text-gray-900">
                        {{ __('craft/global.panel') }}
                    </span>
                </div>

                {{-- Module navigation (generated) --}}
                <nav class="craft-sidebar-nav flex-1 space-y-1 overflow-y-auto p-4">
                    @include('craft.navigation')
                </nav>

                {{-- User + logout --}}
                <div class="craft-sidebar-footer shrink-0 border-t border-gray-200 p-4">
                    <div class="flex min-w-0 items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="craft-user-name truncate text-sm font-medium text-gray-900">
                                {{ auth()->user()?->name }}
                            </p>
                            <p class="craft-user-email truncate text-xs text-gray-500">
                                {{ auth()->user()?->email }}
                            </p>
                        </div>

                        @if (auth()->user() && \Illuminate\Support\Facades\Route::has('logout'))
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf

                                <button
                                    type="submit"
                                    class="craft-btn craft-btn-secondary craft-btn-sm rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-gray-600 transition hover:bg-gray-50 hover:text-gray-900"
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
            <div class="craft-main flex min-w-0 flex-1 flex-col">
                {{-- Topbar --}}
                <header class="craft-topbar sticky top-0 z-20 flex h-16 items-center gap-4 border-b border-gray-200 bg-white/90 px-4 backdrop-blur sm:px-6 lg:px-8">
                    <button
                        type="button"
                        data-craft-sidebar-toggle
                        class="craft-icon-button rounded-lg p-2 text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 lg:hidden"
                        aria-controls="craft-sidebar"
                        aria-expanded="false"
                        aria-label="{{ __('craft/global.panel') }}"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                    </button>

                    <span class="craft-topbar-title truncate text-sm font-medium text-gray-500">
                        {{ __('craft/global.dashboard') }}
                    </span>

                    <span class="craft-locale ms-auto flex items-center gap-2 text-xs font-medium text-gray-400">
                        {{ strtoupper(app()->getLocale()) }}
                    </span>
                </header>

                {{-- Flash message --}}
                @if (session('craft.message'))
                    <div
                        data-craft-flash
                        role="status"
                        class="craft-flash craft-flash-success mx-auto mt-4 flex w-full max-w-3xl items-center justify-between gap-3 rounded-lg bg-emerald-600 px-4 py-3 text-sm font-medium text-white shadow-lg sm:mx-6 sm:w-auto lg:mx-8"
                    >
                        <span>{{ session('craft.message') }}</span>

                        <button
                            type="button"
                            data-craft-flash-close
                            class="craft-flash-close text-emerald-100 transition hover:text-white"
                            aria-label="×"
                        >
                            ✕
                        </button>
                    </div>
                @endif

                {{-- Page content --}}
                <main class="craft-content flex-1 p-4 sm:p-6 lg:p-8">
                    {{ $slot }}
                </main>
            </div>
        </div>

        @includeIf('craft.partials.livewire-scripts')
    </body>
</html>
