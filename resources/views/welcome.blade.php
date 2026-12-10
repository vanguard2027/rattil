<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    dir="{{ in_array(app()->getLocale(), ['ar', 'he', 'fa', 'ur']) ? 'rtl' : 'ltr' }}"
>
<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">

    <title>{{ config('app.name', 'رَتِّل') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=ibm-plex-sans:400,500,600|ibm-plex-sans-arabic:400,500,600" rel="stylesheet">

    <!-- Apply saved theme before first paint to avoid a flash -->
    <script>
        try {
            var t = localStorage.getItem('theme');
            if (t === 'light' || t === 'dark') document.documentElement.setAttribute('data-theme', t);
        } catch (e) {}
    </script>

    <style>
        :root {
            --bg: #f5f6f8;
            --surface: #ffffff;
            --surface-2: #f0f2f5;
            --ink: #111827;
            --muted: #5b6475;
            --line: #e1e5ec;
            --accent: #e8381f;
            --accent-ink: #ffffff;
            --accent-soft: #fdece9;
            --code-bg: #0f1623;
            --code-ink: #e6ebf3;
            --code-muted: #7d889c;
            --ok: #1a8d5f;
            --font: 'IBM Plex Sans', 'IBM Plex Sans Arabic', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif;
            --mono: ui-monospace, 'SF Mono', Menlo, Consolas, 'Liberation Mono', monospace;
            color-scheme: light;
        }

        :root[data-theme="dark"] {
            --bg: #0c1118;
            --surface: #141b25;
            --surface-2: #1a2330;
            --ink: #edf0f5;
            --muted: #9aa4b5;
            --line: #263143;
            --accent: #ff5a40;
            --accent-ink: #1a0a07;
            --accent-soft: #2b1814;
            --code-bg: #0a0f17;
            --code-ink: #e6ebf3;
            --code-muted: #6f7b90;
            --ok: #3ccf91;
            color-scheme: dark;
        }

        @media (prefers-color-scheme: dark) {
            :root:not([data-theme="light"]) {
                --bg: #0c1118;
                --surface: #141b25;
                --surface-2: #1a2330;
                --ink: #edf0f5;
                --muted: #9aa4b5;
                --line: #263143;
                --accent: #ff5a40;
                --accent-ink: #1a0a07;
                --accent-soft: #2b1814;
                --code-bg: #0a0f17;
                --code-ink: #e6ebf3;
                --code-muted: #6f7b90;
                --ok: #3ccf91;
                color-scheme: dark;
            }
        }

        *, *::before, *::after { box-sizing: border-box; }

        html { -webkit-text-size-adjust: 100%; }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background: var(--bg);
            color: var(--ink);
            font-family: var(--font);
            font-size: 1rem;
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
        }

        a { color: inherit; }

        :focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 3px;
            border-radius: 6px;
        }

        .skip {
            position: absolute;
            inset-inline-start: 1rem;
            top: -4rem;
            background: var(--ink);
            color: var(--bg);
            padding: .5rem .9rem;
            border-radius: 8px;
            z-index: 10;
            text-decoration: none;
        }
        .skip:focus { top: 1rem; }

        .wrap {
            width: 100%;
            max-width: 72rem;
            margin-inline: auto;
            padding-inline: clamp(1.25rem, 4vw, 2.5rem);
        }

        /* ---------- Top bar ---------- */
        .bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding-block: 1.25rem;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: .65rem;
            font-weight: 600;
            font-size: 1.05rem;
            text-decoration: none;
            letter-spacing: -.01em;
        }

        .brand-mark {
            width: 2rem;
            height: 2rem;
            border-radius: 9px;
            background: var(--accent);
            display: grid;
            place-items: center;
            flex: none;
        }
        .brand-mark svg { width: 1.1rem; height: 1.1rem; color: var(--accent-ink); }

        .nav { display: flex; align-items: center; gap: .5rem; }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .5rem;
            min-height: 2.5rem;
            padding: .5rem 1.1rem;
            border-radius: 9px;
            border: 1px solid transparent;
            font: inherit;
            font-size: .9375rem;
            font-weight: 500;
            line-height: 1.2;
            text-decoration: none;
            cursor: pointer;
            transition: background-color .15s, border-color .15s, color .15s;
        }
        .btn-primary { background: var(--accent); color: var(--accent-ink); }
        .btn-primary:hover { filter: brightness(.94); }
        .btn-ghost { background: transparent; color: var(--ink); }
        .btn-ghost:hover { background: var(--surface-2); }
        .btn-outline { background: var(--surface); color: var(--ink); border-color: var(--line); }
        .btn-outline:hover { border-color: var(--muted); }

        .icon-btn {
            width: 2.5rem;
            padding: 0;
            color: var(--muted);
            background: transparent;
            border: 1px solid transparent;
            border-radius: 9px;
            min-height: 2.5rem;
            display: inline-grid;
            place-items: center;
            cursor: pointer;
        }
        .icon-btn:hover { background: var(--surface-2); color: var(--ink); }
        .icon-btn svg { width: 1.15rem; height: 1.15rem; }
        .icon-sun { display: none; }
        :root[data-theme="dark"] .icon-moon { display: none; }
        :root[data-theme="dark"] .icon-sun { display: block; }
        @media (prefers-color-scheme: dark) {
            :root:not([data-theme="light"]) .icon-moon { display: none; }
            :root:not([data-theme="light"]) .icon-sun { display: block; }
        }

        /* ---------- Hero ---------- */
        main { flex: 1; }

        .hero {
            display: grid;
            gap: 2.5rem;
            padding-block: clamp(2rem, 7vw, 5rem) clamp(2.5rem, 6vw, 4.5rem);
            align-items: center;
        }

        @media (min-width: 60rem) {
            .hero { grid-template-columns: minmax(0, 1fr) minmax(0, 1.05fr); gap: 4rem; }
        }

        h1 {
            margin: 0 0 1rem;
            font-size: clamp(2.25rem, 5.2vw, 3.6rem);
            line-height: 1.08;
            font-weight: 600;
            letter-spacing: -.03em;
            text-wrap: balance;
        }

        .lead {
            margin: 0 0 2rem;
            max-width: 34rem;
            font-size: 1.125rem;
            color: var(--muted);
            text-wrap: pretty;
        }

        .actions { display: flex; flex-wrap: wrap; gap: .75rem; }
        .actions .btn { min-height: 2.9rem; padding-inline: 1.4rem; }

        /* ---------- Quick start console ---------- */
        .console {
            background: var(--code-bg);
            color: var(--code-ink);
            border-radius: 14px;
            border: 1px solid var(--line);
            overflow: hidden;
            box-shadow: 0 1px 2px rgba(15, 22, 35, .08), 0 18px 40px -22px rgba(15, 22, 35, .45);
        }

        .console-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: .85rem 1.1rem;
            border-bottom: 1px solid rgba(255, 255, 255, .08);
            font-size: .875rem;
            color: var(--code-muted);
        }
        .console-head strong { color: var(--code-ink); font-weight: 500; }

        .cmd-list { list-style: none; margin: 0; padding: 0; }

        .cmd {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: .25rem 1rem;
            padding: .9rem 1.1rem;
        }
        .cmd + .cmd { border-top: 1px solid rgba(255, 255, 255, .07); }

        .cmd-label {
            grid-column: 1 / -1;
            font-size: .8125rem;
            color: var(--code-muted);
        }

        .cmd code {
            direction: ltr;
            text-align: start;
            unicode-bidi: plaintext;
            font-family: var(--mono);
            font-size: .9rem;
            overflow-x: auto;
            white-space: nowrap;
            scrollbar-width: none;
        }
        .cmd code::-webkit-scrollbar { display: none; }
        .cmd code::before { content: '$ '; color: var(--code-muted); }

        .copy {
            font: inherit;
            font-size: .8125rem;
            font-weight: 500;
            color: var(--code-ink);
            background: rgba(255, 255, 255, .08);
            border: 1px solid transparent;
            border-radius: 7px;
            padding: .3rem .7rem;
            min-height: 2rem;
            cursor: pointer;
            transition: background-color .15s;
        }
        .copy:hover { background: rgba(255, 255, 255, .16); }
        .copy[data-state="done"] { background: var(--ok); color: #06150f; }
        .copy:focus-visible { outline-color: #fff; }

        /* ---------- Resources ---------- */
        .resources {
            padding-block: 0 clamp(2.5rem, 6vw, 4.5rem);
        }

        .resources h2 {
            margin: 0 0 1rem;
            font-size: 1.125rem;
            font-weight: 600;
            letter-spacing: -.01em;
        }

        .res-list {
            list-style: none;
            margin: 0;
            padding: 0;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 14px;
            overflow: hidden;
        }

        .res {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1.1rem 1.25rem;
            text-decoration: none;
            transition: background-color .15s;
        }
        .res:hover { background: var(--surface-2); }
        .res + .res, .res-list li + li .res { border-top: 1px solid var(--line); }

        .res-icon {
            flex: none;
            width: 2.5rem;
            height: 2.5rem;
            display: grid;
            place-items: center;
            border-radius: 10px;
            background: var(--accent-soft);
            color: var(--accent);
        }
        .res-icon svg { width: 1.25rem; height: 1.25rem; }

        .res-text { flex: 1; min-width: 0; }
        .res-title { display: block; font-weight: 500; }
        .res-desc { display: block; font-size: .9375rem; color: var(--muted); }

        .res-arrow { flex: none; color: var(--muted); width: 1.1rem; height: 1.1rem; }
        [dir="rtl"] .res-arrow { transform: scaleX(-1); }

        /* ---------- Footer ---------- */
        .foot {
            border-top: 1px solid var(--line);
            padding-block: 1.25rem;
            font-size: .875rem;
            color: var(--muted);
        }
        .foot .wrap {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: .75rem 1.5rem;
        }

        .env { display: flex; flex-wrap: wrap; gap: .5rem; margin: 0; padding: 0; list-style: none; }
        .env li {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            padding: .2rem .65rem;
            border: 1px solid var(--line);
            border-radius: 999px;
            background: var(--surface);
            font-size: .8125rem;
        }
        .env .dot { width: .5rem; height: .5rem; border-radius: 50%; background: var(--ok); }

        @media (max-width: 30rem) {
            .nav .btn-ghost { padding-inline: .75rem; }
            .actions .btn { flex: 1 1 100%; }
        }

        @media (prefers-reduced-motion: reduce) {
            * { transition: none !important; }
        }
    </style>
</head>
<body>
    <a class="skip" href="#main">Skip to content</a>

    <div class="wrap">
        <header class="bar">
            <a class="brand" href="{{ url('/') }}">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 7l6 5-6 5"/>
                        <path d="M13 17h7"/>
                    </svg>
                </span>
                <span>{{ config('app.name', 'Laravel') }}</span>
            </a>

            <nav class="nav" aria-label="Main">
                <button type="button" class="icon-btn" id="theme-toggle" aria-label="Toggle light and dark theme">
                    <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
                    <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>

                @if (Route::has('login'))
                    @auth
                        <a href="{{ url('/dashboard') }}" class="btn btn-outline">Dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-ghost">Log in</a>
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="btn btn-outline">Register</a>
                        @endif
                    @endauth
                @endif
            </nav>
        </header>
    </div>

    <main id="main">
        <div class="wrap">
            <section class="hero" aria-labelledby="hero-title">
                <div>
                    <h1 id="hero-title">Your app is up and running.</h1>
                    <p class="lead">
                        Everything is set up and ready to go. Sign in to continue, or run the commands
                        on the right to start building your first feature.
                    </p>

                    <div class="actions">
                        @if (Route::has('login'))
                            @auth
                                <a href="{{ url('/dashboard') }}" class="btn btn-primary">Go to dashboard</a>
                            @else
                                <a href="{{ route('login') }}" class="btn btn-primary">Log in</a>
                            @endauth
                        @endif
                        <a href="https://laravel.com/docs" target="_blank" rel="noopener" class="btn btn-outline">Read the documentation</a>
                    </div>
                </div>

                <div class="console" role="group" aria-label="Quick start commands">
                    <div class="console-head">
                        <strong>Quick start</strong>
                        <span>Run in your project folder</span>
                    </div>
                    <ul class="cmd-list">
                        <li class="cmd">
                            <span class="cmd-label">Start the server and asset watcher</span>
                            <code>composer run dev</code>
                            <button type="button" class="copy" data-copy="composer run dev">Copy</button>
                        </li>
                        <li class="cmd">
                            <span class="cmd-label">Create the database tables</span>
                            <code>php artisan migrate</code>
                            <button type="button" class="copy" data-copy="php artisan migrate">Copy</button>
                        </li>
                        <li class="cmd">
                            <span class="cmd-label">Add a model with its migration and controller</span>
                            <code>php artisan make:model Post -mc</code>
                            <button type="button" class="copy" data-copy="php artisan make:model Post -mc">Copy</button>
                        </li>
                        <li class="cmd">
                            <span class="cmd-label">Run the test suite</span>
                            <code>php artisan test</code>
                            <button type="button" class="copy" data-copy="php artisan test">Copy</button>
                        </li>
                    </ul>
                </div>
            </section>

            <section class="resources" aria-labelledby="res-title">
                <h2 id="res-title">Keep learning</h2>
                <ul class="res-list">
                    <li>
                        <a class="res" href="https://laravel.com/docs" target="_blank" rel="noopener">
                            <span class="res-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 21V5"/></svg>
                            </span>
                            <span class="res-text">
                                <span class="res-title">Documentation</span>
                                <span class="res-desc">Guides and reference for every part of the framework.</span>
                            </span>
                            <svg class="res-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>
                    </li>
                    <li>
                        <a class="res" href="https://laracasts.com" target="_blank" rel="noopener">
                            <span class="res-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M10 9.5v5l4.5-2.5z"/></svg>
                            </span>
                            <span class="res-text">
                                <span class="res-title">Laracasts</span>
                                <span class="res-desc">Video tutorials, from first steps to advanced topics.</span>
                            </span>
                            <svg class="res-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>
                    </li>
                    <li>
                        <a class="res" href="https://cloud.laravel.com" target="_blank" rel="noopener">
                            <span class="res-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 18a4 4 0 0 1-.6-7.96A6 6 0 0 1 18 9.5a4.25 4.25 0 0 1-.5 8.5z"/></svg>
                            </span>
                            <span class="res-text">
                                <span class="res-title">Laravel Cloud</span>
                                <span class="res-desc">Deploy your app when you are ready to go live.</span>
                            </span>
                            <svg class="res-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>
                    </li>
                </ul>
            </section>
        </div>
    </main>

    <footer class="foot">
        <div class="wrap">
            <span>&copy; {{ date('Y') }} {{ config('app.name', 'Laravel') }}</span>

            {{-- Environment details are shown only on local machines, never in production. --}}
            @if (app()->isLocal())
                <ul class="env" aria-label="Environment">
                    <li><span class="dot" aria-hidden="true"></span> Laravel {{ app()->version() }}</li>
                    <li>PHP {{ PHP_VERSION }}</li>
                    <li>{{ app()->environment() }}</li>
                </ul>
            @endif
        </div>
    </footer>

    <script>
        (function () {
            // Theme toggle
            var root = document.documentElement;
            var toggle = document.getElementById('theme-toggle');
            if (toggle) {
                toggle.addEventListener('click', function () {
                    var current = root.getAttribute('data-theme') ||
                        (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                    var next = current === 'dark' ? 'light' : 'dark';
                    root.setAttribute('data-theme', next);
                    try { localStorage.setItem('theme', next); } catch (e) {}
                });
            }

            // Copy-to-clipboard buttons
            function fallbackCopy(text) {
                var ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); } catch (e) {}
                document.body.removeChild(ta);
            }

            document.querySelectorAll('.copy').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var text = btn.getAttribute('data-copy');
                    var done = function () {
                        btn.textContent = 'Copied';
                        btn.setAttribute('data-state', 'done');
                        setTimeout(function () {
                            btn.textContent = 'Copy';
                            btn.removeAttribute('data-state');
                        }, 1600);
                    };
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(text).then(done, function () { fallbackCopy(text); done(); });
                    } else {
                        fallbackCopy(text);
                        done();
                    }
                });
            });
        })();
    </script>
</body>
</html>
