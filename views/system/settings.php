<div class="stack"><h1>@t('nav.system')</h1>@include('system/tabs', ['tab' => 'settings'])
@if(!$groups)<p class="empty">@t('system.no_settings')</p>@else
<form class="form" method="post" action="{{ url('/system/settings') }}">@csrf
@foreach($groups as $g => $fields)<fieldset class="stack"><h2>{{ $plugins[$g]['title'] ?? $g }}</h2>
@foreach($fields as $key => $s)@php $n = strtr($key, '.', '_'); @endphp<div class="field"><input type="hidden" name="has[{{ $key }}]" value="1">
@if($s['type'] === 'bool')<label class="check"><input type="checkbox" name="{{ $n }}" value="1"{!! $s['value'] ? ' checked' : '' !!}><span>@t($s['label'])</span></label>
@else<label for="{{ $n }}">@t($s['label'])</label>
@if($s['type'] === 'lines')<textarea id="{{ $n }}" name="{{ $n }}" rows="4">{{ implode("\n", (array)$s['value']) }}</textarea>
@elseif($s['type'] === 'textarea')<textarea id="{{ $n }}" name="{{ $n }}" rows="5">{{ $s['value'] }}</textarea>
@else<input id="{{ $n }}" name="{{ $n }}" type="{{ $s['type'] === 'int' ? 'number' : 'text' }}" value="{{ $s['value'] }}">@endif @endif
@if(!empty($s['hint']))<p class="hint">@t($s['hint'])</p>@endif</div>@endforeach</fieldset>@endforeach
<button class="btn">@t('form.save')</button></form>@endif</div>
