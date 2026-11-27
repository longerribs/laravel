<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fast DNS & Preconnect for External CDN Assets -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
        <link rel="dns-prefetch" href="https://fonts.googleapis.com">
        <link rel="dns-prefetch" href="https://fonts.gstatic.com">
        <link rel="dns-prefetch" href="https://fonts.bunny.net">

        <!-- Non-render-blocking asynchronous font stylesheets -->
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fira+Code:wght@400;500;600&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&family=Outfit:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&family=Space+Mono:wght@400;700&display=swap" media="print" onload="this.media='all'">
        <link rel="stylesheet" href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" media="print" onload="this.media='all'">
        <noscript>
            <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fira+Code:wght@400;500;600&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&family=Outfit:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&family=Space+Mono:wght@400;700&display=swap">
            <link rel="stylesheet" href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap">
        </noscript>

        <style>
            /* Critical Design Tokens & Font Fallback for Instant LCP Heading Rendering */
            :root {
                --brand: #f59e0b;
                --text-main: #f5f5f5;
                --text-muted: #a3a3a3;
                --surface-card: #101010;
                --surface-hover: #1c1c1c;
                --border-card: rgba(255, 255, 255, 0.14);
            }
            .font-space-grotesk {
                font-family: 'Space Grotesk', 'Plus Jakarta Sans', system-ui, sans-serif;
            }

            /* Critical Base Fallbacks to prevent FOIT (Flash of Invisible Text) */
            html, body {
                font-family: 'Plus Jakarta Sans', 'Figtree', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                background-color: #030712;
                color: #f8fafc;
            }

            /* Instant Shell / Skeleton before Vue mounts to eliminate white flash and optimize LCP */
            #app:empty {
                min-height: 100vh;
                background-color: #030712;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            #app:empty::after {
                content: '';
                width: 36px;
                height: 36px;
                border: 3px solid rgba(99, 102, 241, 0.15);
                border-top-color: #6366f1;
                border-radius: 50%;
                animation: app-mount-spin 0.75s linear infinite;
            }
            @keyframes app-mount-spin {
                to { transform: rotate(360deg); }
            }
        </style>

        <!-- Scripts -->
        @routes
        @vite('resources/js/app.js')
        @inertiaHead
    </head>
    <body class="font-sans antialiased bg-slate-950 text-slate-100">
        @inertia
    </body>
</html>
