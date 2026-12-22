<div class="stack"><h1>@t('nav.system')</h1>@include('system/tabs', ['tab' => 'index'])
<dl class="facts">@foreach($facts as $k => $v)<div><dt>@t("system.$k")</dt><dd class="num">{{ $v }}</dd></div>@endforeach</dl></div>
<div class="stack-l"><span></span>
<section><h2>@t('system.jobs')</h2><table class="table stackable"><thead><tr><th>@t('system.job')</th><th>@t('system.last')</th><th>@t('system.took')</th><th>@t('system.result')</th></tr></thead><tbody>
@foreach($jobs as $k)@php $j = $schedule[$k] ?? null; @endphp<tr><td>{{ $k }}</td><td data-label="@t('system.last')">{{ $j ? when($j['last_at'], 'short') : t('system.never') }}</td><td data-label="@t('system.took')" class="num">{{ $j ? $j['ms'] . ' ms' : '' }}</td><td data-label="@t('system.result')">@if($j && $j['error'])<span class="tag tag-bad">{{ $j['error'] }}</span>@elseif($j)<span class="tag tag-good">OK</span>@endif</td></tr>@endforeach
</tbody></table>
@if($queue)<h3>@t('system.queue')</h3><ul class="items">@foreach($queue as $q)<li><div class="item"><span class="grow"><b>{{ $q['handler'] }}</b><span class="muted small">{{ when($q['run_at'], 'short') }}, {{ $q['tries'] }}. {{ $q['error'] }}</span></span></div></li>@endforeach</ul>@endif</section>
<section><h2>@t('system.plugins')</h2><ul class="items">@foreach($plugins as $k => $p)<li><div class="item"><span class="grow"><b>{{ $p['title'] }}</b><span class="muted small">{{ $p['about'] }}</span></span><span class="muted small num">{{ $p['version'] }}</span></div></li>@endforeach</ul></section>
@slot('system.panel')
<section><h2>@t('system.log')</h2>@if($tail)<pre class="message small">@foreach($tail as $l){{ $l . "\n" }}@endforeach</pre>@else<p class="muted">@t('system.log_empty')</p>@endif</section></div>
