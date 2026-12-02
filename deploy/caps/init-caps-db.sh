#!/bin/sh
set -eu

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<-EOSQL
    CREATE EXTENSION IF NOT EXISTS postgis;
    CREATE SCHEMA IF NOT EXISTS centinela AUTHORIZATION "$POSTGRES_USER";
    ALTER DATABASE "$POSTGRES_DB" SET search_path TO centinela, public;
EOSQL
