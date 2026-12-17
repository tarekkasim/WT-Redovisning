@php($wtInstallation = config('app.brand_name') === 'WT Redovisning')
<link rel="icon" type="image/svg+xml" href="{{ asset($icon ?? ($wtInstallation ? 'brand/wt-redovisning-icon.svg' : 'brand/nonox-icon.svg')) }}">
@if(! $wtInstallation || isset($manifest))
    <link rel="manifest" href="{{ asset($manifest ?? 'app.webmanifest') }}">
@endif
@if(! $wtInstallation || isset($touchIcon))
    <link rel="apple-touch-icon" href="{{ asset($touchIcon ?? 'brand/apple-touch-icon.png') }}">
@endif
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ $appTitle ?? ($wtInstallation ? 'WT Redovisning' : 'NONOX') }}">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="theme-color" content="{{ $wtInstallation ? '#163B68' : '#15171C' }}">
