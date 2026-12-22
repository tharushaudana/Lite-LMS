<div class="stack-l">
<header><h1>{{ $u['name'] }}</h1></header>
<dl class="facts">
@if($u['student_id'])<div><dt>@t('students.id')</dt><dd class="num">{{ $u['student_id'] }}</dd></div>@endif
<div><dt>@t('login.name')</dt><dd>{{ $u['username'] }}</dd></div>
@if($u['phone'])<div><dt>@t('students.phone')</dt><dd class="num">{{ \Lite\Phone::local($u['phone']) }}</dd></div>@endif
</dl>
@if(count(\Lite\App::cfg('langs')) > 1)<form method="post" action="{{ url('/language') }}" class="form">@csrf<input type="hidden" name="to" value="/account">
<div class="field"><label for="lang">@t('account.language')</label><div class="row"><select id="lang" name="lang" data-submit class="grow">@foreach(\Lite\App::cfg('langs') as $k => $n)<option value="{{ $k }}"{!! $k === \Lite\App::locale() ? ' selected' : '' !!}>{{ $n }}</option>@endforeach</select><noscript><button class="btn btn-quiet">@t('form.save')</button></noscript></div></div></form>@endif
@slot('account.panel', ['user' => $u])
<section class="stack"><h2>@t('account.security')</h2>
<div class="row account-acts"><a class="btn btn-quiet" href="{{ url('/account/password') }}">@icon('lock')@t('password.title')</a>
@if($devices > 1)<form method="post" action="{{ url('/account/sign-out-others') }}">@csrf<button class="btn btn-quiet">@t('account.others', ['n' => $devices - 1])</button></form>@endif
<form method="post" action="{{ url('/logout') }}">@csrf<button class="btn btn-quiet">@t('account.sign_out')</button></form></div></section>
</div>
