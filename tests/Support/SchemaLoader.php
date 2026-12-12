<?php

namespace Tests\Support;

/**
 * Turns the schema-only SQL file into a list of statements we can run one by one.
 *
 * Only CREATE TABLE and ALTER TABLE statements are kept. Everything else a phpMyAdmin
 * export contains (SET SQL_MODE, SET time_zone, START TRANSACTION, COMMIT and the versioned "40101" comment lines)
 * is dropped on purpose: those would change the session's sql_mode and switch off the strict
 * mode the app runs with, which would let tests pass on data MySQL would reject in production.
 */
final class SchemaLoader
{
    /** @return list<string> */
    public static function statements(string $sql): array
    {
        $statements = [];
        $buffer = '';

        foreach (preg_split('/\R/', $sql) as $line) {
            $trimmed = trim($line);

            if ($buffer === '' && ($trimmed === '' || str_starts_with($trimmed, '--'))) {
                continue;
            }

            $buffer .= $line . "\n";

            if (str_ends_with(rtrim($line), ';')) {
                $statement = trim($buffer);
                $buffer = '';

                if (preg_match('/^(CREATE\s+TABLE|ALTER\s+TABLE)\s/i', $statement)) {
                    $statements[] = rtrim($statement, ';');
                }
            }
        }

        return $statements;
    }

    public static function tableCount(array $statements): int
    {
        return count(array_filter($statements, fn ($s) => (bool) preg_match('/^CREATE\s+TABLE\s/i', $s)));
    }
}
