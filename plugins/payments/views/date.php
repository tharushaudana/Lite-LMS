<a class="crumb" href="{{ url('/payments/course/' . $d['course_id']) }}">@icon('back'){{ $d['code'] }}</a>
<header><h1>{{ \LitePlugin\Payments\Pages::day($d['day']) }}</h1></header>
@if(!$rows)<p class="empty">@t('payments.no_students')</p>@else
<div class="pay-bar"><p class="num" role="status"><b data-pay-count>{{ $paid }}</b> @t('payments.of_paid', ['n' => count($rows)])</p>
<input type="search" data-pay-find placeholder="@t('payments.find')" aria-label="@t('payments.find')" autocomplete="off" enterkeyhint="search">
<select data-pay-show aria-label="@t('payments.show')"><option value="">@t('payments.all')</option><option value="0">@t('payments.unpaid')</option><option value="1">@t('payments.paid')</option></select></div>
<ul class="items pay" data-fail="@t('payments.failed')">@foreach($rows as $u)@include('payments::row', ['d' => $d, 'u' => $u])@endforeach</ul>
<p class="empty" data-pay-none hidden>@t('payments.nobody')</p>@endif
<div class="pay-end stack">
@if($classes)<p>@t('payments.used_by') @foreach($classes as $k)<a href="{{ url('/zoom/' . $k['id']) }}">{{ $k['title'] }}, {{ when($k['starts_at'], 'short') }}</a> @endforeach</p><p class="muted small">@t('payments.used_help')</p>
@else<p class="muted">@t('payments.next_step')</p>@endif
<div class="row"><a class="btn btn-quiet" href="{{ url('/zoom/new', ['course' => $d['course_id']]) }}">@icon('video')@t('payments.new_class')</a>
@if(!$classes)<form method="post" action="{{ url("/payments/{$d['id']}/delete") }}" data-confirm="@t('payments.ask_delete', ['day' => \LitePlugin\Payments\Pages::day($d['day'])])" data-word="DELETE" data-word-label="@t('form.type_delete')" data-title="@t('payments.delete_date')" data-yes="@t('form.delete')">@csrf<button class="btn btn-danger">@t('payments.delete_date')</button></form>@endif</div></div>
