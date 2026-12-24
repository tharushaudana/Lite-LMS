{{-- One student: the wide button changes paid / not paid, the small one takes the slip. Sent again by itself after each change. --}}
@php $phone = \Lite\Phone::local($u['phone']); @endphp
<li id="u{{ $u['id'] }}" data-paid="{{ $u['paid'] }}" data-find="{{ mb_strtolower($u['student_id'] . ' ' . $u['name'] . ' ' . $phone) }}"><form class="pay-row" method="post" enctype="multipart/form-data" action="{{ url('/payments/' . $d['id']) }}" data-pay>@csrf<input type="hidden" name="user" value="{{ $u['id'] }}">
<button class="pay-tick" name="paid" value="{{ $u['paid'] ? 0 : 1 }}" aria-pressed="{{ $u['paid'] ? 'true' : 'false' }}"@if($u['paid']) data-title="@t('payments.undo')" data-confirm="@t('payments.ask_undo', ['name' => $u['name']])" data-yes="@t('payments.undo')"@endif>
<span class="pay-box">@icon('check')</span><span class="grow"><b>{{ $u['name'] }}</b><span class="muted small num">{{ $u['student_id'] }}@if($phone), {{ $phone }}@endif</span>@if($u['access'] !== 'active' || $u['account'] !== 'active')<span class="small pay-warn">@t('payments.no_access')</span>@endif</span>
<span class="tag{{ $u['paid'] ? ' tag-good' : '' }}">@t($u['paid'] ? 'payments.paid' : 'payments.unpaid')</span></button>
@if($u['slip'] !== '')<a class="btn btn-quiet btn-s pay-slip has-slip" href="{{ url("/payments/{$d['id']}/{$u['id']}") }}" aria-label="@t('payments.open_slip', ['name' => $u['name']])">@icon('file')@t('payments.slip')</a>
@else<label class="btn btn-quiet btn-s pay-slip" title="@t('payments.attach')">@icon('clip')@t('payments.slip')<input class="sr" type="file" name="slip" accept="{{ implode(',', \LitePlugin\Payments\Slips::TYPES) }}" data-submit aria-label="@t('payments.attach_for', ['name' => $u['name']])"></label>@endif
</form></li>
