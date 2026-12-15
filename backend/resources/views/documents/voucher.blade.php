@extends('documents.layout')

@php
    $t = fn (string $key, array $replace = []): string => \App\Domain\Documents\Support\DocumentFormat::text("voucher.{$key}", $replace, $locale ?? 'es');
    $c = fn (string $key): string => \App\Domain\Documents\Support\DocumentFormat::text("comun.{$key}", [], $locale ?? 'es');
@endphp

@if ($document['state'] === 'utilizado')
    @section('watermark', $t('marca_utilizado'))
@endif

@section('content')
    <h1>{{ $service['name'] }}</h1>
    <p class="lede">{{ $t('entrada', ['title' => $reservation['title'], 'code' => $reservation['code'], 'date' => $document['issued_at']]) }}</p>

    <table class="facts">
        <tr>
            <td><span class="label">{{ $t('fecha') }}</span><span class="value">{{ $service['date'] }}</span></td>
            <td><span class="label">{{ $t('hora') }}</span><span class="value">{{ $service['time'] ?? $t('por_coordinar') }}</span></td>
            <td><span class="label">{{ $c('pasajeros') }}</span><span class="value">{{ $service['pax'] }}</span></td>
            <td><span class="label">{{ $c('estado') }}</span><span class="value" style="color: {{ $agency['brand'] }}">{{ $document['status'] }}</span></td>
        </tr>
    </table>

    <table class="grid" style="margin-top: 12px">
        <tr>
            <td style="width: 50%; padding-right: 6px">
                <div class="card soft">
                    <table class="grid">
                        <tr>
                            <td style="vertical-align: top">
                                <span class="label">{{ $t('confirmacion') }}</span>
                                <div style="font-size: 15px; font-weight: bold; letter-spacing: 0.6px">{{ $service['confirmation'] ?? $t('pendiente') }}</div>
                                <span class="label" style="margin-top: 8px">{{ $t('verificacion') }}</span>
                                <div style="font-size: 10px; font-weight: bold; letter-spacing: 1px">{{ $document['verification'] }}</div>
                            </td>
                            <td style="width: 78px; vertical-align: top; text-align: right">
                                <img src="{{ $document['qr'] }}" alt="" style="width: 74px; height: 74px">
                            </td>
                        </tr>
                    </table>
                </div>
            </td>
            <td style="width: 50%; padding-left: 6px">
                <div class="card">
                    <span class="label">{{ $t('proveedor') }}</span>
                    <strong>{{ $provider['name'] }}</strong>@if ($provider['type']) <span class="muted">· {{ $provider['type'] }}</span>@endif
                    <div class="muted">{{ implode(' · ', array_filter([$provider['contact'], $provider['phone'], $provider['email']])) }}</div>
                    @if ($service['meeting'])
                        <span class="label" style="margin-top: 8px">{{ $t('encuentro') }}</span>
                        <div>{{ $service['meeting'] }}@if ($service['return'])<span class="muted"> · {{ $t('retorno', ['place' => $service['return']]) }}</span>@endif</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    @if (! empty($emergency))
        <div class="note brand keep" style="margin-top: 12px">
            <strong>{{ $t('emergencias', ['phone' => $emergency]) }}</strong> · {{ $t('emergencias_texto') }}
        </div>
    @endif

    @if ($crew !== [])
        <h2><span></span>{{ $t('equipo') }}</h2>
        <div class="card keep">
            <table class="list">
                @foreach ($crew as $member)
                    <tr><td style="width: 80px" class="muted">{{ $member['label'] }}</td><td><strong>{{ $member['name'] }}</strong></td><td class="num">{{ $member['phone'] ?? '' }}</td></tr>
                @endforeach
            </table>
        </div>
    @endif

    <h2><span></span>{{ $c('pasajeros') }}</h2>
    <div class="card keep">
        @if ($passengers === [])
            <p class="muted">{{ $t('sin_nombres', ['code' => $reservation['code']]) }}</p>
        @else
            <table class="list">
                <tr><th>{{ $t('nombre') }}</th><th style="width: 60px">{{ $t('tipo_pax') }}</th><th style="width: 120px">{{ $t('documento') }}</th></tr>
                @foreach ($passengers as $passenger)
                    <tr>
                        <td>{{ $passenger['name'] }}@if ($passenger['lead']) <span class="pill accent">{{ $t('titular') }}</span>@endif</td>
                        <td>{{ $passenger['type'] }}</td>
                        <td>{{ $passenger['document'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
    </div>

    @if ($diets !== [])
        <h2><span></span>{{ $t('cuidados') }}</h2>
        <div class="card keep">
            <ul class="bullets">
                @foreach ($diets as $passenger)
                    <li><strong>{{ $passenger['name'] }}:</strong> {{ $passenger['diet'] }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($inclusions)
        <h2><span></span>{{ $t('que_incluye') }}</h2>
        @include('documents.partials.inclusions', ['inclusions' => [$inclusions], 'showProduct' => false])
    @endif

    @if ($service['note'])
        <div class="note">{{ $service['note'] }}</div>
    @endif

    <div class="note brand keep" style="margin-top: 14px">
        @php
            $help = array_filter([
                $agency['phone'] ? $t('asistencia_telefono', ['agency' => $agency['name'], 'phone' => $agency['phone']]) : $t('asistencia', ['agency' => $agency['name']]),
                $agency['email'],
                $advisor ? $t('tu_asesor', ['name' => $advisor['name']]).($advisor['phone'] ? ' ('.$advisor['phone'].')' : '') : null,
            ]);
        @endphp
        {{ $t('presenta') }} {{ implode(' · ', $help) }}.
    </div>
@endsection
