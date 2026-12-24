{{-- "Who can join" in the class form. Each course has its own list of dates (pay_date_<course>); the course select shows the right one. --}}
<div class="field"><label for="who">@t('payments.who')</label><select id="who" name="who" data-switch="who"><option value="paid">@t('payments.who_paid')</option><option value="all"{!! $who === 'all' ? ' selected' : '' !!}>@t('payments.who_all')</option></select></div>
<div data-when="who:paid">@foreach($courses as $id => $code)@php $sel = (int)($post["pay_date_$id"] ?? $now); @endphp
<div class="field{{ empty($dates[$id]) ? '' : ' pay-for' }}"{!! $new ? ' data-when="course:' . (int)$id . '"' : '' !!}>
@if(!empty($dates[$id]))<label for="pd{{ $id }}">@t('payments.for_day')@if($new) <span class="muted">{{ $code }}</span>@endif</label><select id="pd{{ $id }}" name="pay_date_{{ $id }}">@foreach($dates[$id] as $x)<option value="{{ $x['id'] }}"{!! $x['id'] === $sel ? ' selected' : '' !!}>{{ \LitePlugin\Payments\Pages::day($x['day']) }}, @t('payments.n_paid', ['n' => $x['paid']])</option>@endforeach</select>
<p class="hint">@t('payments.for_hint')</p>
@else<p class="note note-warn">@t('payments.need_date', ['course' => $code])@if($admin) <a href="{{ url('/payments/course/' . $id) }}">@t('payments.go_add')</a>@endif</p>@endif</div>
@endforeach</div>
