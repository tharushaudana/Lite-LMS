<div class="stack"><h1>@t('nav.students')</h1>
@include('students/tabs', ['tab' => 'requests'])
@if($made)
<div class="stack-s"><p><b>{{ $made['user']['name'] }}</b> <span class="muted num">{{ $made['user']['student_id'] }}</span> <a href="{{ url('/students/' . $made['user']['id']) }}">@t('registration.open_student')</a></p>
@if($made['paused'])<p class="note note-warn">@t('registration.paused', ['courses' => implode(', ', $made['paused'])])</p>@endif
@include('partials/login-box', ['login' => $made['login']])</div>
@endif
<div class="row between"><nav class="row pick" aria-label="@t('registration.tab')"><a href="{{ url('/students/requests') }}"{!! $handled ? '' : ' aria-current="page"' !!}>@t('registration.waiting') <span class="num">{{ $waiting }}</span></a><a href="{{ url('/students/requests', ['show' => 'handled']) }}"{!! $handled ? ' aria-current="page"' : '' !!}>@t('registration.handled')</a></nav>
<span class="row small"><a href="{{ url('/register') }}" id="form-link" target="_blank">{{ full_url('/register') }}</a><button type="button" class="btn btn-quiet btn-s" data-copy="#form-link" data-done="@t('form.copied')">@icon('copy')@t('registration.copy_link')</button></span></div>
@if(!$rows)<p class="empty">@t($handled ? 'registration.none_handled' : 'registration.none')</p>
@else
<table class="table stackable"><thead><tr><th>@t('registration.person')</th><th>@t('registration.whatsapp')</th><th>@t('students.courses')</th><th>@t('registration.sent')</th><th><span class="sr">@t('registration.actions')</span></th></tr></thead><tbody>
@foreach($rows as $q)@php $has = $owner[$q['phone']] ?? null; $made_ = $q['status'] === 'created'; @endphp
<tr><td><div><b>{{ $q['name'] }}</b>@if($q['student_id']) <span class="muted small num">{{ $q['student_id'] }}</span>@endif
@if($q['status'] === 'rejected') <span class="tag tag-warn">@t('registration.rejected')</span>@endif
@if($has && !$made_) <span class="tag">@t('registration.has_account')</span>@endif
@if($q['note'] !== '')<br><span class="muted small">@t('registration.sent_again', ['courses' => $q['note']])</span>@endif</div></td>
<td data-label="@t('registration.whatsapp')" class="num"><a href="{{ \Lite\WhatsApp::link($q['phone'], '') }}" target="_blank" rel="noopener">{{ \Lite\Phone::local($q['phone']) }}</a></td>
<td data-label="@t('students.courses')"><span class="row">@foreach(array_filter(explode(',', $q['courses'])) as $c)<span class="tag">{{ $codes[$c] ?? '?' }}</span>@endforeach</span></td>
<td data-label="@t('registration.sent')" class="small muted nowrap">{{ when($q['created_at'], 'short') }}</td>
<td><div class="row acts">
@if($made_ && $q['user_id'])<a class="btn btn-quiet btn-s" href="{{ url('/students/' . $q['user_id']) }}">@t('registration.open_student')</a>
@elseif(!$made_)<form method="post" action="{{ url('/students/requests/' . $q['id']) }}">@csrf<button class="btn btn-s" name="do" value="create">@t($has ? 'students.give' : 'students.create')</button></form>@endif
@if($q['status'] === 'new')<form method="post" action="{{ url('/students/requests/' . $q['id']) }}" data-confirm="@t('registration.ask_reject', ['name' => $q['name']])" data-note="@t('registration.reason')" data-yes="@t('registration.reject')">@csrf<button class="btn btn-quiet btn-s" name="do" value="reject">@t('registration.reject')</button></form>
@elseif(!$made_ || !$q['user_id'])<form method="post" action="{{ url('/students/requests/' . $q['id']) }}">@csrf<input type="hidden" name="show" value="handled"><button class="btn btn-quiet btn-s" name="do" value="reopen">@t('registration.reopen')</button></form>@endif
<form method="post" action="{{ url('/students/requests/' . $q['id']) }}" data-confirm="@t('registration.ask_delete', ['name' => $q['name']])" data-yes="@t('form.delete')">@csrf<input type="hidden" name="show" value="{{ $handled ? 'handled' : '' }}"><button class="btn btn-quiet btn-s" name="do" value="delete">@t('form.delete')</button></form>
</div></td></tr>
@endforeach
</tbody></table>
@include('partials/pager', ['page' => $page, 'more' => $more, 'path' => '/students/requests', 'query' => $handled ? ['show' => 'handled'] : []])
@endif
</div>
