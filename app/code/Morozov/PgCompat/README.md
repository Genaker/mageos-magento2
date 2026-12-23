# Postgento (`Morozov_PgCompat`)

This is a fork of Kirill Morozov’s Magento PostgreSQL compatibility module (`Morozov_PgCompat`). It is a PostgreSQL adapter for Magento Open Source / [Mage-OS](https://github.com/mage-os/mageos-magento2). Magento still runs on MySQL by default; this module adds a native Postgres engine selected from `env.php` (`db/connection/default/engine`).

## Why Postgres instead of Magento’s MySQL

Magento treats the database as a dumb InnoDB store plus a separate OpenSearch cluster. Postgres is a platform Magento can actually grow into:

- **Search in the database** — [ParadeDB](https://www.paradedb.com/) (BM25 / `pg_search`) and `pg_trgm` / full text, instead of keeping Elasticsearch/OpenSearch as a mandatory second brain for catalog search.
- **GIS** — [PostGIS](https://postgis.net/) for store locators, delivery zones, and geo inventory. MySQL’s spatial types are a thin afterthought.
- **Procedures in real languages** — PL/pgSQL, PL/Python, PL/v8, SQL/PSM. Magento’s MySQL stored-routine story is `DELIMITER //` and pain.
- **Extensions** — `citext`, `pg_trgm`, `pgvector`, `uuid-ossp`, foreign data wrappers, logical replication. Install an extension; don’t wait for a Magento module to reinvent it in PHP.
- **Admin that isn’t MySQL Workbench / phpMyAdmin** — [pgAdmin](https://www.pgadmin.org/), `psql`, and a query planner you can read. Magento’s MySQL tooling is the 2009 LAMP leftover.

MySQL stays supported so existing shops don’t break. Postgres is the reason this module exists.

## How it works with core

This branch already contains the portable SQL the module needs, so there are no patch files to apply:

- Core call sites use `AdapterInterface` methods and `SqlDialectInterface` instead of MySQL-only SQL. `Pdo\Mysql` and
  `DB\Adapter\Pdo\Postgres` both implement the dialect interface.
- `registration.php` registers the Postgres connection with `ConnectionAdapterRegistrar`, so `setup:install` can use it
  before module configuration is loaded.
- MySQL-only session settings (`max_heap_table_size`, `max_allowed_packet`, `UNIQUE_CHECKS`) are skipped on Postgres by
  plugins under `Compat/` and by the adapter.

- `ON UPDATE CURRENT_TIMESTAMP` does not exist in Postgres, so each such column gets a trigger. One difference from
  MySQL: writing the column's current value back together with another change still updates the date.

On a MySQL store the module does nothing: connection, locks and queries stay Magento's own.

To run the module on a Magento version without these core changes, use the patches in the
[standalone repository](https://github.com/Genaker/postgento).

## Install

PHP: `pdo_pgsql` (and `pdo_mysql` if you still run MySQL). Postgres 16 is what we test. OpenSearch/Elasticsearch is still Magento’s catalog search until you replace it (e.g. ParadeDB).

```bash
composer require genaker/module-postgento
bin/magento module:enable Morozov_PgCompat
```

Until Packagist:

```json
{
  "repositories": [
    { "type": "vcs", "url": "https://github.com/Genaker/postgento" }
  ]
}
```

```bash
composer require genaker/module-postgento:dev-main
```

You can also copy this repo to `app/code/Morozov/PgCompat` (no Composer package). Apply patches **before** `setup:install` on a raw Magento tree.

Postgres install (empty database; `model` stays `mysql4`):

```bash
bin/magento setup:install \
  --db-engine=postgresql \
  --db-host=127.0.0.1 \
  --db-name=magento \
  --db-user=magento \
  --db-password=magento \
  --backend-frontname=admin \
  --search-engine=opensearch \
  ...
```

MySQL: `--db-engine=mysql`. Then `bin/magento indexer:reindex` and `bin/magento cache:flush`.

Failed Postgres statements: `var/log/sqltopostgres.log`.

## Architecture (short)

- `postgresql` / `postgres` / `pgsql` → `DB\Postgres` → `DB\Adapter\Pdo\Postgres` (`Zend_Db_Adapter_Pdo_Pgsql`). Does not extend Magento’s MySQL adapter.
- `mysql` → Magento's own `Pdo\Mysql`; the module does not replace it.

## Tests

```bash
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/Morozov/PgCompat/Test/Unit
```

(When the module is in `vendor/genaker/module-postgento`, point PHPUnit at that path.)
