<?php

declare(strict_types=1);

namespace App\Domain\Landing\Fake;

use App\Domain\Integrations\Support\IntegrationReadiness;
use App\Domain\Landing\Contracts\RucLookup;
use App\Domain\Shared\Fiscal\Ruc;
use Illuminate\Support\Facades\DB;

final class FakeRucLookup implements RucLookup
{
    public const INACTIVE_MARK = '000';

    private const CITIES = ['Lima', 'Cusco', 'Arequipa', 'Puno', 'Trujillo', 'Piura', 'Iquitos', 'Huaraz', 'Ica', 'Tacna'];

    public function find(string $ruc): ?array
    {
        IntegrationReadiness::refuse('ruc');

        if (preg_match('/^(10|20)\d{9}$/', $ruc) !== 1 || ! $this->checksum($ruc)) {
            return null;
        }

        $known = DB::connection('pgsql_platform')->table('tenants')->where('ruc', $ruc)->first(['legal_name', 'fiscal_address']);
        $city = self::CITIES[(int) substr($ruc, -3) % count(self::CITIES)];
        $inactive = substr($ruc, 7, 3) === self::INACTIVE_MARK;

        return [
            'ruc' => $ruc,
            'legal_name' => $known->legal_name ?? (str_starts_with($ruc, '20') ? 'EMPRESA DE TURISMO '.substr($ruc, 2, 4).' S.A.C.' : 'CONTRIBUYENTE '.substr($ruc, 2, 8)),
            'address' => $known->fiscal_address ?? 'Av. Principal '.((int) substr($ruc, -4) % 900 + 100).', '.$city,
            'city' => $city,
            'status' => $inactive ? 'BAJA DE OFICIO' : 'ACTIVO',
            'condition' => $inactive ? 'NO HALLADO' : 'HABIDO',
            'active' => ! $inactive,
            'kind' => str_starts_with($ruc, '20') ? 'persona_juridica' : 'persona_natural',
            'source' => 'Padrón simulado (desarrollo)',
        ];
    }

    public static function checkDigit(string $first10): int
    {
        return Ruc::checkDigit($first10);
    }

    private function checksum(string $ruc): bool
    {
        return Ruc::hasValidCheckDigit($ruc);
    }
}
