<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => __('Your next game')])
        <meta name="description" content="VolleyHub brings your volleyball group together. Create your account and get ready for your next game." />
    </head>
    <body class="bg-stone-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-white focus:p-4">{{ __('Skip to content') }}</a>
        <div class="mx-auto max-w-7xl px-6 sm:px-10 lg:px-14">
            <header class="flex min-h-24 items-center justify-between gap-4 border-b border-zinc-200 dark:border-zinc-800">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5 text-xl font-semibold tracking-tight" aria-label="VolleyHub home">
                    <x-app-logo-icon class="size-9 text-teal-800 dark:text-teal-300" />
                    <span>VolleyHub<span class="text-teal-700 dark:text-teal-300">.</span></span>
                </a>
                <nav aria-label="{{ __('Main navigation') }}" class="flex items-center gap-5 text-sm font-medium">
                    @auth
                        <flux:button variant="primary" :href="route('dashboard')" icon-trailing="arrow-up-right">{{ __('My dashboard') }}</flux:button>
                    @else
                        <a href="{{ route('login') }}" class="text-zinc-600 hover:text-teal-800 dark:text-zinc-300">{{ __('Log in') }}</a>
                        <flux:button variant="primary" :href="route('register')">{{ __('Get started') }}</flux:button>
                    @endauth
                </nav>
            </header>

            <main id="main" class="py-14 sm:py-20">
                <div class="grid items-center gap-14 lg:grid-cols-2 lg:gap-16">
                    <div>
                        <p class="mb-6 inline-flex items-center gap-2 rounded-full border border-teal-800/15 bg-teal-50 px-3 py-1.5 text-xs font-semibold tracking-wide text-teal-800 dark:bg-teal-950 dark:text-teal-200">
                            <span class="size-1.5 rounded-full bg-teal-700" aria-hidden="true"></span>
                            {{ __('FOR THE LOVE OF THE GAME') }}
                        </p>
                        <h1 class="max-w-xl text-5xl font-semibold leading-[1.08] tracking-[-0.05em] sm:text-6xl lg:text-7xl">
                            Your people.<br />Your court.<br /><span class="text-teal-800 dark:text-teal-300">Your next game.</span>
                        </h1>
                        <p class="mt-7 max-w-md text-lg leading-8 text-zinc-600 dark:text-zinc-400">
                            {{ __('Less back-and-forth. More volleyball. A home for your group, built around the time you spend on court.') }}
                        </p>
                        <div class="mt-9 flex flex-wrap items-center gap-4">
                            @auth
                                <flux:button variant="primary" :href="route('dashboard')" icon-trailing="arrow-right">{{ __('Go to dashboard') }}</flux:button>
                            @else
                                <flux:button variant="primary" :href="route('register')" icon-trailing="arrow-right">{{ __('Create your account') }}</flux:button>
                            @endauth
                            <a href="#getting-started" class="text-sm font-medium underline decoration-zinc-300 underline-offset-4 hover:text-teal-800 dark:hover:text-teal-300">{{ __('How to get started') }}</a>
                        </div>
                        <p class="mt-5 text-xs text-zinc-500">{{ __('A private space for your volleyball community.') }}</p>
                    </div>

                    <div class="relative overflow-hidden rounded-3xl bg-teal-900 px-8 pt-9 pb-8 text-white sm:px-10">
                        <div class="flex items-center justify-between text-xs font-medium tracking-widest text-teal-100">
                            <span>{{ __('SEE YOU ON COURT') }}</span>
                            <x-app-logo-icon class="size-7 text-teal-200" />
                        </div>
                        <svg viewBox="0 0 420 390" class="my-4 w-full" fill="none" aria-hidden="true">
                            <path d="m55 83 262-40 65 260-262 40z" fill="#b7d9cd" />
                            <path d="m70 96 237-36 58 232-237 36z" stroke="#fff" stroke-width="2" />
                            <path d="m99 212 237-36M89 173l237-36m-218 114 237-36" stroke="#fff" stroke-width="2" />
                            <path d="m91 215 251-39" stroke="#134e4a" stroke-width="4" />
                            <path d="m91 215-6-33m257-6-6-33" stroke="#fff" stroke-width="3" />
                            <path d="m86 187 250-38m-249 46 250-38m-248 46 250-38" stroke="#fff" stroke-opacity=".7" />
                            <circle cx="269" cy="263" r="33" fill="#f5f5f0" />
                            <path d="M269 230c-15 17-16 29 0 33m-32-8c20-7 30-4 32 8m-22 25c3-19 11-27 22-25m25 22c-21-2-27-11-25-22m25-22c-2 18-12 24-25 22m0 33c15-14 19-24 0-33" stroke="#0f766e" stroke-width="2" />
                        </svg>
                        <div class="flex items-end justify-between gap-6 border-t border-white/20 pt-6">
                            <p class="text-2xl font-medium leading-tight tracking-tight">{{ __('Good games start') }}<br />{{ __('with good people.') }}</p>
                            <span class="text-xs text-teal-100">VolleyHub / 01</span>
                        </div>
                    </div>
                </div>

                <section id="getting-started" aria-labelledby="getting-started-heading" class="mt-20 border-t border-zinc-200 pt-10 sm:mt-24 dark:border-zinc-800">
                    <h2 id="getting-started-heading" class="text-2xl font-semibold tracking-tight">{{ __('Make yourself at home.') }}</h2>
                    <p class="mt-2 text-zinc-600 dark:text-zinc-400">{{ __('We’re getting the group ready. Start with your account today.') }}</p>
                    <ol class="mt-8 grid gap-8 md:grid-cols-3">
                        @foreach ([['01', __('Create your account'), __('A name, an email, and you’re on your way. Keep your player details in one place.')], ['02', __('Verify your email'), __('Use the link in your verification email to secure your account and open your dashboard.')], ['03', __('Get ready to play'), __('Group access and session bookings are coming next. Your account will be ready when they arrive.')]] as [$number, $heading, $description])
                            <li class="flex gap-4">
                                <span class="pt-1 text-xs font-semibold text-teal-700 dark:text-teal-300">{{ $number }}</span>
                                <div><h3 class="font-medium">{{ $heading }}</h3><p class="mt-2 text-sm leading-6 text-zinc-600 dark:text-zinc-400">{{ $description }}</p></div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            </main>
            <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 py-6 text-xs text-zinc-500 dark:border-zinc-800">
                <span>© {{ now()->year }} VolleyHub</span>
                <span>{{ __('More time on court. Less time organising.') }}</span>
            </footer>
        </div>
        @fluxScripts
    </body>
</html>
