@php $counts = \Lite\App::filter('nav.counts', []); @endphp
<nav class="tabs" aria-label="@t('nav.students')">@foreach(\Lite\App::manifest()['tabs'] as $k => $t)<a href="{{ url($t['path']) }}"{!! $k === $tab ? ' aria-current="page"' : '' !!}>@t($t['label'])@if(!empty($counts["tab.$k"])) <span class="count">{{ $counts["tab.$k"] }}</span>@endif</a>@endforeach</nav>
