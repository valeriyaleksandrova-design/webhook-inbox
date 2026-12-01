<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Webhook Inbox')</title>
    <style>
        :root {
            --bg: #f7f7f5; --card: #fff; --ink: #1c1c1a; --muted: #6b6b66; --line: #e4e4df;
            --accent: #f53003; --ok: #1a7f4b; --warn: #b26b00; --bad: #c0362c; --info: #2f5fd0;
        }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #121211; --card: #1c1c1a; --ink: #ededec; --muted: #9a9a94; --line: #2e2e2b; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; font: 14px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--ink); }
        header { padding: 16px 28px; border-bottom: 1px solid var(--line); display: flex; align-items: baseline; gap: 12px; }
        header a { color: inherit; text-decoration: none; font-weight: 600; font-size: 16px; }
        header span { color: var(--muted); }
        main { max-width: 1100px; margin: 0 auto; padding: 24px 28px 64px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 15px; margin: 28px 0 10px; }
        .muted { color: var(--muted); }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 10px; padding: 16px 18px; }
        .tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
        .tile .n { font-size: 26px; font-weight: 600; }
        .tile .l { color: var(--muted); font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
        th { color: var(--muted); font-weight: 500; font-size: 12px; }
        td a { color: var(--info); text-decoration: none; }
        code, pre { font: 12px/1.45 ui-monospace, SFMono-Regular, Menlo, monospace; }
        pre { background: var(--bg); border: 1px solid var(--line); border-radius: 8px; padding: 12px; overflow: auto; max-height: 420px; }
        .pill { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 12px; font-weight: 500; border: 1px solid currentColor; }
        .s-delivered { color: var(--ok); } .s-pending { color: var(--warn); } .s-failed { color: var(--bad); } .s-skipped { color: var(--muted); }
        .flash { background: var(--card); border-left: 3px solid var(--accent); padding: 10px 14px; margin-bottom: 18px; border-radius: 6px; }
        form.inline { display: inline; }
        button { font: inherit; padding: 6px 12px; border-radius: 6px; border: 1px solid var(--line); background: var(--card); color: var(--ink); cursor: pointer; }
        button.primary { background: var(--ink); color: var(--card); border-color: var(--ink); }
        label { display: block; font-size: 12px; color: var(--muted); margin: 10px 0 4px; }
        input { width: 100%; font: inherit; padding: 7px 9px; border: 1px solid var(--line); border-radius: 6px; background: var(--bg); color: var(--ink); }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; }
        .errors { color: var(--bad); }
    </style>
</head>
<body>
<header>
    <a href="{{ route('dashboard') }}">Webhook Inbox</a>
    <span>receive once · deliver reliably · see everything</span>
</header>
<main>
    @if (session('flash'))
        <div class="flash">{{ session('flash') }}</div>
    @endif
    @if ($errors->any())
        <div class="flash errors">{{ implode(' ', $errors->all()) }}</div>
    @endif
    @yield('content')
</main>
</body>
</html>
