{{-- The end of every page. Site config "footer" fills it; without it there is one line with the name and the languages.
     $slim: only that line (sign-in and other pages without navigation). $to: where to go after changing the language --}}
@php
$foot = \Lite\App::cfg('footer', []);
$href = static fn(string $l): string => str_starts_with($l, '/') ? url($l) : safe_url($l);
$out = static fn(string $l): string => preg_match('#^https?://#i', $l) ? ' target="_blank" rel="noopener"' : '';
$langs = \Lite\App::cfg('langs');
@endphp
<footer class="foot"><div class="foot-in">
@if(!$slim && !empty($foot['links']))
<div class="foot-top"><div class="foot-about">@if(\Lite\Assets::has((string)\Lite\App::cfg('logo')))<img src="{{ \Lite\Assets::url(\Lite\App::cfg('logo')) }}" alt="" height="40" loading="lazy">@endif
<p><b>{{ $foot['owner'] ?? \Lite\App::cfg('name') }}</b></p>@if(!empty($foot['about']))<p>@t($foot['about'])</p>@endif</div>
@foreach($foot['links'] as $title => $links)<nav aria-label="@t($title)"><h2>@t($title)</h2><ul>@foreach($links as $name => $l)<li><a href="{{ $href($l) }}"{!! $out($l) !!}>@t($name)</a></li>@endforeach</ul></nav>
@endforeach</div>
@endif
<div class="foot-end"><p>© {{ when(time(), 'Y') }} {{ $foot['owner'] ?? \Lite\App::cfg('name') }}</p>
@foreach($foot['small'] ?? [] as $name => $l)<a href="{{ $href($l) }}"{!! $out($l) !!}>@t($name)</a>@endforeach
@if(count($langs) > 1)<form method="post" action="{{ url('/language') }}" aria-label="@t('account.language')">@csrf<input type="hidden" name="to" value="{{ $to }}">@foreach($langs as $k => $n)<button class="link" name="lang" value="{{ $k }}" lang="{{ $k }}"{!! $k === \Lite\App::locale() ? ' aria-current="true"' : '' !!}>{{ $n }}</button>@endforeach</form>@endif
</div></div></footer>
