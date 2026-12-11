<?php

declare(strict_types=1);

use App\Domain\Crm\Support\ClaimBookSealer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        app(ClaimBookSealer::class)->run(DB::connection());
    }

    public function down(): void {}
};
