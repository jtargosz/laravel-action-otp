<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') | {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; --otp-fg: #18181b; --otp-muted: #52525b; --otp-bg: #f4f4f5; --otp-card: #fff; --otp-line: #d4d4d8; --otp-accent: #18181b; --otp-on-accent: #fff; --otp-error: #b91c1c; }
        @media (prefers-color-scheme: dark) { :root { --otp-fg: #f4f4f5; --otp-muted: #a1a1aa; --otp-bg: #09090b; --otp-card: #18181b; --otp-line: #3f3f46; --otp-accent: #f4f4f5; --otp-on-accent: #18181b; --otp-error: #f87171; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; background: var(--otp-bg); color: var(--otp-fg); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { width: 100%; max-width: 24rem; padding: 2rem; border: 1px solid var(--otp-line); border-radius: .75rem; background: var(--otp-card); }
        h1 { margin: 0 0 .5rem; font-size: 1.25rem; }
        p { margin: 0 0 1.25rem; color: var(--otp-muted); }
        label { display: block; margin-bottom: .375rem; font-weight: 600; }
        input { width: 100%; padding: .625rem .75rem; border: 1px solid var(--otp-line); border-radius: .5rem; background: transparent; color: inherit; font: inherit; font-size: 1.375rem; letter-spacing: .3em; text-align: center; }
        input:focus-visible, button:focus-visible { outline: 2px solid var(--otp-accent); outline-offset: 2px; }
        button { width: 100%; margin-top: 1rem; padding: .625rem 1rem; border: 1px solid var(--otp-accent); border-radius: .5rem; background: var(--otp-accent); color: var(--otp-on-accent); font: inherit; font-weight: 600; cursor: pointer; }
        button:disabled { opacity: .5; cursor: not-allowed; }
        .otp-secondary button { background: transparent; color: var(--otp-fg); border-color: var(--otp-line); }
        .otp-status { color: var(--otp-fg); }
        [role="alert"] { margin: .5rem 0 0; color: var(--otp-error); }
    </style>
</head>
<body>
<main>
    @yield('content')
</main>
</body>
</html>
