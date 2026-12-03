#!/bin/bash
set -euo pipefail

if [ -z "${PAYLOAD_DB_PASSWORD:-}" ]; then
  exit 0
fi

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" -v payload_password="$PAYLOAD_DB_PASSWORD" <<'SQL'
select format('create role payload_role login password %L nobypassrls', :'payload_password') where not exists (select 1 from pg_roles where rolname = 'payload_role') \gexec
select 'create database rutaslibres_cms owner payload_role' where not exists (select 1 from pg_database where datname = 'rutaslibres_cms') \gexec
revoke connect on database rutaslibres_cms from public;
grant connect on database rutaslibres_cms to payload_role;
\connect rutaslibres_cms
create schema if not exists payload authorization payload_role;
SQL
