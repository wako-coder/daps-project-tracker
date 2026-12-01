-- Local and CI database setup.
--
-- The application connects as tracker_app: an ordinary role that is neither a
-- superuser nor BYPASSRLS, so PostgreSQL's row-level security applies to it.
-- (The container's default "postgres" role is a superuser and would skip every
-- policy, which would make the isolation tests meaningless.)
CREATE ROLE tracker_app LOGIN PASSWORD 'tracker_app' NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;
CREATE DATABASE tracker OWNER tracker_app;
CREATE DATABASE tracker_test OWNER tracker_app;
