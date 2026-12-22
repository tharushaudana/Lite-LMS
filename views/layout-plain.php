@include('partials/head', ['title' => $opt['title']])
<body class="plain{{ !empty($opt['wide']) ? ' wide' : '' }}" data-cancel="@t('form.cancel')">
@if(\Lite\App::cfg('preview'))<div class="preview">{{ \Lite\App::cfg('preview') }}</div>@endif
<main id="main">
@if(\Lite\Assets::has((string)\Lite\App::cfg('logo')))<img class="logo" src="{{ \Lite\Assets::url(\Lite\App::cfg('logo')) }}" alt="{{ \Lite\App::cfg('name') }}" height="64">@endif
@include('partials/flash')
{!! $body !!}
</main>
@include('partials/footer', ['slim' => true, 'to' => $opt['back'] ?? '/login'])
</body></html>
