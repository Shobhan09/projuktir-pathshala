{!! $texts['subject'] !!}

{!! implode('', $hello) !!}

{!! $texts['text'] !!}

@foreach ($rows as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach
@foreach ($steps as $step)
{{ $number($loop->iteration) }}. {!! $step !!}
@endforeach

{!! $texts['button'] !!}: {!! $link !!}

@isset($texts['note'])
{!! $texts['note'] !!}

@endisset
@if ($ways)
{!! $texts['help'] !!}
@foreach ($ways as $way)
{!! $way['title'] !!}: {!! $way['text'] !!}
@endforeach

@endif
{!! config('mail.from.name') !!}
{!! $website !!}
