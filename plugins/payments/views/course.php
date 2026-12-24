<a class="crumb" href="{{ url('/payments') }}">@icon('back')@t('payments.nav')</a>
<div class="stack-l">
<header><h1>{{ $c['title'] }}</h1><p class="muted">{{ $c['code'] }}</p></header>
<form class="form" method="post" action="{{ url('/payments/course/' . $c['id']) }}">@csrf
<div class="field"><label for="day">@t('payments.next_day')</label><div class="pay-new"><input id="day" type="date" name="day" required><button class="btn">@icon('plus')@t('payments.add_date')</button></div><p class="hint">@t('payments.day_hint')</p></div></form>
<section><h2>@t('payments.dates')</h2>
@if(!$dates)<p class="empty">@t('payments.none')</p>@else
<ul class="items">@foreach($dates as $i => $d)<li><a class="item" href="{{ url('/payments/' . $d['id']) }}"><span class="grow"><b>{{ \LitePlugin\Payments\Pages::day($d['day']) }}</b><span class="muted small num">@t('payments.n_paid', ['n' => $d['paid']])</span></span>@if($i === 0)<span class="tag tag-good">@t('payments.newest')</span>@endif @icon('next')</a></li>@endforeach</ul>@endif</section>
</div>
