<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title inertia>{{ config('landlord.branding.name') }}</title>
    {{-- apex-ui draws its icons with Material Symbols (ligatures). --}}
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,300,0..1,0">
    @routes
    @vite('workbench/resources/js/app.js')
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
