<?php

namespace Tests\Support;

use App\Models\Concerns\CanonicalSchema;
use Illuminate\Support\Facades\DB;

/**
 * Builds SQLite copies of canonical PostgreSQL tables from resources/schema-contract.json,
 * so Eloquent code can be exercised without hand-writing a Schema::create per test.
 * Constraints other than the primary key are left out: SQL migrations own those rules and
 * the parent repo's integration tests replay them in PGlite.
 */
trait CanonicalTables
{
    protected function canonicalTables(string ...$tables): void
    {
        foreach ($tables as $table) {
            $schema = CanonicalSchema::table($table);
            $primary = [];
            foreach ($schema['constraints'] as $constraint) {
                if ($constraint['kind'] === 'p') $primary = $constraint['columns'];
            }
            $columns = [];
            foreach ($schema['columns'] as $name => $column) {
                $columns[] = sprintf('"%s" %s%s%s', $name, self::sqliteType($column['type']),
                    $column['nullable'] || $column['default'] !== null ? '' : ' NOT NULL', self::sqliteDefault($column['default']));
            }
            if ($primary) $columns[] = 'PRIMARY KEY ("'.implode('","', $primary).'")';
            DB::statement(sprintf('CREATE TABLE "%s" (%s)', $table, implode(', ', $columns)));
        }
    }

    private static function sqliteType(string $type): string
    {
        return match (true) {
            $type === 'integer', $type === 'bigint', $type === 'smallint' => 'INTEGER',
            $type === 'boolean' => 'BOOLEAN',
            str_starts_with($type, 'numeric'), $type === 'double precision', $type === 'real' => 'NUMERIC',
            $type === 'bytea' => 'BLOB',
            default => 'TEXT',
        };
    }

    private static function sqliteDefault(?string $default): string
    {
        if ($default === null) return '';
        if (in_array($default, ['true', 'false'], true)) return ' DEFAULT '.($default === 'true' ? 1 : 0);
        if (preg_match('/^-?\d+(\.\d+)?$/', $default)) return ' DEFAULT '.$default;
        if (preg_match("/^'([^']*)'::/", $default, $m)) return " DEFAULT '".$m[1]."'";
        if (preg_match('/^(CURRENT_TIMESTAMP|now\(\))$/i', $default)) return ' DEFAULT CURRENT_TIMESTAMP';
        return ''; // uuid_generate_v4() and other expressions: HasCanonicalSchema assigns keys in PHP.
    }
}
