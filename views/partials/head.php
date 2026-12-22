<!doctype html>
<html lang="{{ \Lite\App::locale() }}" data-mode="{{ \Lite\App::cfg('theme.mode', 'auto') }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $title ? $title . ' | ' : '' }}{{ \Lite\App::cfg('name') }}</title>
<link rel="stylesheet" href="{{ \Lite\Assets::url('app.css') }}">
<link rel="preload" href="{{ \Lite\Assets::url('yaldevi-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
@if(\Lite\Assets::has('favicon.png'))<link rel="icon" href="{{ \Lite\Assets::url('favicon.png') }}">@endif
<script src="{{ \Lite\Assets::url('app.js') }}" defer nonce="{{ \Lite\Response::nonce() }}"></script>
</head>
