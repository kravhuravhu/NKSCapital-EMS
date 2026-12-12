<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The only place that is allowed to wipe tables, and only after every check below passes.
 *
 * The checks look at the connection that is ACTUALLY open (SELECT DATABASE()), not just at
 * config values, so a stray DB_URL, a cached config or a wrong .env cannot slip past.
 */
final class TestDatabase
{
    /** Hosts a test database may live on. Add one here if you test against Docker. */
    private const ALLOWED_HOSTS = ['127.0.0.1', 'localhost', '::1'];

    public static function schemaPath(): string
    {
        return __DIR__ . '/../database/schema.sql';
    }

    /** Throws unless this process is pointed at a throw-away local test database. */
    public static function assertSafe(): void
    {
        $app = app();

        if ($app->configurationIsCached()) {
            throw new RuntimeException(
                "Refusing to run: the configuration is cached (bootstrap/cache/config.php), so phpunit.xml " .
                "cannot override the database settings. Run `php artisan config:clear` and try again."
            );
        }

        if (! $app->environment('testing')) {
            throw new RuntimeException(
                'Refusing to run: APP_ENV is "' . $app->environment() . '", expected "testing".'
            );
        }

        $default = config('database.default');

        if (! in_array($default, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("Refusing to run: DB_CONNECTION is \"{$default}\", expected mysql.");
        }

        $cfg = config("database.connections.{$default}");

        if (! in_array($cfg['host'] ?? '', self::ALLOWED_HOSTS, true)) {
            throw new RuntimeException(
                'Refusing to run: DB_HOST "' . ($cfg['host'] ?? '') . '" is not a local host. ' .
                'Tests only run against a database on this machine.'
            );
        }

        if (! self::looksLikeTestName((string) ($cfg['database'] ?? ''))) {
            throw new RuntimeException(
                'Refusing to run: DB_DATABASE "' . ($cfg['database'] ?? '') . '" does not end in "_test".'
            );
        }

        // What the server says we are really connected to, after any DB_URL / socket tricks.
        $actual = (string) (DB::selectOne('select database() as db')->db ?? '');

        if (! self::looksLikeTestName($actual)) {
            throw new RuntimeException(
                "Refusing to run: the open connection is on database \"{$actual}\", which does not end in \"_test\"."
            );
        }
    }

    public static function looksLikeTestName(string $name): bool
    {
        return (bool) preg_match('/_test$/', $name);
    }

    /** Drops every table in the (already verified) test database and rebuilds it from schema.sql. */
    public static function rebuild(): void
    {
        self::assertSafe();

        $path = self::schemaPath();

        if (! is_file($path)) {
            throw new RuntimeException("Schema file not found: {$path}");
        }

        $statements = SchemaLoader::statements((string) file_get_contents($path));
        $expected = SchemaLoader::tableCount($statements);

        if ($expected < 1) {
            throw new RuntimeException('schema.sql contains no CREATE TABLE statements.');
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            foreach (DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"') as $row) {
                $table = array_values((array) $row)[0];
                DB::statement('DROP TABLE IF EXISTS `' . str_replace('`', '``', $table) . '`');
            }

            foreach ($statements as $statement) {
                DB::unprepared($statement);
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $actual = count(DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'));

        if ($actual !== $expected) {
            throw new RuntimeException("Schema load incomplete: expected {$expected} tables, found {$actual}.");
        }
    }
}
