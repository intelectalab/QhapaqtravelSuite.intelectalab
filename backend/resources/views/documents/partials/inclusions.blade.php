@php($ct = fn (string $key): string => \App\Domain\Documents\Support\DocumentFormat::text("comun.{$key}", [], $locale ?? 'es'))
@foreach ($inclusions as $group)
    <div class="card keep" style="margin-bottom: 8px">
        @if ($showProduct ?? true)
            <h3>{{ $group['product'] }}</h3>
        @endif
        <table class="grid">
            <tr>
                <td style="width: 50%; padding-right: 10px">
                    <span class="label">{{ $ct('incluye') }}</span>
                    @if ($group['include'] === [])
                        <span class="muted">{{ $ct('sin_inclusiones') }}</span>
                    @else
                        <ul class="bullets">
                            @foreach ($group['include'] as $text)
                                <li>{{ $text }}</li>
                            @endforeach
                        </ul>
                    @endif
                </td>
                <td style="width: 50%; padding-left: 10px">
                    <span class="label">{{ $ct('no_incluye') }}</span>
                    @if ($group['exclude'] === [])
                        <span class="muted">{{ $ct('sin_exclusiones') }}</span>
                    @else
                        <ul class="bullets">
                            @foreach ($group['exclude'] as $text)
                                <li class="muted">{{ $text }}</li>
                            @endforeach
                        </ul>
                    @endif
                </td>
            </tr>
        </table>
    </div>
@endforeach
