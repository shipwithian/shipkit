<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $status }} · {{ $app_name }}</title>
    <style>
        :root { color-scheme: light dark; --bg: #ffffff; --fg: #0a0a0a; --muted: #737373; --border: #e5e5e5; --button-bg: #171717; --button-fg: #fafafa; }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #0a0a0a; --fg: #fafafa; --muted: #a3a3a3; --border: #262626; --button-bg: #fafafa; --button-fg: #171717; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; background: var(--bg); color: var(--fg); font-family: ui-sans-serif, system-ui, -apple-system, sans-serif; }
        main { max-width: 28rem; width: 100%; text-align: center; }
        .status { margin: 0 0 8px; font-size: 14px; font-variant-numeric: tabular-nums; color: var(--muted); }
        h1 { margin: 0 0 8px; font-size: 20px; font-weight: 500; }
        p { margin: 0 0 24px; color: var(--muted); font-size: 14px; line-height: 1.5; }
        a { display: inline-block; padding: 8px 16px; border-radius: 6px; background: var(--button-bg); color: var(--button-fg); text-decoration: none; font-size: 14px; font-weight: 500; }
    </style>
</head>
<body>
    <main>
        <p class="status">{{ $status }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $description }}</p>
        <a href="{{ $home_url }}">{{ __('Back to :name', ['name' => $app_name]) }}</a>
    </main>
</body>
</html>
