<!DOCTYPE html>
<html lang="fr" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $consoleTitle ?? 'Console' }} · {{ $appName ?? config('app.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|jetbrains-mono:400,500" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- Passation serveur → client : uniquement des données non sensibles. --}}
    <script>
        window.__PAYHUB__ = {
            route: @json($consoleRoute ?? 'console.dashboard'),
            params: @json($consoleParams ?? []),
            apiUrl: @json($apiUrl ?? '/api/v1'),
            appName: @json($appName ?? 'PayHub'),
            environment: @json($environment ?? 'production'),
            documentationUrl: @json($documentationUrl ?? '#'),
            supportEmail: @json($supportEmail ?? 'support@payhub.example'),
        };
    </script>

    @stack('head')
</head>
<body class="h-full">
@yield('body')
@stack('scripts')
</body>
</html>
