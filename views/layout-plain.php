@include('partials/head', ['title' => $opt['title']])
<body class="plain{{ !empty($opt['wide']) ? ' wide' : '' }}" data-cancel="@t('form.cancel')">
@if(\Lite\App::cfg('preview'))<div class="preview">{{ \Lite\App::cfg('preview') }}</div>@endif
<main id="main">
@if(\Lite\App::cfg('logo'))<img class="logo" src="{{ \Lite\Assets::url(\Lite\App::cfg('logo')) }}" alt="{{ \Lite\App::cfg('name') }}" height="64">@endif
@include('partials/flash')
{!! $body !!}
</main>
@if(count(\Lite\App::cfg('langs')) > 1)
<form class="foot row" method="post" action="{{ url('/language') }}">@csrf<input type="hidden" name="to" value="{{ $opt['back'] ?? '/login' }}">
<span class="grow"></span>@foreach(\Lite\App::cfg('langs') as $k => $n)<button class="link" name="lang" value="{{ $k }}" lang="{{ $k }}">{{ $n }}</button>@endforeach<span class="grow"></span></form>
@endif
</body></html>
