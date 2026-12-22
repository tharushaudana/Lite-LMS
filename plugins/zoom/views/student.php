<section><h2>@t('zoom.att_title')</h2>
<table class="table stackable"><thead><tr><th>@t('zoom.class')</th><th>@t('zoom.result')</th><th>@t('zoom.joined')</th><th>@t('zoom.time_in')</th><th>@t('zoom.opened')</th></tr></thead><tbody>
@foreach($rows as $k)@php $x = $k['result']; @endphp
<tr><td><div><a href="{{ url('/zoom/' . $k['id'], ['tab' => 'attendance']) }}"><b>{{ $k['title'] }}</b></a><br><span class="muted small">{{ $k['code'] }}, {{ when($k['starts_at'], 'short') }}</span></div></td>
<td data-label="@t('zoom.result')">@include('zoom::result', ['x' => $x])</td>
<td data-label="@t('zoom.joined')" class="num">{{ $x['first'] ? when($x['first'], 'time') : '' }}</td>
<td data-label="@t('zoom.time_in')" class="num">{{ $x['seconds'] ? t('zoom.minutes', ['n' => round($x['seconds'] / 60)]) : '' }}</td>
<td data-label="@t('zoom.opened')" class="num">{{ $k['clicks'] ? t('zoom.times', ['n' => $k['clicks']]) : '' }}</td></tr>
@endforeach</tbody></table></section>
