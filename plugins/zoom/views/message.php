{{-- $id, $text: a ready message with its two buttons --}}
<pre class="message" id="{{ $id }}">{{ $text }}</pre>
<div class="row"><a class="btn btn-wa" href="{{ \Lite\WhatsApp::link(null, $text) }}" target="_blank" rel="noopener nofollow">@icon('chat')@t('students.send_wa')</a><button type="button" class="btn btn-quiet" data-copy="#{{ $id }}" data-done="@t('form.copied')">@icon('copy')@t('students.copy')</button></div>
