{{-- Text with a lead and the rest behind one tap. $lead, $rest: from split_lead(). $more: words to open it. $muted: quieter colour --}}
@if($lead !== '')<div class="text{{ empty($muted) ? '' : ' muted' }}">{!! $lead !!}</div>@endif
@if($rest !== '')<details class="more"><summary>{{ $more }}</summary><div class="text{{ empty($muted) ? '' : ' muted' }}">{!! $rest !!}</div></details>@endif
