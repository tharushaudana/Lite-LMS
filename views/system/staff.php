<div class="stack"><h1>@t('nav.system')</h1>@include('system/tabs', ['tab' => 'staff'])
@if($new)<div class="panel stack-s"><h2>{{ $new['user']['name'] }}</h2><p>@t('system.staff_password')</p><pre class="message" id="msg">{{ full_url('/login') }}
{{ $new['user']['username'] }}
{{ $new['password'] }}</pre><button class="btn btn-quiet" type="button" data-copy="#msg" data-done="@t('form.copied')">@icon('copy')@t('students.copy')</button></div>@endif
@if($error)<p class="note note-bad" role="alert">{{ $error }}</p>@endif
<ul class="items">@foreach($rows as $s)<li><div class="item"><span class="grow"><b>{{ $s['name'] }}</b><span class="muted small">{{ $s['username'] }}, @t("role.{$s['role']}")</span></span>
@if($s['id'] !== \Lite\Auth::user()['id'])<form method="post" action="{{ url('/system/staff') }}" data-confirm="@t('students.ask_password')" data-yes="@t('students.new_password')">@csrf<input type="hidden" name="user" value="{{ $s['id'] }}"><button class="btn btn-quiet btn-s" name="do" value="password">@t('students.new_password')</button></form>
@if($s['role'] === 'organiser')<form method="post" action="{{ url('/system/staff') }}" data-confirm="@t('students.ask_delete', ['name' => $s['name']])" data-word="DELETE" data-word-label="@t('form.type_delete')" data-yes="@t('form.delete')">@csrf<input type="hidden" name="user" value="{{ $s['id'] }}"><button class="btn btn-danger btn-s" name="do" value="delete">@t('form.delete')</button></form>@endif @endif</div></li>@endforeach</ul>
<h2>@t('system.add_staff')</h2>
<form class="form" method="post" action="{{ url('/system/staff') }}">@csrf
<div class="field"><label for="n">@t('students.name')</label><input id="n" name="name" maxlength="100" required></div>
<div class="field"><label for="u">@t('login.name')</label><input id="u" name="username" maxlength="60" pattern="[A-Za-z0-9._\-]{3,60}" autocapitalize="none" required></div>
<div class="field"><label for="e">@t('system.email')</label><input id="e" type="email" name="email" maxlength="120"></div>
<button class="btn">@t('system.add_staff')</button></form></div>
