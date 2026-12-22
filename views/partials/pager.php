@if($page > 1 || $more)<nav class="pager" aria-label="@t('pager.label')">
@if($page > 1)<a class="btn btn-quiet btn-s" href="{{ url($path, $query + ['page' => $page - 1]) }}">@icon('back')@t('pager.back')</a>@else<span></span>@endif
<span class="muted small num">@t('pager.page', ['n' => $page]){{ isset($of) ? " / $of" : '' }}</span>
@if($more)<a class="btn btn-quiet btn-s" href="{{ url($path, $query + ['page' => $page + 1]) }}">@t('pager.next')@icon('next')</a>@else<span></span>@endif
</nav>@endif
