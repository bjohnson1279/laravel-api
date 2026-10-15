<?php
namespace App\Models\Concerns;

use LogicException;

/** Keep one schema cache for all models in a request or worker. */
final class CanonicalSchema
{
    private static array $tables = [];

    public static function table(string $name): array
    {
        if (!self::$tables) {
            self::$tables = json_decode(file_get_contents(__DIR__.'/../../../resources/schema-contract.json'), true, 512, JSON_THROW_ON_ERROR)['tables'];
        }
        return self::$tables[$name] ?? throw new LogicException('Unknown canonical SQL table: '.$name);
    }
}
