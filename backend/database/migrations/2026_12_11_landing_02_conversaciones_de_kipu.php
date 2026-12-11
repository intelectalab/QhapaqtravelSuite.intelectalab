<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            create table platform_landing_chat_sessions (
                id uuid not null default app_uuid_v7(),
                code varchar(12) not null,
                token_hash char(64) not null,
                visitor_hash char(64) not null,
                page varchar(120),
                messages jsonb not null default '[]'::jsonb check (jsonb_typeof(messages) = 'array'),
                questions smallint not null default 0 check (questions >= 0),
                last_intent varchar(16),
                handoff_requested_at timestamptz,
                handoff_notified_at timestamptz,
                lead_code varchar(20),
                rating smallint check (rating is null or rating between 1 and 5),
                tokens_in integer not null default 0 check (tokens_in >= 0),
                tokens_out integer not null default 0 check (tokens_out >= 0),
                cost_usd numeric(12, 4) not null default 0 check (cost_usd >= 0),
                model varchar(80),
                last_message_at timestamptz not null default now(),
                created_at timestamptz not null default now(),
                updated_at timestamptz not null default now(),
                constraint pk_platform_landing_chat_sessions primary key (id),
                constraint uq_platform_landing_chat_sessions_code unique (code),
                constraint uq_platform_landing_chat_sessions_token unique (token_hash)
            );
            create index ix_platform_landing_chat_sessions_last on platform_landing_chat_sessions (last_message_at);
            create index ix_platform_landing_chat_sessions_created on platform_landing_chat_sessions (created_at desc);
            create sequence if not exists platform_landing_chat_sessions_code_seq;
            create trigger trg_platform_landing_chat_sessions_updated_at before update on platform_landing_chat_sessions for each row execute function app_set_updated_at();
            comment on table platform_landing_chat_sessions is '[Spec 25 §3 chat-sessions] Conversaciones del chatbot Kipu de la landing (LND-15 y LND-16): visitante con hash diario, mensajes, paso a persona, lead y consumo de OpenAI. PurgeChatSessions las borra a los 90 días (configurable).';
            comment on column platform_landing_chat_sessions.token_hash is '[Spec 25 LND-15] SHA-256 del identificador de conversación que guarda el navegador; el identificador nunca se guarda en claro.';
            comment on column platform_landing_chat_sessions.lead_code is '[Spec 25 §3 leads] Código de platform_demo_requests cuando la persona dejó sus datos desde el chat.';

            alter table platform_landing_chat_sessions disable row level security;
            revoke all on platform_landing_chat_sessions from app_role;
            grant select, insert, update, delete on platform_landing_chat_sessions to platform_role;
            grant usage, select on sequence platform_landing_chat_sessions_code_seq to platform_role;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            drop table if exists platform_landing_chat_sessions;
            drop sequence if exists platform_landing_chat_sessions_code_seq;
            SQL);
    }
};
