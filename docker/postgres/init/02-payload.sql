select 'create role payload_role login password ''payload_local_only'' nobypassrls' where not exists (select 1 from pg_roles where rolname = 'payload_role') \gexec
select 'create database rutaslibres_cms owner payload_role' where not exists (select 1 from pg_database where datname = 'rutaslibres_cms') \gexec
revoke connect on database rutaslibres_cms from public;
grant connect on database rutaslibres_cms to payload_role;
\connect rutaslibres_cms
create schema if not exists payload authorization payload_role;
