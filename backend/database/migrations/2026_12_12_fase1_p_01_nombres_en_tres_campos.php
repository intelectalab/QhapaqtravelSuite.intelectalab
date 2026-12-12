<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLES = [
        'crm_leads' => ['name' => 'full_name', 'origin' => '', 'widen' => true],
        'crm_clients' => ['name' => 'name', 'origin' => 'country', 'widen' => false],
        'booking_passengers' => ['name' => 'full_name', 'origin' => 'nationality', 'widen' => true],
    ];

    private const QUIET_TRIGGERS = [
        'crm_leads' => ['trg_crm_leads_lock_version', 'trg_crm_leads_updated_at'],
        'crm_clients' => ['trg_crm_clients_updated_at'],
        'booking_passengers' => ['trg_booking_passengers_updated_at'],
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function app_person_name_hispanic(p_origin text) returns boolean
            language sql immutable as $$
                select p_origin is null or btrim(p_origin) = '' or lower(btrim(p_origin)) ~ '^(per|chil|argent|colomb|ecuat|bolivi|venez|urug|parag|m[eé]xic|espa|cub|domin|guatem|hondur|salvad|nicarag|costa|costarr|panam|puert)'
            $$;

            create or replace function app_person_name_split(p_full text, p_hispanic boolean, out given_names text, out paternal_surname text, out maternal_surname text)
            language plpgsql immutable as $$
            declare
                particles constant text[] := array['de', 'del', 'la', 'las', 'los', 'y', 'da', 'das', 'do', 'dos', 'di', 'van', 'von', 'der', 'den', 'le', 'du', 'mac'];
                second_names constant text[] := array['césar', 'cesar', 'alberto', 'antonio', 'carlos', 'josé', 'jose', 'maría', 'maria', 'luis', 'ángel', 'angel', 'manuel', 'andrés', 'andres', 'eduardo', 'fernando', 'javier', 'enrique', 'isabel', 'elena', 'fernanda', 'alejandra', 'gabriela', 'lucía', 'lucia', 'paola', 'pilar', 'teresa', 'victoria', 'daniel', 'david', 'felipe', 'francisco', 'gabriel', 'ignacio', 'jesús', 'jesus', 'jorge', 'juan', 'miguel', 'pablo', 'rafael', 'ricardo', 'sebastián', 'sebastian', 'alejandro', 'andrea', 'carmen', 'cristina', 'esther', 'inés', 'ines', 'jimena', 'alfonso', 'arturo', 'augusto', 'ernesto', 'gustavo', 'hugo', 'mario', 'raúl', 'raul', 'roberto', 'sergio', 'beatriz', 'carolina', 'claudia', 'daniela', 'fabiola', 'graciela', 'guadalupe', 'julia', 'luisa', 'lourdes', 'margarita', 'mercedes', 'milagros', 'mónica', 'monica', 'natalia', 'patricia', 'rocío', 'rocio', 'sofía', 'sofia', 'valentina', 'verónica', 'veronica', 'ximena', 'alexander', 'alexandra', 'emilio', 'ramón', 'ramon', 'renato', 'agustín', 'agustin', 'joaquín', 'joaquin', 'nicolás', 'nicolas', 'esteban', 'lorena', 'paula'];
                words text[];
                tokens text[] := '{}';
                pending text := '';
                word text;
                total int;
            begin
                words := regexp_split_to_array(btrim(regexp_replace(coalesce(p_full, ''), '\s+', ' ', 'g')), ' ');

                if words = array[''] then
                    return;
                end if;

                foreach word in array words loop
                    if lower(word) = any(particles) then
                        pending := pending || word || ' ';
                    else
                        tokens := tokens || (pending || word);
                        pending := '';
                    end if;
                end loop;

                if pending <> '' then
                    if coalesce(array_length(tokens, 1), 0) = 0 then
                        tokens := array[btrim(pending)];
                    else
                        tokens[array_length(tokens, 1)] := tokens[array_length(tokens, 1)] || ' ' || btrim(pending);
                    end if;
                end if;

                total := array_length(tokens, 1);

                if total = 1 then
                    given_names := tokens[1];
                elsif total = 2 then
                    given_names := tokens[1];
                    paternal_surname := tokens[2];
                elsif not coalesce(p_hispanic, true) then
                    given_names := array_to_string(tokens[1:total - 1], ' ');
                    paternal_surname := tokens[total];
                elsif total = 3 and lower(tokens[2]) = any(second_names) then
                    given_names := tokens[1] || ' ' || tokens[2];
                    paternal_surname := tokens[3];
                else
                    given_names := array_to_string(tokens[1:total - 2], ' ');
                    paternal_surname := tokens[total - 1];
                    maternal_surname := tokens[total];
                end if;

                given_names := left(given_names, 80);
                paternal_surname := left(paternal_surname, 60);
                maternal_surname := left(maternal_surname, 60);
            end
            $$;

            create or replace function app_person_name_sync() returns trigger
            language plpgsql as $$
            declare
                name_column constant text := tg_argv[0];
                origin_column constant text := nullif(tg_argv[1], '');
                current_row jsonb := to_jsonb(new);
                full_text text;
                parts_changed boolean;
                placeholder boolean;
                split record;
            begin
                if name_column = 'name' and current_row->>'kind' is distinct from 'persona' then
                    new.given_names := null;
                    new.paternal_surname := null;
                    new.maternal_surname := null;
                    return new;
                end if;

                new.given_names := nullif(btrim(regexp_replace(coalesce(new.given_names, ''), '\s+', ' ', 'g')), '');
                new.paternal_surname := nullif(btrim(regexp_replace(coalesce(new.paternal_surname, ''), '\s+', ' ', 'g')), '');
                new.maternal_surname := nullif(btrim(regexp_replace(coalesce(new.maternal_surname, ''), '\s+', ' ', 'g')), '');

                if tg_op = 'INSERT' then
                    parts_changed := new.given_names is not null;
                else
                    parts_changed := (new.given_names, new.paternal_surname, new.maternal_surname) is distinct from (old.given_names, old.paternal_surname, old.maternal_surname);
                end if;

                if parts_changed and new.given_names is not null then
                    new := jsonb_populate_record(new, jsonb_build_object(name_column, left(concat_ws(' ', new.given_names, new.paternal_surname, new.maternal_surname), 200)));
                    return new;
                end if;

                full_text := current_row->>name_column;
                placeholder := coalesce((current_row->>'is_placeholder')::boolean, false);

                if tg_op = 'UPDATE' and full_text is not distinct from (to_jsonb(old)->>name_column) and (new.given_names is not null or placeholder) then
                    return new;
                end if;

                if placeholder or full_text is null or full_text ~ '[0-9()\[\]@]' then
                    new.given_names := null;
                    new.paternal_surname := null;
                    new.maternal_surname := null;
                    return new;
                end if;

                select * into split from app_person_name_split(full_text, app_person_name_hispanic(case when origin_column is null then null else current_row->>origin_column end));
                new.given_names := split.given_names;
                new.paternal_surname := split.paternal_surname;
                new.maternal_surname := split.maternal_surname;

                return new;
            end
            $$;
            SQL);

        foreach (self::TABLES as $table => $config) {
            DB::statement("alter table {$table} add column given_names varchar(80), add column paternal_surname varchar(60), add column maternal_surname varchar(60)");

            if ($config['widen']) {
                DB::statement("alter table {$table} alter column {$config['name']} type varchar(200)");
            }

            $this->backfill($table, $config['name'], $config['origin']);
            DB::statement("create trigger trg_{$table}_person_name before insert or update on {$table} for each row execute function app_person_name_sync('{$config['name']}', '{$config['origin']}')");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => $config) {
            DB::statement("drop trigger if exists trg_{$table}_person_name on {$table}");
            DB::statement("alter table {$table} drop column if exists given_names, drop column if exists paternal_surname, drop column if exists maternal_surname");
        }

        DB::statement('drop function if exists app_person_name_sync()');
        DB::statement('drop function if exists app_person_name_split(text, boolean)');
        DB::statement('drop function if exists app_person_name_hispanic(text)');
    }

    private function backfill(string $table, string $nameColumn, string $origin): void
    {
        $origin = $origin === '' ? 'null::text' : "x.{$origin}::text";
        $placeholder = $table === 'booking_passengers' ? 't.is_placeholder' : 'false';
        $person = $table === 'crm_clients' ? "t.kind = 'persona'" : 'true';

        foreach (self::QUIET_TRIGGERS[$table] as $trigger) {
            DB::statement("alter table {$table} disable trigger {$trigger}");
        }

        DB::statement(<<<SQL
            update {$table} t
            set given_names = s.given_names, paternal_surname = s.paternal_surname, maternal_surname = s.maternal_surname
            from (select x.id, p.* from {$table} x cross join lateral app_person_name_split(x.{$nameColumn}, app_person_name_hispanic({$origin})) p) s
            where s.id = t.id and {$person} and not {$placeholder} and t.{$nameColumn} !~ '[0-9()\\[\\]@]'
            SQL);

        foreach (self::QUIET_TRIGGERS[$table] as $trigger) {
            DB::statement("alter table {$table} enable trigger {$trigger}");
        }
    }
};
