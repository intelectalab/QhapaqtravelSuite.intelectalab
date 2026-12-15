<?php

declare(strict_types=1);

namespace App\Domain\Operations\Support;

use App\Domain\Admin\Support\PgArray;
use App\Domain\Iam\Models\User;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Errors\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GuideSpecialties
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function list(): Collection
    {
        $usage = DB::table('ops_guides')->whereNull('deleted_at')->selectRaw('unnest(specialties) as id, count(*) as guides')->groupBy('id')->pluck('guides', 'id');
        $services = DB::table('catalog_services')->whereNull('deleted_at')->selectRaw('unnest(guide_specialties) as id, count(*) as services')->groupBy('id')->pluck('services', 'id');

        return DB::table('ops_guide_specialties')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'description'])
            ->map(fn (object $row): array => ['id' => (string) $row->id, 'name' => $row->name, 'description' => $row->description, 'guides' => (int) ($usage[$row->id] ?? 0), 'services' => (int) ($services[$row->id] ?? 0)]);
    }

    public function options(): array
    {
        return DB::table('ops_guide_specialties')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name'])
            ->map(fn (object $row): array => ['value' => (string) $row->id, 'label' => $row->name])->values()->all();
    }

    public function save(?string $id, array $data, User $actor): string
    {
        $name = trim((string) $data['name']);
        $description = filled($data['description'] ?? null) ? trim((string) $data['description']) : null;
        $current = $id === null ? null : $this->find($id);

        if (DB::table('ops_guide_specialties')->whereNull('deleted_at')->whereRaw('lower(name) = lower(?)', [$name])->when($id, fn ($query) => $query->where('id', '<>', $id))->exists()) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Ya existe una especialidad con ese nombre.', ['name' => ['Ya existe una especialidad con ese nombre.']]);
        }

        if ($current === null) {
            $id = (string) Str::uuid7();
            DB::table('ops_guide_specialties')->insert(['id' => $id, 'name' => $name, 'description' => $description, 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey()]);
            $this->audit->log('Especialidad de guía', $name, 'crear', null, $description);

            return $id;
        }

        DB::table('ops_guide_specialties')->where('id', $current->id)->update(['name' => $name, 'description' => $description, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        $this->audit->log('Especialidad de guía', $name, 'modificar', $current->name, $name);

        return (string) $current->id;
    }

    public function archive(string $id, User $actor): void
    {
        $current = $this->find($id);

        DB::transaction(function () use ($current, $actor): void {
            DB::table('ops_guide_specialties')->where('id', $current->id)->update(['deleted_at' => now(), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            DB::update('update ops_guides set specialties = array_remove(specialties, ?::uuid), updated_at = now() where ?::uuid = any(specialties)', [$current->id, $current->id]);
            DB::update('update catalog_services set guide_specialties = array_remove(guide_specialties, ?::uuid), updated_at = now() where ?::uuid = any(guide_specialties)', [$current->id, $current->id]);
        });
        $this->audit->log('Especialidad de guía', $current->name, 'eliminar', $current->name, null);
    }

    public function valid(array $ids): array
    {
        $wanted = array_values(array_unique(array_filter(array_map('strval', $ids), fn (string $id): bool => Str::isUuid($id))));

        if ($wanted === []) {
            return [];
        }

        $known = DB::table('ops_guide_specialties')->whereNull('deleted_at')->whereIn('id', $wanted)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

        if (count($known) !== count($wanted)) {
            throw ApiException::unprocessable('VALIDATION_ERROR', 'Elige especialidades de la lista de la agencia.', ['specialties' => ['Elige especialidades de la lista de la agencia.']]);
        }

        return $known;
    }

    public static function literal(array $ids): string
    {
        return '{'.implode(',', $ids).'}';
    }

    public static function ids(?string $raw): array
    {
        return array_values(array_filter(PgArray::parse($raw), fn (string $id): bool => Str::isUuid($id)));
    }

    public function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('ops_guide_specialties')->whereNull('deleted_at')->whereIn('id', $ids)->orderBy('name')->pluck('name')->all();
    }

    public function requiredFor(array $reservationServiceIds): array
    {
        $ids = array_values(array_filter($reservationServiceIds, fn (mixed $id): bool => is_string($id) && Str::isUuid($id)));

        if ($ids === []) {
            return [];
        }

        return DB::table('booking_reservation_services as s')->join('catalog_services as cs', 'cs.id', '=', 's.catalog_service_id')->whereIn('s.id', $ids)->pluck('cs.guide_specialties')
            ->flatMap(fn (mixed $raw): array => self::ids(is_string($raw) ? $raw : null))->unique()->values()
            ->pipe(fn (Collection $required): array => $required->isEmpty() ? [] : DB::table('ops_guide_specialties')->whereNull('deleted_at')->whereIn('id', $required->all())->pluck('id')->map(fn (mixed $id): string => (string) $id)->all());
    }

    public function candidates(array $languages, array $specialties): array
    {
        $names = DB::table('ops_guide_specialties')->whereNull('deleted_at')->pluck('name', 'id');

        return DB::table('ops_guides')->whereNull('deleted_at')->where('status', '<>', 'vacaciones')->orderBy('full_name')->get(['id', 'code', 'full_name', 'status', 'languages', 'specialties', 'rating'])
            ->map(function (object $guide) use ($languages, $specialties, $names): array {
                $spoken = PgArray::parse($guide->languages);
                $owned = self::ids($guide->specialties);
                $missingLanguages = array_values(array_diff($languages, $spoken));
                $missingSpecialties = array_values(array_diff($specialties, $owned));

                return [
                    'value' => (string) $guide->id,
                    'code' => $guide->code,
                    'label' => $guide->full_name,
                    'status' => $guide->status,
                    'languages' => $spoken,
                    'specialties' => collect($owned)->map(fn (string $id): ?string => $names[$id] ?? null)->filter()->values()->all(),
                    'missing_languages' => array_map(fn (string $code): string => ResourceDirectory::LANGUAGES[$code] ?? $code, $missingLanguages),
                    'missing_specialties' => collect($missingSpecialties)->map(fn (string $id): ?string => $names[$id] ?? null)->filter()->values()->all(),
                    'score' => (count($languages) - count($missingLanguages)) * 2 + (count($specialties) - count($missingSpecialties)) * 2 + ($guide->status === 'disponible' ? 1 : 0),
                    'match' => $missingLanguages === [] && $missingSpecialties === [],
                    'rating' => $guide->rating !== null ? (float) $guide->rating : null,
                ];
            })
            ->sortBy([fn (array $a, array $b): int => $b['score'] <=> $a['score'], fn (array $a, array $b): int => ($b['rating'] ?? 0) <=> ($a['rating'] ?? 0), fn (array $a, array $b): int => strcmp($a['label'], $b['label'])])
            ->values()->all();
    }

    private function find(string $id): object
    {
        if (! Str::isUuid($id)) {
            throw ApiException::notFound('La especialidad no existe.');
        }

        return DB::table('ops_guide_specialties')->whereNull('deleted_at')->where('id', $id)->first() ?? throw ApiException::notFound('La especialidad no existe.');
    }
}
