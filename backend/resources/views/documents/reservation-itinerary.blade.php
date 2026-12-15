@extends('documents.layout')

@php
    $t = fn (string $key, array $replace = []): string => \App\Domain\Documents\Support\DocumentFormat::text("itinerario.{$key}", $replace, $locale ?? 'es');
    $c = fn (string $key): string => \App\Domain\Documents\Support\DocumentFormat::text("comun.{$key}", [], $locale ?? 'es');
@endphp

@section('content')
    <h1>{{ $trip['title'] }}</h1>
    <p class="lede">{{ $t('entrada', ['code' => $document['code'], 'date' => $document['updated_on']]) }}</p>

    <table class="facts">
        <tr>
            <td><span class="label">{{ $t('fechas') }}</span><span class="value">{{ $trip['dates'] }}</span></td>
            <td><span class="label">{{ $t('duracion') }}</span><span class="value">{{ $trip['duration'] }}</span></td>
            <td><span class="label">{{ $t('viajeros') }}</span><span class="value">{{ $trip['travellers'] }}</span></td>
            <td><span class="label">{{ $c('estado') }}</span><span class="value" style="color: {{ $agency['brand'] }}">{{ $document['status'] }}</span></td>
        </tr>
    </table>

    <h2><span></span>{{ $t('dia_a_dia') }}</h2>
    @if ($days === [])
        <p class="muted">{{ $t('en_preparacion') }}</p>
    @else
        @include('documents.partials.itinerary', ['days' => $days])
    @endif

    <h2><span></span>{{ $t('contactos') }}</h2>
    @include('documents.partials.parties', ['clientLabel' => $t('titular')])
    <div class="note brand keep" style="margin-top: 10px">
        {{ $t('imprevistos', ['agency' => $agency['name'], 'phone' => $agency['phone'] ? $t('al_telefono', ['phone' => $agency['phone']]) : '', 'email' => $agency['email'], 'code' => $document['code']]) }}
    </div>
@endsection
