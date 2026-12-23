<?php

declare(strict_types=1);

namespace Morozov\PgCompat\DB\Dialect;

/**
 * Postgres counterpart of the MySQL column attribute ON UPDATE CURRENT_TIMESTAMP.
 *
 * Each such column gets a BEFORE UPDATE trigger. Like MySQL, it leaves the column alone when no value
 * in the row changed or when the statement itself changed the column. One difference remains: a statement
 * that writes the column's current value back cannot be told apart from one that does not mention it.
 *
 * The trigger is named after the column only, so it stays valid when Magento renames the table.
 */
class OnUpdateTimestamp
{
    public const FUNCTION_NAME = 'pgcompat_on_update_timestamp';

    private const TRIGGER_PREFIX = 'pgcompat_on_update_';

    private const MAX_NAME_LENGTH = 63;

    /**
     * @return string[] Statements to run in this order; safe to run again
     */
    public static function createStatements(string $table, string $column): array
    {
        $quotedColumn = PgIdentifier::quote($column);
        return [
            'CREATE OR REPLACE FUNCTION ' . self::FUNCTION_NAME . '() RETURNS trigger LANGUAGE plpgsql AS '
                . '$$ BEGIN RETURN jsonb_populate_record(NEW, jsonb_build_object(TG_ARGV[0], LOCALTIMESTAMP)); END; $$',
            self::dropStatement($table, $column),
            sprintf(
                'CREATE TRIGGER %s BEFORE UPDATE ON %s FOR EACH ROW'
                    . ' WHEN (OLD.* IS DISTINCT FROM NEW.* AND OLD.%s IS NOT DISTINCT FROM NEW.%s)'
                    . ' EXECUTE FUNCTION %s(%s)',
                PgIdentifier::quote(self::triggerName($column)),
                PgIdentifier::quote($table),
                $quotedColumn,
                $quotedColumn,
                self::FUNCTION_NAME,
                PgIdentifier::quoteValue($column)
            ),
        ];
    }

    /**
     * Postgres refuses to drop or retype a column while a trigger refers to it, so this has to run first.
     */
    public static function dropStatement(string $table, string $column): string
    {
        return sprintf(
            'DROP TRIGGER IF EXISTS %s ON %s',
            PgIdentifier::quote(self::triggerName($column)),
            PgIdentifier::quote($table)
        );
    }

    /**
     * Query for the columns of a table that have the trigger.
     */
    public static function columnsQuery(string $table): string
    {
        return 'SELECT a.attname FROM pg_trigger t'
            . ' JOIN pg_proc p ON p.oid = t.tgfoid'
            . ' JOIN pg_class c ON c.oid = t.tgrelid'
            . ' JOIN pg_namespace n ON n.oid = c.relnamespace'
            . ' JOIN pg_attribute a ON a.attrelid = c.oid AND NOT a.attisdropped'
            . " AND t.tgargs = convert_to(CAST(a.attname AS text), 'UTF8') || decode('00', 'hex')"
            . ' WHERE p.proname = ' . PgIdentifier::quoteValue(self::FUNCTION_NAME)
            . " AND n.nspname = 'public' AND c.relname = " . PgIdentifier::quoteValue($table);
    }

    private static function triggerName(string $column): string
    {
        $name = self::TRIGGER_PREFIX . $column;
        return strlen($name) <= self::MAX_NAME_LENGTH ? $name : self::TRIGGER_PREFIX . hash('md5', $column);
    }
}
