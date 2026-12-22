<div class="stack" id="attendance"{!! $k['status'] === 'live' ? ' data-refresh="30"' : '' !!}>
<dl class="facts">@if($k['status'] === 'live')<div><dt>@t('zoom.in_class')</dt><dd class="num zoom-n">{{ $a['online'] }}</dd></div>@endif
@foreach($a['counts'] as $s => $n)<div><dt>@t("zoom.is_$s")</dt><dd class="num zoom-n">{{ $n }}</dd></div>@endforeach</dl>
<p class="muted small">@t($a['source'] === 'report' ? 'zoom.source_report' : ($k['status'] === 'live' ? 'zoom.source_live' : 'zoom.source_waiting')) @t('zoom.rules', ['percent' => \Lite\App::setting('zoom.present_percent'), 'late' => \Lite\App::setting('zoom.late_minutes')])</p>
@if(!$a['rows'])<p class="empty">@t('zoom.no_students')</p>@else
<table class="table stackable brief"><thead><tr><th>@t('students.student')</th><th>@t('zoom.result')</th><th>@t('zoom.joined')</th><th>@t('zoom.left')</th><th>@t('zoom.time_in')</th><th>@t('zoom.opened')</th></tr></thead><tbody>
@foreach($a['rows'] as $u)<tr><td class="lead"><div><a href="{{ url('/students/' . $u['id']) }}"><b>{{ $u['name'] }}</b></a><br><span class="muted small num">{{ $u['student_id'] }}</span>@if($u['access'] !== 'active') <span class="tag tag-warn">@t('students.revoked')</span>@endif</div></td>
<td class="res">@include('zoom::result', ['x' => $u])</td>
<td data-label="@t('zoom.joined')" class="num nowrap">{{ $u['first'] ? when($u['first'], 'time') : '' }}</td>
<td data-label="@t('zoom.left')" class="num nowrap">{{ $u['last'] ? when($u['last'], 'time') : '' }}</td>
<td data-label="@t('zoom.time_in')" class="num">{{ $u['seconds'] ? t('zoom.minutes', ['n' => round($u['seconds'] / 60)]) : '' }}@if($u['stays'] > 1) <span class="muted small">@t('zoom.stays', ['n' => $u['stays']])</span>@endif</td>
<td data-label="@t('zoom.opened')" class="num">{{ !empty($u['reg']['clicks']) ? t('zoom.times', ['n' => $u['reg']['clicks']]) : '' }}</td></tr>@endforeach
</tbody></table>@endif
@if($a['others'])<h2>@t('zoom.others')</h2><p class="muted small">@t('zoom.others_help')</p>
<table class="table stackable brief"><thead><tr><th>@t('zoom.name_in_zoom')</th><th>@t('zoom.joined')</th><th>@t('zoom.left')</th><th>@t('zoom.time_in')</th></tr></thead><tbody>
@foreach($a['others'] as $o)<tr><td class="lead"><div>{{ $o['name'] }}@if($o['guest']) <span class="tag">@t('zoom.guest')</span>@endif @if($o['email'])<br><span class="muted small">{{ $o['email'] }}</span>@endif</div></td>
<td data-label="@t('zoom.joined')" class="num">{{ $o['first'] ? when($o['first'], 'time') : '' }}</td><td data-label="@t('zoom.left')" class="num">@if($o['online'])<span class="tag tag-live">@t('zoom.in_class')</span>@else{{ $o['last'] ? when($o['last'], 'time') : '' }}@endif</td>
<td data-label="@t('zoom.time_in')" class="num">@t('zoom.minutes', ['n' => round($o['seconds'] / 60)])</td></tr>@endforeach</tbody></table>@endif
</div>
@if($k['status'] === 'ended' || $k['status'] === 'live')<form class="row" method="post" action="{{ url('/zoom/' . $k['id']) }}">@csrf<button class="btn btn-quiet" name="do" value="report">@t('zoom.report')</button><span class="muted small">@t('zoom.report_hint')</span></form>@endif
