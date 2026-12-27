<a class="crumb" href="{{ url("/courses/{$c['id']}/recordings") }}">@icon('back')@t('zoom.recordings')</a>
<div class="stack"><header><h1>{{ $rec['title'] }}</h1><p class="muted">{{ $c['code'] }}, {{ when($rec['started_at'], 'D, j M Y') }}, {{ \LitePlugin\Zoom\Recordings::length((int)$rec['seconds']) }}@if($staff && !$rec['published_at']) <span class="tag tag-warn">@t('zoom.rec_draft')</span>@endif</p></header>
@if($src)<div class="zoom-player{{ $phone ? ' is-phone' : '' }}"><iframe src="{{ $src }}" title="{{ $rec['title'] }}" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen referrerpolicy="no-referrer"></iframe>@if($phone)<div class="zoom-load" role="status" data-cover hidden><i></i>@t('zoom.player_loading')</div>@endif@if($phone && !$alone)<b class="zoom-tap" aria-hidden="true">@t('zoom.player_tap')</b>@endif</div>
@if($phone)<p>@t($alone ? 'zoom.player_alone' : 'zoom.player_tap_help')</p>@endif
<p class="muted small">@t('zoom.player_hint')</p>
@else<p class="note note-warn">@t('zoom.player_practice')</p>@endif
@if(\Lite\Auth::atLeast('admin'))<p><a class="btn btn-quiet btn-s" href="{{ url('/zoom/files/' . $rec['id']) }}" rel="nofollow">@icon('download')@t('zoom.download')</a></p>@endif</div>
