{{-- WT preview only; no inherited prices, legal claims or external assets. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-wt-brand>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('WT Redovisning – svenskt ekonomisystem') }}</title>
    <meta name="description" content="{{ __('WT Redovisning förenar bokföring, fakturering och ekonomisk uppföljning i ett svenskt ekonomisystem.') }}">
    @include('partials.favicon')
    <style>
        :root {
            color-scheme: light;
            --ink: #122a46; --muted: #475569; --paper: #f5f7fa; --white: #fff;
            --navy: #163b68; --line: #d7e0eb; --panel: #102b49;
            --panel-ink: #fff; --panel-muted: #d3e2f4; --yellow: #f4c542;
            --focus: #1d5b9e;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                color-scheme: dark;
                --ink: #f3f6fa; --muted: #c3cfde; --paper: #0e1c2d;
                --white: #15263a; --navy: #a9cdf8; --line: #35475b;
                --panel: #163b68; --focus: #a9cdf8;
            }
        }
        * { box-sizing: border-box; }
        body { margin: 0; color: var(--ink); background: var(--paper); line-height: 1.6; }
        a { color: inherit; text-decoration-thickness: .075em; text-underline-offset: .25em; }
        a:focus-visible { outline: 3px solid var(--focus); outline-offset: 5px; border-radius: 4px; }
        .wrap { max-width: 1280px; margin-inline: auto; padding-inline: clamp(20px, 5vw, 72px); }
        .skip { position: absolute; top: -5rem; left: 16px; padding: 10px 18px; background: var(--white); z-index: 3; }
        .skip:focus { top: 10px; }
        .site-header { border-bottom: 1px solid var(--line); background: var(--white); }
        .header-inner { min-height: 88px; display: flex; align-items: center; justify-content: space-between; gap: 20px; }
        .brand { display: block; width: clamp(156px, 22vw, 244px); flex-shrink: 0; }
        .brand img { display: block; width: 100%; height: auto; }
        nav { display: flex; align-items: center; gap: clamp(16px, 3vw, 36px); }
        nav a { font-weight: 650; text-decoration: none; }
        nav a:hover { text-decoration: underline; }
        .button { display: inline-flex; min-height: 48px; align-items: center; justify-content: center; gap: 8px; padding: 10px 24px; border-radius: 8px; background: #163b68; color: #fff; font-weight: 700; text-decoration: none; }
        .button:hover { background: #214f83; text-decoration: none; }
        @media (prefers-color-scheme: dark) { .button { border: 1px solid #a9cdf8; } }
        .hero { display: grid; grid-template-columns: minmax(0, 1.14fr) minmax(0, .86fr); gap: clamp(30px, 6vw, 90px); align-items: center; padding-block: clamp(52px, 9vw, 118px); }
        h1 { font-size: clamp(40px, 5.4vw, 76px); line-height: 1.03; letter-spacing: -.05em; margin: 15px 0 24px; text-wrap: balance; }
        .eyebrow { margin: 0; color: var(--navy); font-size: .95rem; font-weight: 700; }
        .lead { max-width: 39rem; color: var(--muted); font-size: clamp(17px, 1.5vw, 20px); margin: 0 0 30px; }
        .actions { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; }
        .actions a:not(.button) { font-weight: 650; }
        .preview-note { margin: 22px 0 0; color: var(--muted); font-size: .875rem; }
        .feature-panel { padding: clamp(28px, 4vw, 48px); border-radius: 20px; background: var(--panel); color: var(--panel-ink); box-shadow: 0 20px 46px #0e1c2d1a; }
        .feature-panel h2 { font-size: clamp(24px, 2.7vw, 34px); font-weight: 700; letter-spacing: -.03em; line-height: 1.2; margin: 0 0 24px; }
        .feature-panel h2::after { display: block; content: ""; height: 3px; width: 54px; margin-top: 20px; background: var(--yellow); }
        .feature-panel dl { margin: 0; }
        .feature-panel dl > div { padding: 20px 0; border-top: 1px solid #ffffff32; }
        .feature-panel dl > div:last-child { padding-bottom: 0; }
        .feature-panel dt { font-weight: 700; font-size: 1.125rem; }
        .feature-panel dd { margin: 5px 0 0; color: var(--panel-muted); font-size: .95rem; }
        .footer { border-top: 1px solid var(--line); padding-block: 28px; color: var(--muted); font-size: .9rem; }
        .footer-inner { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
        .footer p { margin: 0; }
        @media (max-width: 800px) {
            .hero { grid-template-columns: 1fr; align-items: start; }
            .header-inner { min-height: 76px; }
        }
        @media (max-width: 440px) {
            .header-inner { gap: 12px; }
            .nav-features { display: none; }
            nav { gap: 0; }
            .button { padding-inline: 16px; }
            .hero { padding-block: 44px; }
            .feature-panel { border-radius: 14px; }
        }
    </style>
</head>
<body>
<a class="skip" href="#main">{{ __('Gå till innehållet') }}</a>
<header class="site-header">
    <div class="wrap header-inner">
        <a class="brand" href="{{ route('start') }}" aria-label="WT Redovisning">
            <picture>
                <source media="(prefers-color-scheme: dark)" srcset="{{ asset('brand/wt-redovisning-light.svg') }}">
                <img src="{{ asset('brand/wt-redovisning.svg') }}" alt="WT Redovisning" width="600" height="100">
            </picture>
        </a>
        <nav>
            <a class="nav-features" href="#funktioner">{{ __('Funktioner') }}</a>
            <a class="button" href="{{ route('login') }}">{{ __('Logga in') }}</a>
        </nav>
    </div>
</header>
<main id="main" class="wrap hero">
    <section aria-labelledby="headline">
        <p class="eyebrow">{{ __('Företagsekonomi, samlad på ett ställe.') }}</p>
        <h1 id="headline">{{ __('Mer ordning. Bättre överblick.') }}</h1>
        <p class="lead">{{ __('WT Redovisning förenar bokföring, fakturering och ekonomisk uppföljning i ett svenskt ekonomisystem.') }}</p>
        <div class="actions">
            <a class="button" href="{{ route('login') }}">{{ __('Logga in') }}</a>
            <a href="#funktioner">{{ __('Utforska funktionerna') }}</a>
        </div>
        <p class="preview-note">{{ __('Under utveckling – ännu inte öppet för nya kunder.') }}</p>
    </section>
    <section id="funktioner" class="feature-panel" aria-labelledby="feature-heading">
        <h2 id="feature-heading">{{ __('Från affärshändelse till bokslut') }}</h2>
        <dl>
            <div>
                <dt>{{ __('Bokföring') }}</dt>
                <dd>{{ __('Verifikationer, kontoplan och SIE-import i ett sammanhängande arbetsflöde.') }}</dd>
            </div>
            <div>
                <dt>{{ __('Fakturering') }}</dt>
                <dd>{{ __('Kund- och leverantörsfakturor med överblick över betalningar.') }}</dd>
            </div>
            <div>
                <dt>{{ __('Bokslut och rapporter') }}</dt>
                <dd>{{ __('Rapporter, moms och underlag för årsredovisningen.') }}</dd>
            </div>
        </dl>
    </section>
</main>
<footer class="footer">
    <div class="wrap footer-inner">
        <p>{{ __('En utveckling av det öppna källkodsprojektet NONOX, under AGPL-3.0.') }}</p>
        <a href="https://github.com/tarekkasim/WT-Redovisning">{{ __('Källkod') }}</a>
    </div>
</footer>
</body>
</html>
