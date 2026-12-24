<div class="stack"><h1>@t('payments.nav')</h1><p class="muted">@t('payments.intro')</p>
@if(!$courses)<p class="empty">@t('payments.no_course')</p>@else
<ul class="items">@foreach($courses as $c)<li><a class="item" href="{{ url('/payments/course/' . $c['id']) }}">@icon('cash')<span class="grow"><b>{{ $c['title'] }}</b>
<span class="muted small">{{ $c['code'] }}, {{ $c['day'] ? t('payments.latest', ['day' => \LitePlugin\Payments\Pages::day($c['day']), 'n' => $c['paid']]) : t('payments.no_date') }}</span></span>@icon('next')</a></li>@endforeach</ul>@endif
</div>
