@php
$c = $_COOKIE[\Lite\Auth::cookieName('f')] ?? '';
$f = is_string($c) && $c !== '' ? json_decode((string)base64_decode(strtr($c, '-_', '+/')), true) : null;
if ($c !== '' && !headers_sent()) { setcookie(\Lite\Auth::cookieName('f'), '', ['expires' => 1, 'path' => '/', 'secure' => \Lite\App::https(), 'httponly' => true, 'samesite' => 'Lax']); }
@endphp
@if(is_array($f) && is_string($f[1] ?? null))
<p class="note flash note-{{ in_array($f[0], ['ok', 'warn', 'bad'], true) ? $f[0] : 'ok' }}" role="status">{{ $f[1] }}</p>
@endif
