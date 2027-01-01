<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f6b4a">
    <title>Pikit — Reliable Goods Delivery, From Pickup to Drop-off</title>
    <link rel="icon" href="/pikit-mark.svg" type="image/svg+xml">
    <style>
        :root {
            --ink: #0f172a;
            --ink-soft: #334155;
            --muted: #475569;
            --subtle: #64748b;
            --brand: #0f6b4a;
            --brand-dark: #0a4d35;
            --brand-bright: #16a34a;
            --soft: #ecfdf5;
            --soft-border: #bbf7d0;
            --line: #e2e8f0;
            --surface: #ffffff;
            --bg: #f8fafc;
            --shadow-sm: 0 1px 2px rgba(15, 23, 42, 0.05);
            --shadow-md: 0 12px 32px -12px rgba(15, 23, 42, 0.14);
            --shadow-lg: 0 24px 60px -20px rgba(15, 107, 74, 0.22);
        }

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            font-family: 'Inter', 'Plus Jakarta Sans', 'Segoe UI', system-ui, -apple-system, sans-serif;
            color: var(--ink);
            background-color: var(--surface);
            line-height: 1.55;
            -webkit-font-smoothing: antialiased;
        }

        a {
            color: inherit;
        }

        .container {
            width: 100%;
            max-width: 1140px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Sticky frosted header */
        .topbar {
            position: sticky;
            top: 0;
            z-index: 40;
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--line);
        }

        .topbar-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            height: 68px;
        }

        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .brand-mark {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            flex-shrink: 0;
        }

        .brand-name {
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--ink);
        }

        .version-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 10px;
            border-radius: 999px;
            background: var(--soft);
            border: 1px solid var(--soft-border);
            color: var(--brand-dark);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.01em;
        }

        .nav-links {
            display: none;
            align-items: center;
            gap: 28px;
        }

        .nav-links a {
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            color: var(--muted);
            transition: color 0.15s ease;
        }

        .nav-links a:hover {
            color: var(--brand);
        }

        .topbar-cta {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 16px;
            border-radius: 10px;
            border: 1px solid var(--line);
            background: var(--surface);
            font-size: 14px;
            font-weight: 600;
            color: var(--ink);
            text-decoration: none;
            box-shadow: var(--shadow-sm);
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }

        .topbar-cta:hover {
            border-color: #cbd5e1;
            background: var(--bg);
        }

        /* Hero section */
        .hero-section {
            position: relative;
            overflow: hidden;
            padding: 40px 0 48px;
            background:
                radial-gradient(640px 360px at 82% 8%, rgba(15, 107, 74, 0.12), transparent 70%),
                radial-gradient(520px 320px at 10% 15%, rgba(22, 163, 74, 0.07), transparent 70%),
                linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            border-bottom: 1px solid var(--line);
        }

        .hero-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 36px;
            align-items: center;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            border-radius: 999px;
            background: var(--soft);
            border: 1px solid var(--soft-border);
            color: var(--brand-dark);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.03em;
            text-transform: uppercase;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            background: var(--brand-bright);
            box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.22);
        }

        .hero-title {
            margin: 18px 0 14px;
            font-size: clamp(32px, 5vw, 50px);
            font-weight: 850;
            line-height: 1.08;
            letter-spacing: -0.035em;
            color: var(--ink);
        }

        .hero-title span {
            color: var(--brand);
        }

        .hero-lead {
            margin: 0 0 24px;
            max-width: 54ch;
            font-size: 17px;
            color: var(--muted);
        }

        .cta-stack {
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-width: 540px;
        }

        .download-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            align-items: stretch;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            min-height: 50px;
            padding: 13px 22px;
            border-radius: 14px;
            font-family: inherit;
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            transition: transform 0.14s ease, box-shadow 0.14s ease, background-color 0.14s ease, border-color 0.14s ease;
        }

        .btn svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
        }

        .btn-download-tile {
            width: 100%;
            min-height: 60px;
            padding: 11px 12px;
            gap: 9px;
            justify-content: flex-start;
            text-align: left;
            line-height: 1.25;
        }

        .btn-tile-copy {
            display: flex;
            flex-direction: column;
            gap: 2px;
            min-width: 0;
        }

        .btn-tile-label {
            font-size: 13px;
            font-weight: 750;
            line-height: 1.25;
        }

        .btn-tile-meta {
            font-size: 11px;
            font-weight: 600;
            opacity: 0.85;
        }

        .btn-disabled {
            background: #f1f5f9;
            color: #94a3b8;
            border: 1px dashed #cbd5e1;
            cursor: not-allowed;
            box-shadow: none;
            pointer-events: none;
        }

        .btn-primary {
            background: var(--brand);
            color: #ffffff;
            box-shadow: 0 10px 24px -8px rgba(15, 107, 74, 0.55);
        }

        .btn-primary:hover {
            background: var(--brand-dark);
            transform: translateY(-1px);
        }

        .btn-secondary {
            background: var(--surface);
            color: var(--ink);
            border: 1px solid var(--line);
            box-shadow: var(--shadow-sm);
        }

        .btn-secondary:hover {
            border-color: #cbd5e1;
            background: var(--bg);
        }

        .release-strip {
            margin-top: 18px;
            padding: 12px 14px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.85);
            border: 1px solid var(--line);
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .release-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 600;
            color: var(--ink-soft);
        }

        .meta-sep {
            color: #cbd5e1;
        }

        .release-note {
            margin: 0;
            font-size: 12.5px;
            color: var(--subtle);
        }

        /* Right-column preview card */
        .preview-stage {
            display: flex;
            justify-content: center;
        }

        .phone-card {
            width: 100%;
            max-width: 400px;
            border-radius: 26px;
            padding: 10px;
            background: linear-gradient(145deg, #0f172a 0%, #1e293b 100%);
            box-shadow: var(--shadow-lg);
        }

        .phone-screen {
            border-radius: 18px;
            background: var(--bg);
            padding: 18px;
            border: 1px solid rgba(255, 255, 255, 0.08);
        }

        .screen-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 14px;
        }

        .tracking-id {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .tracking-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--subtle);
        }

        .tracking-code {
            font-size: 16px;
            font-weight: 800;
            color: var(--ink);
            letter-spacing: -0.02em;
        }

        .transit-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 11px;
            border-radius: 999px;
            background: var(--soft);
            border: 1px solid var(--soft-border);
            color: var(--brand-dark);
            font-size: 12px;
            font-weight: 700;
        }

        .route-card {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 16px;
            padding: 14px;
            box-shadow: var(--shadow-sm);
        }

        .route-stop {
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }

        .stop-dot {
            width: 11px;
            height: 11px;
            border-radius: 999px;
            margin-top: 5px;
            flex-shrink: 0;
        }

        .stop-dot.pickup {
            background: var(--brand);
            box-shadow: 0 0 0 4px rgba(15, 107, 74, 0.14);
        }

        .stop-dot.dropoff {
            background: #0f172a;
            box-shadow: 0 0 0 4px rgba(15, 23, 42, 0.1);
        }

        .route-connector {
            width: 2px;
            height: 18px;
            margin: 3px 0 3px 4.5px;
            background: repeating-linear-gradient(
                to bottom,
                #cbd5e1 0,
                #cbd5e1 4px,
                transparent 4px,
                transparent 8px
            );
        }

        .stop-kicker {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--subtle);
        }

        .stop-name {
            font-size: 13.5px;
            font-weight: 700;
            color: var(--ink);
        }

        .chip-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            margin-top: 12px;
        }

        .chip {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 9px 10px;
        }

        .chip-label {
            display: block;
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--subtle);
        }

        .chip-value {
            display: block;
            margin-top: 2px;
            font-size: 13px;
            font-weight: 800;
            color: var(--ink);
        }

        .security-strip {
            margin-top: 12px;
            border-radius: 14px;
            padding: 12px 14px;
            background: var(--brand);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .security-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .security-left svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
            opacity: 0.95;
        }

        .security-title {
            font-size: 12.5px;
            font-weight: 700;
        }

        .security-sub {
            font-size: 11px;
            color: rgba(255, 255, 255, 0.82);
        }

        .pin-badge {
            padding: 5px 10px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.25);
            font-size: 12.5px;
            font-weight: 800;
            letter-spacing: 0.14em;
            white-space: nowrap;
        }

        /* Value highlights strip */
        .highlights-bar {
            background: var(--surface);
            border-bottom: 1px solid var(--line);
            padding: 22px 0;
        }

        .highlights-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 16px;
        }

        .highlight-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }

        .highlight-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: var(--soft);
            color: var(--brand);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .highlight-icon svg {
            width: 18px;
            height: 18px;
        }

        .highlight-title {
            margin: 0;
            font-size: 14.5px;
            font-weight: 700;
            color: var(--ink);
        }

        .highlight-copy {
            margin: 2px 0 0;
            font-size: 13.5px;
            color: var(--muted);
        }

        /* Generic sections */
        .section {
            padding: 56px 0;
        }

        .section-muted {
            background: var(--bg);
            border-top: 1px solid var(--line);
            border-bottom: 1px solid var(--line);
        }

        .section-head {
            max-width: 620px;
            margin-bottom: 28px;
        }

        .section-kicker {
            margin: 0 0 6px;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--brand);
        }

        .section-title {
            margin: 0 0 8px;
            font-size: clamp(24px, 3.2vw, 32px);
            font-weight: 800;
            letter-spacing: -0.025em;
            color: var(--ink);
        }

        .section-sub {
            margin: 0;
            font-size: 15.5px;
            color: var(--muted);
        }

        /* How it works */
        .steps-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 16px;
        }

        .step-card {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 22px;
            box-shadow: var(--shadow-sm);
        }

        .step-num {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 4px 10px;
            border-radius: 8px;
            background: var(--soft);
            color: var(--brand-dark);
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.04em;
            margin-bottom: 12px;
        }

        .step-card h3 {
            margin: 0 0 6px;
            font-size: 17px;
            font-weight: 750;
            color: var(--ink);
        }

        .step-card p {
            margin: 0;
            font-size: 14.5px;
            color: var(--muted);
        }

        /* Features grid */
        .features-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 16px;
        }

        .feature-card {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 22px;
            box-shadow: var(--shadow-sm);
        }

        .feature-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: var(--soft);
            color: var(--brand);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 14px;
        }

        .feature-icon svg {
            width: 21px;
            height: 21px;
        }

        .feature-card h3 {
            margin: 0 0 6px;
            font-size: 17px;
            font-weight: 750;
            color: var(--ink);
        }

        .feature-card p {
            margin: 0;
            font-size: 14.5px;
            color: var(--muted);
        }

        /* Install + Releases split */
        .install-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
            align-items: stretch;
        }

        .panel-card {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 24px;
            box-shadow: var(--shadow-sm);
        }

        .install-list {
            margin: 18px 0 0;
            padding: 0;
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .install-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
        }

        .install-badge {
            width: 28px;
            height: 28px;
            border-radius: 999px;
            background: var(--brand);
            color: #ffffff;
            font-size: 13px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 1px;
        }

        .install-item strong {
            display: block;
            font-size: 14.5px;
            color: var(--ink);
        }

        .install-item span {
            display: block;
            font-size: 13.5px;
            color: var(--muted);
        }

        .release-card {
            background: linear-gradient(155deg, var(--brand) 0%, var(--brand-dark) 100%);
            color: #ffffff;
            border-radius: 20px;
            padding: 24px;
            box-shadow: var(--shadow-md);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 18px;
        }

        .release-card h3 {
            margin: 0 0 6px;
            font-size: 20px;
            font-weight: 800;
        }

        .release-card-sub {
            margin: 0;
            font-size: 14px;
            color: rgba(255, 255, 255, 0.85);
        }

        .release-rows {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .release-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 14px;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.18);
        }

        .release-row.is-muted {
            background: rgba(15, 23, 42, 0.18);
            border-color: rgba(255, 255, 255, 0.12);
            color: rgba(255, 255, 255, 0.78);
        }

        .release-row-title {
            font-size: 14.5px;
            font-weight: 750;
        }

        .release-row-meta {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.8);
        }

        .release-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 13px;
            border-radius: 10px;
            background: #ffffff;
            color: var(--brand-dark);
            font-size: 13px;
            font-weight: 750;
            text-decoration: none;
            white-space: nowrap;
        }

        .release-action:hover {
            background: #f0fdf4;
        }

        .release-badge-disabled {
            padding: 6px 11px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.1);
            font-size: 12px;
            font-weight: 700;
            color: rgba(255, 255, 255, 0.78);
            white-space: nowrap;
        }

        /* Footer */
        .footer {
            border-top: 1px solid var(--line);
            background: var(--surface);
            padding: 28px 0 36px;
        }

        .footer-inner {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .footer-copy {
            margin: 6px 0 0;
            font-size: 13.5px;
            color: var(--subtle);
        }

        .footer-links {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 18px;
        }

        .footer-links a {
            font-size: 14px;
            font-weight: 600;
            color: var(--ink-soft);
            text-decoration: none;
        }

        .footer-links a:hover {
            color: var(--brand);
        }

        @media (min-width: 640px) {
            .btn-download-tile {
                padding: 13px 16px;
                gap: 10px;
            }

            .btn-tile-label {
                font-size: 14px;
            }

            .highlights-grid {
                grid-template-columns: repeat(3, 1fr);
                gap: 20px;
            }

            .features-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (min-width: 860px) {
            .nav-links {
                display: flex;
            }

            .hero-section {
                padding: 64px 0 72px;
            }

            .hero-grid {
                grid-template-columns: 1.15fr 0.85fr;
                gap: 44px;
            }

            .steps-grid {
                grid-template-columns: repeat(3, 1fr);
                gap: 20px;
            }

            .install-grid {
                grid-template-columns: 1.1fr 0.9fr;
                gap: 24px;
            }

            .footer-inner {
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
            }
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="container topbar-inner">
            <a class="brand-wrap" href="/">
                <img class="brand-mark" src="/pikit-mark.svg" alt="Pikit icon">
                <span class="brand-name">Pikit</span>
                <span class="version-pill">v1.0.15</span>
            </a>

            <nav class="nav-links" aria-label="Primary navigation">
                <a href="#how-it-works">How it works</a>
                <a href="#features">Features</a>
                <a href="#install">Install APK</a>
            </nav>

            <a class="topbar-cta" href="/login">Sign in</a>
        </div>
    </header>

    <main>
        <section class="hero-section">
            <div class="container hero-grid">
                <div>
                    <span class="status-pill">
                        <span class="status-dot" aria-hidden="true"></span>
                        Android App · v1.0.15
                    </span>

                    <h1 class="hero-title">
                        Reliable goods collection, <span>from pickup to destination.</span>
                    </h1>

                    <p class="hero-lead">
                        Book a vetted rider in seconds, see your exact delivery fare before checkout, and track every milestone from pickup photo to 4-digit drop-off PIN.
                    </p>

                    <div class="cta-stack">
                        <div class="download-row">
                            <button type="button" class="btn btn-disabled btn-download-tile" disabled aria-disabled="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="12" cy="12" r="9"/>
                                    <path d="m4.9 4.9 14.2 14.2"/>
                                </svg>
                                <span class="btn-tile-copy">
                                    <span class="btn-tile-label">Previous version 1.0.14</span>
                                    <span class="btn-tile-meta">Unavailable</span>
                                </span>
                            </button>

                            <a class="btn btn-primary btn-download-tile" href="{{ $apkDownloadUrl ?? '/downloads/pikit-v1.0.15.apk' }}" download="{{ $apkFilename ?? 'pikit-v1.0.15.apk' }}" aria-label="Download current Pikit version 1.0.15">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 3v12"/>
                                    <path d="m7 10 5 5 5-5"/>
                                    <path d="M5 21h14"/>
                                </svg>
                                <span class="btn-tile-copy">
                                    <span class="btn-tile-label">Download current version 1.0.15</span>
                                    <span class="btn-tile-meta">@if (!empty($apkSizeLabel)) {{ $apkSizeLabel }} APK @else Latest APK @endif</span>
                                </span>
                            </a>
                        </div>

                        <a class="btn btn-secondary" href="/login">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="14" rx="2"/>
                                <path d="M8 21h8"/>
                                <path d="M12 18v3"/>
                            </svg>
                            Open web app
                        </a>
                    </div>

                    <div class="release-strip">
                        <div class="release-meta">
                            <span>Current build: v1.0.15</span>
                            @if (!empty($apkSizeLabel))
                                <span class="meta-sep" aria-hidden="true">·</span>
                                <span>{{ $apkSizeLabel }} APK</span>
                            @endif
                            <span class="meta-sep" aria-hidden="true">·</span>
                            <span>Android 6.0+</span>
                        </div>
                        <p class="release-note">
                            Already installed? Open <strong>Profile → App version</strong> inside Pikit; if yours is older than 1.0.15, download the current APK above.
                        </p>
                    </div>
                </div>

                <div class="preview-stage" aria-label="Pikit live delivery preview">
                    <div class="phone-card">
                        <div class="phone-screen">
                            <div class="screen-top">
                                <div class="tracking-id">
                                    <span class="tracking-label">Active delivery</span>
                                    <span class="tracking-code">PKT-4821</span>
                                </div>
                                <span class="transit-pill">
                                    <span class="status-dot" aria-hidden="true"></span>
                                    In transit
                                </span>
                            </div>

                            <div class="route-card">
                                <div class="route-stop">
                                    <span class="stop-dot pickup" aria-hidden="true"></span>
                                    <div>
                                        <div class="stop-kicker">Pickup verified</div>
                                        <div class="stop-name">Ikeja Depot · Parcel collected</div>
                                    </div>
                                </div>

                                <div class="route-connector" aria-hidden="true"></div>

                                <div class="route-stop">
                                    <span class="stop-dot dropoff" aria-hidden="true"></span>
                                    <div>
                                        <div class="stop-kicker">Drop-off destination</div>
                                        <div class="stop-name">Victoria Island · ETA 18 mins</div>
                                    </div>
                                </div>
                            </div>

                            <div class="chip-row">
                                <div class="chip">
                                    <span class="chip-label">Speed</span>
                                    <span class="chip-value">Express</span>
                                </div>
                                <div class="chip">
                                    <span class="chip-label">Size</span>
                                    <span class="chip-value">Medium</span>
                                </div>
                                <div class="chip">
                                    <span class="chip-label">Status</span>
                                    <span class="chip-value">Prepaid</span>
                                </div>
                            </div>

                            <div class="security-strip">
                                <div class="security-left">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                        <path d="m9 12 2 2 4-4"/>
                                    </svg>
                                    <div>
                                        <div class="security-title">Pickup photo &amp; PIN</div>
                                        <div class="security-sub">Required at handoff</div>
                                    </div>
                                </div>
                                <span class="pin-badge">PIN 4821</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="highlights-bar" aria-label="Key benefits">
            <div class="container highlights-grid">
                <div class="highlight-item">
                    <span class="highlight-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"/>
                            <path d="M14.5 9.5a2.5 2.5 0 0 0-5 0c0 2 5 1.5 5 4a2.5 2.5 0 0 1-5 0"/>
                            <path d="M12 6.5v11"/>
                        </svg>
                    </span>
                    <div>
                        <p class="highlight-title">Upfront pricing</p>
                        <p class="highlight-copy">Transparent distance, speed, and package size quotes before you confirm.</p>
                    </div>
                </div>

                <div class="highlight-item">
                    <span class="highlight-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                            <path d="m9 12 2 2 4-4"/>
                        </svg>
                    </span>
                    <div>
                        <p class="highlight-title">Photo &amp; PIN proof</p>
                        <p class="highlight-copy">Every handoff is backed by pickup photo evidence and a 4-digit recipient PIN.</p>
                    </div>
                </div>

                <div class="highlight-item">
                    <span class="highlight-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                        </svg>
                    </span>
                    <div>
                        <p class="highlight-title">Live milestone alerts</p>
                        <p class="highlight-copy">Instant email and push updates as riders accept, collect, and complete trips.</p>
                    </div>
                </div>
            </div>
        </section>

        <section class="section" id="how-it-works">
            <div class="container">
                <div class="section-head">
                    <p class="section-kicker">How Pikit works</p>
                    <h2 class="section-title">Three clear steps from request to handoff</h2>
                    <p class="section-sub">Designed so senders, recipients, and riders stay aligned on price, timing, and delivery verification.</p>
                </div>

                <div class="steps-grid">
                    <article class="step-card">
                        <span class="step-num">01</span>
                        <h3>Request &amp; quote</h3>
                        <p>Enter pickup and drop-off addresses, select your speed tier and parcel size, and review the locked fare upfront.</p>
                    </article>

                    <article class="step-card">
                        <span class="step-num">02</span>
                        <h3>Vetted rider collects</h3>
                        <p>An assigned rider accepts the job, captures pickup verification, and heads straight along the route.</p>
                    </article>

                    <article class="step-card">
                        <span class="step-num">03</span>
                        <h3>Track &amp; confirm with PIN</h3>
                        <p>Follow status updates from transit to arrival and complete delivery using the recipient's 4-digit PIN.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="section section-muted" id="features">
            <div class="container">
                <div class="section-head">
                    <p class="section-kicker">Built for everyday delivery</p>
                    <h2 class="section-title">Everything needed for dependable dispatch</h2>
                    <p class="section-sub">Fast booking, clear payment, and dedicated access for customers and riders alike.</p>
                </div>

                <div class="features-grid">
                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 2v20"/>
                                <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                            </svg>
                        </span>
                        <h3>Live distance quotes</h3>
                        <p>See exact distance estimates and fare breakdowns across standard or express delivery tiers before paying.</p>
                    </article>

                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="9"/>
                                <path d="M12 7v5l3 2"/>
                            </svg>
                        </span>
                        <h3>Clear delivery timeline</h3>
                        <p>Track when a job is posted, claimed by a rider, picked up, in transit, and confirmed delivered.</p>
                    </article>

                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="5" width="20" height="14" rx="2"/>
                                <path d="M2 10h20"/>
                            </svg>
                        </span>
                        <h3>Secure Paystack checkout</h3>
                        <p>Pay safely inside the app or browser with verified payment confirmation before dispatch starts.</p>
                    </article>

                    <article class="feature-card">
                        <span class="feature-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                                <circle cx="9" cy="7" r="4"/>
                                <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                                <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                            </svg>
                        </span>
                        <h3>Dedicated Customer &amp; Rider portals</h3>
                        <p>Separate Customer and Rider sign-in flows ensure orders, earnings, and verification OTPs stay cleanly scoped.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="section" id="install">
            <div class="container install-grid">
                <div class="panel-card">
                    <p class="section-kicker">Direct Android install</p>
                    <h2 class="section-title">Install Pikit on Android in under a minute</h2>
                    <p class="section-sub">Installing directly via APK gives you the latest Pikit release immediately.</p>

                    <ol class="install-list">
                        <li class="install-item">
                            <span class="install-badge">1</span>
                            <div>
                                <strong>Download the current v1.0.15 APK</strong>
                                <span>Tap Download current version 1.0.15 to save <code>{{ $apkFilename ?? 'pikit-v1.0.15.apk' }}</code> to your Android phone.</span>
                            </div>
                        </li>
                        <li class="install-item">
                            <span class="install-badge">2</span>
                            <div>
                                <strong>Open the downloaded APK file</strong>
                                <span>If Android prompts for permission, allow installs from your browser or Files app.</span>
                            </div>
                        </li>
                        <li class="install-item">
                            <span class="install-badge">3</span>
                            <div>
                                <strong>Sign in or verify your email OTP</strong>
                                <span>Customers can register in-app or on the web; riders sign in directly under the Rider tab.</span>
                            </div>
                        </li>
                    </ol>
                </div>

                <aside class="release-card" aria-label="Android release versions">
                    <div>
                        <h3>Release versions</h3>
                        <p class="release-card-sub">Check your installed version under <strong>Profile → App version</strong> inside Pikit.</p>
                    </div>

                    <div class="release-rows">
                        <div class="release-row">
                            <div>
                                <div class="release-row-title">Version 1.0.15 · Current</div>
                                <div class="release-row-meta">
                                    Latest Android build @if (!empty($apkSizeLabel))· {{ $apkSizeLabel }}@endif
                                </div>
                            </div>
                            <a class="release-action" href="{{ $apkDownloadUrl ?? '/downloads/pikit-v1.0.15.apk' }}" download="{{ $apkFilename ?? 'pikit-v1.0.15.apk' }}">
                                Download APK
                            </a>
                        </div>

                        <div class="release-row is-muted">
                            <div>
                                <div class="release-row-title">Version 1.0.14 · Previous</div>
                                <div class="release-row-meta">Superseded by v1.0.15 · shown for comparison only</div>
                            </div>
                            <span class="release-badge-disabled" aria-disabled="true">Unavailable</span>
                        </div>
                    </div>
                </aside>
            </div>
        </section>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <div>
                <div class="brand-wrap">
                    <img class="brand-mark" src="/pikit-mark.svg" alt="Pikit icon">
                    <span class="brand-name">Pikit</span>
                </div>
                <p class="footer-copy">Reliable goods collection, live delivery tracking, and PIN-verified handoffs.</p>
            </div>

            <div class="footer-links">
                <a href="{{ $apkDownloadUrl ?? '/downloads/pikit-v1.0.15.apk' }}" download="{{ $apkFilename ?? 'pikit-v1.0.15.apk' }}">Download v1.0.15</a>
                <a href="/login">Sign in</a>
                <a href="#install">Install guide</a>
            </div>
        </div>
    </footer>
</body>
</html>
