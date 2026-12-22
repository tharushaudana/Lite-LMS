<h1>@t($first ? 'password.first_title' : 'password.title')</h1>
@if($first)<p class="muted">@t('password.first_help')</p>@endif
<form class="form" method="post" action="{{ url('/account/password') }}">@csrf<input type="hidden" name="to" value="{{ $to ?? '' }}">
@if($error)<p class="note note-bad" role="alert">{{ $error }}</p>@endif
<input class="sr" type="text" name="username" value="{{ \Lite\Auth::user()['username'] }}" autocomplete="username" tabindex="-1" aria-hidden="true" readonly>
@if(!$first)<div class="field"><label for="c">@t('password.current')</label><input id="c" type="password" name="current" autocomplete="current-password" required></div>@endif
<div class="field"><label for="n">@t('password.new')</label><div class="pw"><input id="n" type="password" name="new" minlength="{{ $min }}" maxlength="200" autocomplete="new-password" required><button type="button" class="link" data-show-password>@t('login.show')</button></div><p class="hint">@t('password.hint', ['n' => $min])</p></div>
<div class="field"><label for="a">@t('password.again')</label><input id="a" type="password" name="again" maxlength="200" autocomplete="new-password" required></div>
<button class="btn btn-lg">@t('password.save')</button>
</form>
@if($first)<form method="post" action="{{ url('/logout') }}">@csrf<p><button class="link">@t('account.sign_out')</button></p></form>@endif
