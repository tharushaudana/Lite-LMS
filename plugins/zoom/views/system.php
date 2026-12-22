<section class="stack"><h2>@t('zoom.title')</h2>
<dl class="facts"><div><dt>@t('zoom.mode')</dt><dd>@t($live ? 'zoom.mode_live' : 'zoom.practice')</dd></div>
<div><dt>@t('zoom.credentials')</dt><dd>@t(!$live ? 'zoom.not_needed' : ($ready ? 'zoom.set' : 'zoom.not_set_short'))</dd></div>
<div><dt>@t('zoom.webhook_secret')</dt><dd>@t($webhook ? 'zoom.set' : 'zoom.not_set_short')</dd></div></dl>
<p class="small muted">@t('zoom.webhook_help')</p><pre class="message small">{{ full_url('/zoom/webhook') }}</pre></section>
