<a class="crumb" href="{{ url('/students') }}">@icon('back')@t('nav.students')</a>
<div class="stack-l">
<header><h1>{{ $s['name'] }}</h1><p class="muted num">{{ $s['student_id'] }}</p></header>
@if($login)@include('partials/login-box', ['login' => $login])@endif
<dl class="facts"><div><dt>@t('students.phone')</dt><dd class="num">@if($s['phone'])<a href="{{ \Lite\WhatsApp::link($s['phone'], '') }}" target="_blank" rel="noopener">{{ \Lite\Phone::local($s['phone']) }}</a>@else-@endif</dd></div>
<div><dt>@t('login.name')</dt><dd>{{ $s['username'] }}</dd></div>
<div><dt>@t('students.registered')</dt><dd>{{ when($s['created_at'], 'date') }}</dd></div>
<div><dt>@t('students.last_seen')</dt><dd>{{ $s['last_login_at'] ? when(max($s['last_seen_at'], $s['last_login_at']), 'short') : t('students.never') }}</dd></div></dl>
<section><h2>@t('students.access')</h2><ul class="items">
@foreach($courses as $c)<li><div class="item"><span class="grow"><b>{{ $c['title'] }}</b><span class="muted small">{{ $c['code'] }}</span></span>
@if($c['status'])<span class="tag {{ $c['status'] === 'active' ? 'tag-good' : 'tag-warn' }}">@t("students.{$c['status']}")</span>@endif
@php $do = $c['status'] === 'active' ? 'revoke' : ($c['status'] === 'revoked' ? 'restore' : 'give'); @endphp
<form method="post" action="{{ url('/students/' . $s['id']) }}"@if($do !== 'give') data-confirm="@t("students.ask_$do", ['name' => $s['name'], 'course' => $c['code']])" data-note="@t('students.note')" data-yes="@t("students.$do")"@endif>@csrf<input type="hidden" name="course" value="{{ $c['id'] }}"><button class="btn btn-quiet btn-s" name="do" value="{{ $do }}">@t("students.$do")</button></form></div></li>@endforeach
</ul></section>
@slot('student.panel', ['student' => $s])
@if($log)<section><h2>@t('students.history')</h2><ul class="items">@foreach($log as $l)<li><div class="item"><span class="grow"><b>@t('log.' . $l['action'])@if($l['code']) {{ $l['code'] }}@endif</b><span class="muted small">{{ when($l['at']) }}@if($l['actor']), {{ $l['actor'] }}@endif</span>@if($l['note'])<span class="muted small">{{ $l['note'] }}</span>@endif</span></div></li>@endforeach</ul></section>@endif
<section class="stack"><h2>@t('students.account')</h2>
<form class="form" method="post" action="{{ url('/students/' . $s['id']) }}">@csrf
<div class="field"><label for="n">@t('students.name')</label><input id="n" name="name" value="{{ $s['name'] }}" maxlength="100" required></div>
<div class="field"><label for="ph">@t('students.phone')</label><input id="ph" name="phone" type="tel" value="{{ \Lite\Phone::local($s['phone']) }}" required></div>
<button class="btn btn-quiet" name="do" value="save">@t('form.save')</button></form>
<div class="row"><form method="post" action="{{ url('/students/' . $s['id']) }}" data-confirm="@t('students.ask_password')" data-yes="@t('students.new_password')">@csrf<button class="btn btn-quiet" name="do" value="password">@icon('lock')@t('students.new_password')</button></form>
<form method="post" action="{{ url('/students/' . $s['id']) }}" data-confirm="@t('students.ask_delete', ['name' => \Lite\Users::label($s)])" data-word="DELETE" data-word-label="@t('form.type_delete')" data-yes="@t('form.delete')">@csrf<button class="btn btn-danger" name="do" value="delete">@t('students.delete')</button></form></div></section>
</div>
