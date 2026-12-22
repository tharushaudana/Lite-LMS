<div class="player-bar">
  <a class="btn btn-quiet btn-s" href="{{ url('/courses/' . $c['id']) }}#s{{ $i['section_id'] }}">@icon('back')<span>{{ $c['code'] }}</span></a>
  <b class="grow">{{ $i['title'] }}</b>
  <button class="btn btn-quiet btn-s" type="button" data-fullscreen="#deck">@icon('full')<span>@t('player.full')</span></button>
</div>
<iframe id="deck" src="{{ $src }}" title="{{ $i['title'] }}" allow="fullscreen; autoplay" allowfullscreen></iframe>
