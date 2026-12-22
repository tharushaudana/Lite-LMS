{{-- $login: kind, password, text, link --}}
<section class="panel stack" id="login-box"><h2>@t("students.box_{$login['kind']}")</h2>
<p>@t($login['kind'] === 'existing' ? 'students.box_help_existing' : 'students.box_help')</p>
<pre class="message" id="msg">{{ $login['text'] }}</pre>
<div class="row"><a class="btn btn-wa" href="{{ $login['link'] }}" target="_blank" rel="noopener nofollow">@icon('chat')@t('students.send_wa')</a><button type="button" class="btn btn-quiet" data-copy="#msg" data-done="@t('form.copied')">@icon('copy')@t('students.copy')</button></div></section>
