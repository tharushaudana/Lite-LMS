<form class="row mover" method="post" action="{{ url("/courses/{$c['id']}/move") }}">@csrf<input type="hidden" name="what" value="{{ $what }}"><input type="hidden" name="row" value="{{ $row }}">
@if(!$first)<button class="btn btn-quiet btn-s" name="dir" value="up" aria-label="@t('form.up')">@icon('up')</button>@endif
@if(!$last)<button class="btn btn-quiet btn-s" name="dir" value="down" aria-label="@t('form.down')">@icon('down')</button>@endif
</form>
