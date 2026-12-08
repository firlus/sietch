<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="dark light">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">

        {{-- Apply theme and accent before the first paint, so nothing flickers. --}}
        <script>
            (function () {
                try {
                    var theme = localStorage.getItem('sietch.theme');
                    var accent = localStorage.getItem('sietch.accent');
                    if (theme === 'dark' || theme === 'light') document.documentElement.dataset.theme = theme;
                    if (accent && accent !== 'spice') document.documentElement.dataset.accent = accent;
                } catch (e) {}
            })();
        </script>

        <script>
            window.SietchConfig = @json(['reverb' => ['key' => config('broadcasting.connections.reverb.key'), ...config('broadcasting.connections.reverb.client')]]);
        </script>

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        <x-inertia::head>
            <title>{{ config('app.name') }}</title>
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
