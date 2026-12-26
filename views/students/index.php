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
{{-- One form for the buttons of all rows: each button brings its own address, question and courses --}}
<form method="post" id="row-form" action="{{ url('/students') }}">@csrf<input type="hidden" name="back" value="list"><input type="hidden" name="query" value="?{{ http_build_query(array_filter($f + ['page' => $page > 1 ? $page : 0])) }}"></form>
<table class="table stackable brief"><thead><tr><th><span class="sr">@t('students.pick')</span></th><th>@t('students.student')</th><th>@t('students.phone')</th><th>@t('students.access')</th><th>@t('students.last_seen')</th><th><span class="sr">@t('students.actions')</span></th></tr></thead><tbody>
@foreach($rows as $s)@php
$mine = array_intersect_key($access[$s['id']] ?? [], $courses);
$pick = static fn(string $st): array => array_intersect_key($courses, array_filter($mine, static fn($x, $id) => $x === $st && (!$f['course'] || $id === $f['course']), ARRAY_FILTER_USE_BOTH));
$can = array_filter(['revoke' => $pick('active'), 'restore' => $pick('revoked')]);
$new = array_map(static fn($id) => $courses[$id] . ': ' . $titles[$id], array_combine($ids = array_keys(array_diff_key($courses, $mine)), $ids));
$have = array_map(static fn($id, $st) => [$courses[$id], $st === 'active' ? '' : t('students.revoked')], array_keys($mine), $mine);
@endphp
<tr><td class="tick"><input type="checkbox" name="ids[]" form="bulk-form" value="{{ $s['id'] }}" aria-label="@t('students.pick') {{ $s['name'] }}"></td>
<td class="lead"><div><a href="{{ url('/students/' . $s['id']) }}"><b>{{ $s['name'] }}</b></a><br><span class="muted small num">{{ $s['student_id'] }}</span>@if($s['status'] !== 'active') <span class="tag tag-bad">@t('students.blocked')</span>@endif</div></td>
<td class="num">@if($s['phone'])<a href="{{ \Lite\WhatsApp::link($s['phone'], '') }}" target="_blank" rel="noopener">{{ \Lite\Phone::local($s['phone']) }}</a>@else{{ $s['username'] }}@endif</td>
<td><div class="row">@foreach($mine as $cid => $st)<span class="tag {{ $st === 'active' ? 'tag-good' : 'tag-warn' }}">{{ $courses[$cid] }}{{ $st === 'active' ? '' : ', ' . t('students.revoked') }}</span>@endforeach
@if(!$mine)<span class="small muted">@t('students.has_none')</span>@endif
@if($new)<button class="btn btn-quiet btn-s" form="row-form" formaction="{{ url('/students/' . $s['id']) }}" name="do" value="give" data-title="@t('students.title_give')" data-confirm="@t('students.row_give', ['name' => $s['name']])" data-have="{{ json_encode($have) }}" data-have-label="@t($have ? 'students.has_now' : 'students.has_none')" data-pick="{{ json_encode($new, JSON_FORCE_OBJECT) }}" data-many="1" data-yes="@t('students.add_course')">@icon('plus')@t('students.add_course')</button>@endif</div></td>
<td data-label="@t('students.last_seen')" class="small muted">{{ $s['last_login_at'] ? when(max($s['last_seen_at'], $s['last_login_at']), 'short') : t('students.never') }}</td>
<td class="end"><div class="row acts">@foreach($can as $do => $in)<button class="btn btn-quiet btn-s" form="row-form" formaction="{{ url('/students/' . $s['id']) }}" name="do" value="{{ $do }}" data-title="@t("students.title_$do")" data-confirm="@t("students.row_$do", ['name' => $s['name']])" data-pick="{{ json_encode($in, JSON_FORCE_OBJECT) }}" data-note="@t('students.note')" data-yes="@t("students.$do")">@t("students.$do")</button>@endforeach
<button class="btn btn-quiet btn-s btn-icon" form="row-form" formaction="{{ url('/students/' . $s['id']) }}" name="do" value="password" title="@t('students.new_password')" data-title="@t('students.new_password')" data-confirm="@t('students.row_password', ['name' => $s['name']])" data-yes="@t('students.new_password')">@icon('lock')<span>@t('students.new_password')</span></button>
<button class="btn btn-danger btn-s btn-icon" form="row-form" formaction="{{ url('/students/' . $s['id']) }}" name="do" value="delete" title="@t('students.delete')" data-title="@t('students.delete')" data-confirm="@t('students.ask_delete', ['name' => \Lite\Users::label($s)])" data-word="DELETE" data-word-label="@t('form.type_delete')" data-yes="@t('form.delete')">@icon('trash')<span>@t('form.delete')</span></button></div></td></tr>
@endforeach
</tbody></table>
<form method="post" id="bulk-form" action="{{ url('/students/bulk') }}" data-confirm="@t('students.bulk_ask')" data-note="@t('students.note')" data-yes="@t('students.bulk_yes')">@csrf
<fieldset class="panel stack-s" id="bulk"><legend class="sr">@t('students.bulk')</legend>
<div class="row"><b>@t('students.bulk')</b><select name="course" aria-label="@t('students.course')" class="grow">@foreach($courses as $id => $code)<option value="{{ $id }}"{!! $id === $f['course'] ? ' selected' : '' !!}>{{ $code }}</option>@endforeach</select>
<button class="btn btn-quiet" name="do" value="revoke">@t('students.revoke')</button><button class="btn btn-quiet" name="do" value="restore">@t('students.restore')</button></div>
<label class="check"><input type="checkbox" name="everyone" value="1"><span>@t('students.everyone')</span></label></fieldset>
</form>
@include('partials/pager', ['page' => $page, 'more' => $page < $pages, 'path' => '/students', 'query' => array_filter($f), 'of' => $pages])
@endif
</div>
