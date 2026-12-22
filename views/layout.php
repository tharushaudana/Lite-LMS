@php
$u = \Lite\Auth::user();
$nav = array_filter(\Lite\App::manifest()['nav'], static fn($n) => \Lite\Auth::atLeast($n['role']));
$counts = \Lite\Auth::isStaff() ? \Lite\App::filter('nav.counts', []) : [];
@endphp
@include('partials/head', ['title' => $opt['title']])
<body data-cancel="@t('form.cancel')" data-in-min="@t('time.in_min')" data-in-hour="@t('time.in_hour')">
<a class="skip" href="#main">@t('nav.skip')</a>
<header class="top"><div class="top-in">
  <a class="brand" href="{{ url('/') }}">@if(\Lite\Assets::has((string)\Lite\App::cfg('logo')))<img src="{{ \Lite\Assets::url(\Lite\App::cfg('logo')) }}" alt="{{ \Lite\App::cfg('name') }}" height="34">@else{{ \Lite\App::cfg('name') }}@endif</a>
  <nav class="nav" aria-label="@t('nav.main')">
  @foreach($nav as $n)
    <a href="{{ url($n['path']) }}"{!! $opt['nav'] === $n['key'] ? ' aria-current="page"' : '' !!}>@t($n['label'])@if(!empty($counts[$n['key']])) <span class="count">{{ $counts[$n['key']] }}</span>@endif</a>
  @endforeach
  </nav>
  @if($u)<a class="me" href="{{ url('/account') }}" aria-label="@t('account.title')"><span class="face" aria-hidden="true">{{ mb_strtoupper(mb_substr($u['name'], 0, 1)) }}</span><span>{{ \Lite\Users::firstName($u) }}</span></a>@endif
</div></header>
@if(\Lite\App::cfg('preview'))<div class="preview">{{ \Lite\App::cfg('preview') }}</div>@endif
@slot('layout.top', ['nav' => $opt['nav']])
<main id="main">
@include('partials/flash')
{!! $body !!}
</main>
@include('partials/footer', ['slim' => false, 'to' => $opt['back'] ?? substr((string)($_SERVER['REQUEST_URI'] ?? '/'), strlen(\Lite\App::basePath()))])
<nav class="tabbar" aria-label="@t('nav.main')">
@foreach($nav as $n)@if($n['mobile'])
  <a href="{{ url($n['path']) }}"{!! $opt['nav'] === $n['key'] ? ' aria-current="page"' : '' !!}>@icon($n['icon'])@t($n['label'])@if(!empty($counts[$n['key']]))<span class="count">{{ $counts[$n['key']] }}</span>@endif</a>
@endif@endforeach
  <a href="{{ url('/account') }}"{!! $opt['nav'] === 'account' ? ' aria-current="page"' : '' !!}>@icon('person')@t('nav.me')</a>
</nav>
</body></html>
