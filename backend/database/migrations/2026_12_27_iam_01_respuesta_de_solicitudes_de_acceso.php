<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        DB::connection('pgsql_owner')->unprepared(<<<'SQL'
            alter table iam_access_requests add column if not exists resolution_note varchar(300);
            comment on column iam_access_requests.resolution_note is 'Respuesta de quien atendió: rol asignado o motivo del rechazo. La ve la persona que pidió el acceso.';
        SQL);
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('alter table iam_access_requests drop column if exists resolution_note');
    }
};
