<div class="stack">
<h1>@t("error.$status")</h1>
<p>{{ $message ?: t("error.{$status}_help") }}</p>
@if($ref)<p class="muted small">@t('error.ref') <span class="num">{{ $ref }}</span></p>@endif
<p><a class="btn" href="{{ url('/') }}">@t('error.home')</a></p>
</div>
