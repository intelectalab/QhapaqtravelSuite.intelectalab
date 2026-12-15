@extends('documents.layout')

@section('styles')
    .stop { page-break-inside: avoid; margin-bottom: 10px; }
    .stop-head { width: 100%; }
    .stop-head td { padding: 0 0 5px; vertical-align: bottom; }
    .stop-time { width: 52px; }
    .stop-time span { display: inline-block; font-size: 10px; font-weight: bold; color: #fff; background: {{ $agency['accent'] }}; border-radius: 6px; padding: 2px 7px; }
    .stop-point { font-size: 10.5px; font-weight: bold; }
    .stop-point small { display: block; font-size: 7.5px; font-weight: normal; color: {{ \App\Domain\Documents\Support\DocumentFormat::tint($agency['ink'], 0.42) }}; }
    .stop-pax { text-align: right; white-space: nowrap; font-size: 9px; font-weight: bold; }
    .box { display: inline-block; width: 9px; height: 9px; border: 1px solid {{ $agency['ink'] }}; border-radius: 2px; vertical-align: middle; }
    .flag { display: inline-block; font-size: 6.5px; font-weight: bold; color: #fff; background: {{ $agency['accent'] }}; border-radius: 6px; padding: 0 5px; margin-left: 4px; vertical-align: middle; }
@endsection

@section('content')
    <h1>{{ $run['label'] }}</h1>
    <p class="lede">{{ $run['kind'] }} · {{ $run['reference'] }} · {{ $run['day'] }}@if ($run['language']) · {{ $run['language'] }}@endif</p>

    <table class="facts">
        <tr>
            <td><span class="label">Fecha</span><span class="value">{{ $run['date'] }}</span></td>
            <td><span class="label">Hora de inicio</span><span class="value">{{ $run['time'] ?? 'Por coordinar' }}</span></td>
            <td><span class="label">Pasajeros</span><span class="value">{{ $total }}@if ($crew['vehicle'] && $crew['vehicle']['capacity']) de {{ $crew['vehicle']['capacity'] }} asientos @endif</span></td>
            <td><span class="label">Paradas</span><span class="value">{{ count($stops) }} · {{ \App\Domain\Documents\Support\DocumentFormat::count($reservations, 'reserva', 'reservas') }}</span></td>
        </tr>
    </table>

    <table class="grid" style="margin-top: 12px">
        <tr>
            @foreach (['vehicle' => 'Vehículo', 'driver' => 'Conductor', 'guide' => 'Guía'] as $key => $title)
                <td style="width: 33.3%; {{ $loop->first ? 'padding-right: 4px' : ($loop->last ? 'padding-left: 4px' : 'padding: 0 4px') }}">
                    <div class="card">
                        <span class="label">{{ $title }}</span>
                        @if ($crew[$key])
                            <strong>{{ $crew[$key]['name'] }}</strong>
                            <div class="muted">
                                @if ($key === 'vehicle')
                                    {{ $crew[$key]['capacity'] ? $crew[$key]['capacity'].' asientos' : 'Capacidad sin registrar' }}
                                @else
                                    {{ $crew[$key]['phone'] ?? 'Sin teléfono' }}
                                @endif
                            </div>
                        @else
                            <strong class="muted">Sin asignar</strong>
                        @endif
                    </div>
                </td>
            @endforeach
        </tr>
    </table>

    @if ($over)
        <div class="note keep">Los pasajeros superan los asientos del vehículo. Revisa la salida antes de partir.</div>
    @endif

    @if (! empty($emergency))
        <div class="note brand keep" style="margin-top: 10px">
            <strong>Emergencias de {{ $agency['name'] }}: {{ $emergency }}</strong>@if ($run['meeting']) · punto de encuentro de la salida: {{ $run['meeting'] }}@endif
        </div>
    @elseif ($run['meeting'])
        <div class="note brand keep" style="margin-top: 10px">Punto de encuentro de la salida: {{ $run['meeting'] }}</div>
    @endif

    @if ($run['notes'])
        <div class="note">{{ $run['notes'] }}</div>
    @endif

    <h2><span></span>Lista de recojo</h2>
    @if ($stops === [])
        <p class="muted">La salida todavía no tiene reservas con pasajeros.</p>
    @else
        @foreach ($stops as $stop)
            <div class="stop">
                <table class="stop-head">
                    <tr>
                        <td class="stop-time"><span>{{ $stop['time'] ?? '--:--' }}</span></td>
                        <td class="stop-point">{{ $stop['point'] }}@if ($stop['address'])<small>{{ $stop['address'] }}</small>@endif</td>
                        <td class="stop-pax">{{ \App\Domain\Documents\Support\DocumentFormat::count($stop['pax'], 'sube', 'suben') }}</td>
                    </tr>
                </table>
                <div class="card">
                    <table class="list">
                        <tr><th style="width: 16px"></th><th>Pasajero</th><th style="width: 110px">Reserva</th><th style="width: 100px">Contacto</th></tr>
                        @foreach ($stop['reservations'] as $item)
                            @forelse ($item['passengers'] as $passenger)
                                <tr>
                                    <td><span class="box"></span></td>
                                    <td>{{ $passenger['name'] }}@if ($passenger['type'] !== 'ADT') <span class="muted">· {{ \App\Domain\Documents\Support\DocumentFormat::paxType($passenger['type']) }}</span>@endif @if ($passenger['attention'])<span class="flag">Atención</span>@endif</td>
                                    <td>@if ($loop->first)<strong>{{ $item['code'] }}</strong> <span class="muted">· {{ $item['pax'] }} pax</span>@endif</td>
                                    <td>@if ($loop->first){{ $item['contact'] ?? '' }}@endif</td>
                                </tr>
                            @empty
                                <tr>
                                    <td><span class="box"></span></td>
                                    <td class="muted">Nombres por confirmar</td>
                                    <td><strong>{{ $item['code'] }}</strong> <span class="muted">· {{ $item['pax'] }} pax</span></td>
                                    <td>{{ $item['contact'] ?? '' }}</td>
                                </tr>
                            @endforelse
                        @endforeach
                    </table>
                </div>
            </div>
        @endforeach
    @endif

    @if ($attention)
        <p class="small muted" style="margin-top: 6px">«Atención»: el pasajero tiene una indicación de alimentación o cuidado registrada. Consúltala en la app antes del servicio; esta hoja no la imprime.</p>
    @endif
@endsection
