<?php

declare(strict_types=1);

use App\Domain\Booking\Support\PassengerDocument;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const QUIET_TRIGGERS = ['trg_booking_passengers_updated_at', 'trg_booking_passengers_person_name'];

    public function up(): void
    {
        $this->transform(fn (string $value): ?string => PassengerDocument::seal($value), fn (string $value): bool => ! PassengerDocument::sealed($value));
        DB::statement("alter table booking_passengers add constraint ck_booking_passengers_doc_number_sealed check (doc_number is null or doc_number like 'kc1:%')");
    }

    public function down(): void
    {
        DB::statement('alter table booking_passengers drop constraint if exists ck_booking_passengers_doc_number_sealed');
        $this->transform(fn (string $value): ?string => PassengerDocument::open($value), fn (string $value): bool => PassengerDocument::sealed($value));
    }

    private function transform(Closure $transform, Closure $applies): void
    {
        foreach (self::QUIET_TRIGGERS as $trigger) {
            DB::statement("alter table booking_passengers disable trigger {$trigger}");
        }

        DB::table('booking_passengers')->whereNotNull('doc_number')->select(['id', 'doc_number'])->orderBy('id')->chunkById(500, function ($rows) use ($transform, $applies): void {
            foreach ($rows as $row) {
                $value = (string) $row->doc_number;

                if (trim($value) === '') {
                    DB::table('booking_passengers')->where('id', $row->id)->update(['doc_number' => null]);

                    continue;
                }

                if ($applies($value)) {
                    DB::table('booking_passengers')->where('id', $row->id)->update(['doc_number' => $transform($value)]);
                }
            }
        });

        foreach (self::QUIET_TRIGGERS as $trigger) {
            DB::statement("alter table booking_passengers enable trigger {$trigger}");
        }
    }
};
