@php($themeFile = public_path('css/admin-theme.css'))
<meta name="theme-color" content="#041433">
<link rel="stylesheet" href="{{ asset('css/admin-theme.css') }}@if(is_file($themeFile))?v={{ filemtime($themeFile) }}@endif">
