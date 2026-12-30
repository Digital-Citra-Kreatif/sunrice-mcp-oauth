<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <style nonce="{{ $nonce }}">
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; background: #f8fafc; color: #0f172a; font: 1rem/1.5 system-ui, sans-serif; }
        main { width: 100%; max-width: 27rem; background: #fff; border: 1px solid #e2e8f0; border-radius: .875rem; padding: 1.75rem; }
        h1 { margin: 0 0 1rem; font-size: 1.25rem; line-height: 1.3; }
        p, ul { margin: 0 0 1rem; }
        ul { padding-left: 1.2rem; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: .375rem 1rem; margin: 0 0 1.25rem; font-size: .9375rem; }
        dt, small { color: #475569; }
        dd { margin: 0; text-align: right; overflow-wrap: anywhere; }
        label { display: flex; gap: .625rem; align-items: baseline; margin-bottom: 1.25rem; }
        .buttons { display: flex; gap: .75rem; }
        button { flex: 1; padding: .7rem 1rem; border-radius: .5rem; border: 1px solid #cbd5e1; background: #fff; color: inherit; font: inherit; font-weight: 500; cursor: pointer; }
        button.primary { background: #0f172a; border-color: #0f172a; color: #fff; }
        button:focus-visible, input:focus-visible { outline: 2px solid #2563eb; outline-offset: 2px; }
        .refusal { padding: .75rem 1rem; border-radius: .5rem; background: #fef2f2; color: #991b1b; }
        small { display: block; margin-top: 1rem; }
    </style>
</head>
<body>
    <main>@yield('content')</main>
</body>
</html>
