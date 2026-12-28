{{ $heading }}

{!! $intro !!}

Razón Social anterior: {!! $request->previous_name !!}
Razón Social solicitada: {!! $request->name !!}
NIT anterior: {{ $request->previous_nit ?: '-' }}
NIT solicitado: {{ $request->nit }}
@if($note)

Motivo: {!! $note !!}
@endif

{{ $ctaLabel }}: {!! $ctaUrl !!}
