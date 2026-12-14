<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'AI Builds My Website')</title>
    <link rel="stylesheet" href="{{ asset('style.css') }}">
    <script src="{{ asset('app.js') }}" defer></script>
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to main content</a>
    <main class="wrap" id="main-content">
        @yield('content')
    </main>
</body>
</html>