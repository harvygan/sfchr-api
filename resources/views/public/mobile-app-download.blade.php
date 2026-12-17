<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Download SFCHR</title>
    <style>
        :root { color-scheme: light dark; --green: #187653; --ink: #17342a; --muted: #63786f; --page: #f2f7f3; --card: #fff; --line: #dce7df; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 28px 16px; background: var(--page); color: var(--ink); font: 16px/1.55 system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
        main { width: min(100%, 520px); }
        .brand { display: flex; align-items: center; gap: 12px; margin: 0 0 18px 8px; color: var(--ink); font-size: 1.15rem; font-weight: 750; letter-spacing: .02em; }
        .brand img { width: 46px; height: 46px; object-fit: contain; border-radius: 12px; background: #fff; }
        .card { padding: clamp(24px, 6vw, 40px); border: 1px solid var(--line); border-radius: 26px; background: var(--card); box-shadow: 0 18px 55px #153b2812; text-align: center; }
        .eyebrow { margin: 0 0 8px; color: var(--green); font-size: .78rem; font-weight: 750; letter-spacing: .13em; text-transform: uppercase; }
        h1 { margin: 0; font-size: clamp(1.8rem, 7vw, 2.4rem); line-height: 1.15; }
        .version { margin: 12px 0 6px; font-size: 1.12rem; font-weight: 700; }
        .size { margin: 0; color: var(--muted); }
        .download { display: flex; justify-content: center; align-items: center; width: 100%; min-height: 58px; margin-top: 28px; border: 0; border-radius: 999px; background: var(--green); color: #fff; font-size: 1.05rem; font-weight: 750; text-decoration: none; }
        .download:focus-visible { outline: 3px solid #83c8aa; outline-offset: 3px; }
        .steps { margin: 26px 0 0; padding: 18px 20px; border: 1px solid var(--line); border-radius: 18px; background: color-mix(in srgb, var(--page) 60%, var(--card)); text-align: left; }
        .steps h2 { margin: 0 0 8px; font-size: 1rem; }
        .steps ol { margin: 0; padding-left: 20px; color: var(--muted); }
        .steps li + li { margin-top: 5px; }
        .footer { margin: 18px 0 0; color: var(--muted); font-size: .82rem; text-align: center; }
        @media (prefers-color-scheme: dark) {
            :root { --ink: #e4f0e8; --muted: #a8b9ae; --page: #111b16; --card: #1b2921; --line: #33463a; }
            .brand img { background: #fff; }
            .card { box-shadow: 0 18px 55px #0005; }
        }
    </style>
</head>
<body>
<main>
    <div class="brand"><img src="{{ $logoUrl }}" alt="SFCHR logo"><span>SFCHR</span></div>
    <section class="card" aria-labelledby="downloadTitle">
        <p class="eyebrow">Official Android app</p>
        <h1 id="downloadTitle">Download SFCHR</h1>
        <p class="version">Version {{ $release->version_name }} <span aria-hidden="true">·</span> Build {{ $release->build_number }}</p>
        <p class="size">{{ number_format(((int) $release->apk_size) / 1048576, 1) }} MB</p>
        <a class="download" href="{{ $downloadRoute }}">Download App</a>
        <div class="steps">
            <h2>Install on Android</h2>
            <ol>
                <li>Open the downloaded SFCHR file.</li>
                <li>If asked, allow your browser to install apps.</li>
                <li>Tap Install, then open SFCHR.</li>
            </ol>
        </div>
    </section>
    <p class="footer">Download only the official SFCHR app from this page.</p>
</main>
</body>
</html>
