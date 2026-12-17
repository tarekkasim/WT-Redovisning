<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if(config('app.brand_name') === 'WT Redovisning') data-wt-brand @endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'NONOX Ekonomisystem') }}</title>

        @include('partials.favicon')

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <!-- Styles -->
        @livewireStyles
    </head>
    <body>
        <main id="main" class="font-sans text-gray-900 antialiased">
            {{ $slot }}
        </main>

        <p class="pb-6 text-center text-xs tabular-nums text-gray-500">{{ config('app.brand_name', 'NONOX') }} {{ App\Support\Build\BuildInfo::line() }}@if(config('app.brand_name') === 'WT Redovisning') · <a class="underline" href="https://github.com/tarekkasim/WT-Redovisning">{{ __('Källkod') }}</a>@endif</p>

        @livewireScripts
        @include('start.partials.cookie-banner')
</body>
</html>
