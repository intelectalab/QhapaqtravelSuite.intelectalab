@extends('documents.layout')

@section('content')
    <h1>Rooming list · {{ $list['hotel'] }}</h1>
    <p class="lede">{{ $list['reservation'] }}@if ($list['trip']) · {{ $list['trip'] }}@endif @if ($list['city']) · {{ $list['city'] }}@endif</p>

    <table class="facts">
        <tr>
            <td><span class="label">Ingreso</span><span class="value">{{ $list['check_in'] ?? 'Por definir' }}</span></td>
            <td><span class="label">Salida</span><span class="value">{{ $list['check_out'] ?? 'Por definir' }}</span></td>
            <td><span class="label">Noches</span><span class="value">{{ $list['nights'] }}</span></td>
            <td><span class="label">Habitaciones</span><span class="value">{{ $totals['rooms'] }} · {{ $totals['guests'] }} huéspedes</span></td>
        </tr>
    </table>

    <h2><span></span>Distribución de habitaciones</h2>
    @if (count($rooms) === 0)
        <p class="muted">La lista aún no tiene habitaciones.</p>
    @else
        <table class="list">
            <thead>
                <tr><th>Habitación</th><th>Tipo</th><th>Huéspedes</th><th>Estado</th></tr>
            </thead>
            <tbody>
                @foreach ($rooms as $room)
                    <tr>
                        <td>{{ $room['number'] }}</td>
                        <td class="muted">{{ $room['type'] }}</td>
                        <td>{{ count($room['guests']) === 0 ? 'Sin asignar' : implode(', ', $room['guests']) }}</td>
                        <td class="muted">{{ $room['status'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (count($warnings) > 0)
        <h2><span></span>Observaciones</h2>
        @foreach ($warnings as $warning)
            <div class="note">{{ $warning }}</div>
        @endforeach
    @endif

    <p class="muted small" style="margin-top: 18px">Versión {{ $list['version'] }}@if ($list['sent_at']) · enviada el {{ $list['sent_at'] }}@endif · generada el {{ $list['generated_at'] }}</p>
@endsection
