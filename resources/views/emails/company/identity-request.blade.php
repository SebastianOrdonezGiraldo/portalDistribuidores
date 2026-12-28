@extends('emails.layouts.base')

@section('title', $heading)
@section('preheader', $intro)
@section('heading', $heading)

@section('content')
    <p style="margin: 0 0 12px;">{{ $intro }}</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 14px 0 18px; border: 1px solid #e2e8f0; border-radius: 10px;">
        @foreach([
            'Razón Social anterior' => $request->previous_name,
            'Razón Social solicitada' => $request->name,
            'NIT anterior' => $request->previous_nit ?: '-',
            'NIT solicitado' => $request->nit,
        ] as $label => $value)
            <tr>
                <td style="padding: 10px 14px; {{ $loop->last ? '' : 'border-bottom: 1px solid #e2e8f0;' }} font-size: 13px; color: #475569;">{{ $label }}</td>
                <td style="padding: 10px 14px; {{ $loop->last ? '' : 'border-bottom: 1px solid #e2e8f0;' }} font-size: 13px; color: #0f172a;" align="right"><strong>{{ $value }}</strong></td>
            </tr>
        @endforeach
    </table>

    @if($note)
        <p style="margin: 0;"><strong>Motivo:</strong> {{ $note }}</p>
    @endif
@endsection

@section('cta')
    <a href="{{ $ctaUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 12px 18px; background-color: #36b1bb; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; border-radius: 8px;">
        {{ $ctaLabel }}
    </a>
@endsection
