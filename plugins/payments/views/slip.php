<a class="crumb" href="{{ url('/payments/' . $d['id']) }}#u{{ $u['id'] }}">@icon('back'){{ \LitePlugin\Payments\Pages::day($d['day']) }}</a>
@php $file = url("/payments/{$d['id']}/{$u['id']}/file"); @endphp
<div class="stack">
<header><h1>{{ $u['name'] }}</h1><p class="muted num">{{ $u['student_id'] }}, {{ $d['code'] }}</p></header>
<p><span class="tag{{ $u['paid'] ? ' tag-good' : '' }}">@t($u['paid'] ? 'payments.paid' : 'payments.unpaid')</span>@if($u['marked_at']) <span class="muted small">{{ when($u['marked_at'], 'short') }}{{ $u['marker'] ? ', ' . $u['marker'] : '' }}</span>@endif</p>
@if($u['slip'] === '')<p class="empty">@t('payments.slip_empty')</p>
@elseif(\LitePlugin\Payments\Slips::isImage($u['slip']))<a class="pay-pic" href="{{ $file }}" target="_blank"><img class="pay-img" src="{{ $file }}" alt="@t('payments.slip')"></a>
@else<p><a class="btn" href="{{ $file }}" target="_blank">@icon('file')@t('payments.open_pdf')</a></p>@endif
<form class="form" method="post" enctype="multipart/form-data" action="{{ url('/payments/' . $d['id']) }}">@csrf<input type="hidden" name="user" value="{{ $u['id'] }}"><input type="hidden" name="back" value="slip">
<div class="field"><label for="slip">@t($u['slip'] === '' ? 'payments.attach' : 'payments.replace')</label><input id="slip" type="file" name="slip" accept="{{ implode(',', \LitePlugin\Payments\Slips::TYPES) }}" required><p class="hint">@t('payments.slip_hint')</p></div>
<button class="btn btn-quiet">@t('form.save')</button></form>
@if($u['slip'] !== '')<form method="post" action="{{ url("/payments/{$d['id']}/{$u['id']}/remove") }}" data-confirm="@t('payments.ask_remove')" data-title="@t('payments.remove')" data-yes="@t('payments.remove')">@csrf<button class="btn btn-danger">@t('payments.remove')</button></form>@endif
</div>
