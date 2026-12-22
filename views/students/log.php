<div class="stack"><h1>@t('nav.students')</h1>
@include('students/tabs', ['tab' => 'log'])
<table class="table stackable"><thead><tr><th>@t('log.when')</th><th>@t('log.what')</th><th>@t('students.student')</th><th>@t('log.by')</th><th>@t('log.note')</th></tr></thead><tbody>
@foreach($rows as $l)<tr><td data-label="@t('log.when')" class="nowrap small num">{{ when($l['at'], 'short') }}</td><td data-label="@t('log.what')">@t('log.' . $l['action'])@if($l['code']) <span class="tag">{{ $l['code'] }}</span>@endif</td>
<td data-label="@t('students.student')">@if($l['still'])<a href="{{ url('/students/' . $l['user_id']) }}">{{ $l['subject'] }}</a>@else{{ $l['subject'] }}@endif</td><td data-label="@t('log.by')">{{ $l['actor'] ?? '' }}</td><td data-label="@t('log.note')">{{ $l['note'] }}</td></tr>@endforeach
</tbody></table>@include('partials/pager', ['page' => $page, 'more' => $more, 'path' => '/students/log', 'query' => []])</div>
