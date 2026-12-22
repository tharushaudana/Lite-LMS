<div class="stack">
<div class="row between"><h1>@t('nav.students')</h1><a class="btn" href="{{ url('/students/new') }}">@icon('plus')@t('students.add')</a></div>
@include('students/tabs', ['tab' => 'list'])
<form class="filters" method="get" action="{{ url('/students') }}" role="search">
<input type="search" name="q" value="{{ $f['q'] }}" placeholder="@t('students.search')" aria-label="@t('students.search')">
<select name="course" data-submit aria-label="@t('students.course')"><option value="">@t('students.all_courses')</option>@foreach($courses as $id => $code)<option value="{{ $id }}"{!! $id === $f['course'] ? ' selected' : '' !!}>{{ $code }}</option>@endforeach</select>
<select name="status" data-submit aria-label="@t('students.access')"><option value="">@t('students.any_access')</option>@foreach(['active', 'revoked'] as $s)<option value="{{ $s }}"{!! $s === $f['status'] ? ' selected' : '' !!}>@t("students.$s")</option>@endforeach</select>
<select name="seen" data-submit aria-label="@t('students.last_seen')"><option value="">@t('students.any_login')</option><option value="never"{!! $f['seen'] === 'never' ? ' selected' : '' !!}>@t('students.never_in')</option></select>
<button class="btn btn-quiet">@t('students.find')</button>
</form>
<div class="row between"><p class="muted">@t('students.count', ['n' => $total])</p><a class="small" href="{{ url('/students/export', array_filter($f)) }}" rel="nofollow" download>@t('students.export')</a></div>
@if(!$rows)<p class="empty">@t('students.none')</p>
@else
<form method="post" action="{{ url('/students/bulk') }}" data-confirm="@t('students.bulk_ask')" data-note="@t('students.note')" data-yes="@t('students.bulk_yes')">@csrf
<table class="table stackable"><thead><tr><th><span class="sr">@t('students.pick')</span></th><th>@t('students.student')</th><th>@t('students.phone')</th><th>@t('students.access')</th><th>@t('students.last_seen')</th></tr></thead><tbody>
@foreach($rows as $s)
<tr><td class="tick"><input type="checkbox" name="ids[]" value="{{ $s['id'] }}" aria-label="@t('students.pick') {{ $s['name'] }}"></td>
<td><div><a href="{{ url('/students/' . $s['id']) }}"><b>{{ $s['name'] }}</b></a><br><span class="muted small num">{{ $s['student_id'] }}</span>@if($s['status'] !== 'active') <span class="tag tag-bad">@t('students.blocked')</span>@endif</div></td>
<td data-label="@t('students.phone')" class="num">@if($s['phone'])<a href="{{ \Lite\WhatsApp::link($s['phone'], '') }}" target="_blank" rel="noopener">{{ \Lite\Phone::local($s['phone']) }}</a>@else{{ $s['username'] }}@endif</td>
<td data-label="@t('students.access')"><span class="row">@foreach($access[$s['id']] ?? [] as $cid => $st)<span class="tag {{ $st === 'active' ? 'tag-good' : 'tag-warn' }}">{{ $courses[$cid] ?? '' }}{{ $st === 'active' ? '' : ', ' . t('students.revoked') }}</span>@endforeach</span></td>
<td data-label="@t('students.last_seen')" class="small muted">{{ $s['last_login_at'] ? when(max($s['last_seen_at'], $s['last_login_at']), 'short') : t('students.never') }}</td></tr>
@endforeach
</tbody></table>
<fieldset class="panel stack-s" id="bulk"><legend class="sr">@t('students.bulk')</legend>
<div class="row"><b>@t('students.bulk')</b><select name="course" aria-label="@t('students.course')" class="grow">@foreach($courses as $id => $code)<option value="{{ $id }}"{!! $id === $f['course'] ? ' selected' : '' !!}>{{ $code }}</option>@endforeach</select>
<button class="btn btn-quiet" name="do" value="revoke">@t('students.revoke')</button><button class="btn btn-quiet" name="do" value="restore">@t('students.restore')</button></div>
<label class="check"><input type="checkbox" name="everyone" value="1"><span>@t('students.everyone')</span></label></fieldset>
</form>
@include('partials/pager', ['page' => $page, 'more' => $page < $pages, 'path' => '/students', 'query' => array_filter($f), 'of' => $pages])
@endif
</div>
