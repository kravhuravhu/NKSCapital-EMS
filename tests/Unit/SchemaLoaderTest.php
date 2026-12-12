<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\SchemaLoader;

class SchemaLoaderTest extends TestCase
{
    public function test_keeps_only_create_and_alter_table_statements(): void
    {
        $sql = <<<'SQL'
-- phpMyAdmin SQL Dump
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;

-- Table structure for table `users`
CREATE TABLE `users` (
  `id` bigint UNSIGNED NOT NULL,
  `email` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `users_email_unique` (`email`);

ALTER TABLE `users`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;
COMMIT;
SQL;

        $statements = SchemaLoader::statements($sql);

        $this->assertCount(3, $statements);
        $this->assertStringStartsWith('CREATE TABLE `users`', $statements[0]);
        $this->assertStringContainsString("`email` varchar(255) NOT NULL\n) ENGINE=InnoDB", $statements[0]);
        $this->assertStringStartsWith('ALTER TABLE `users`', $statements[1]);
        $this->assertStringStartsWith('ALTER TABLE `users`', $statements[2]);
        $this->assertSame(1, SchemaLoader::tableCount($statements));

        foreach ($statements as $statement) {
            $this->assertStringEndsNotWith(';', $statement);
        }
    }

    public function test_never_lets_a_data_or_session_statement_through(): void
    {
        $sql = "INSERT INTO `users` (`id`) VALUES (1);\nSET SQL_MODE = '';\nDROP TABLE `users`;\nDELETE FROM `users`;\nTRUNCATE `users`;\n";

        $this->assertSame([], SchemaLoader::statements($sql));
    }

    public function test_the_real_schema_file_is_schema_only_and_complete(): void
    {
        $path = __DIR__ . '/../database/schema.sql';
        $this->assertFileExists($path);

        $raw = (string) file_get_contents($path);
        $statements = SchemaLoader::statements($raw);

        $this->assertGreaterThan(0, SchemaLoader::tableCount($statements));
        $this->assertDoesNotMatchRegularExpression('/^\s*INSERT\s+INTO/mi', $raw, 'schema.sql must not contain data');

        $created = [];
        foreach ($statements as $statement) {
            if (preg_match('/^CREATE\s+TABLE\s+`([^`]+)`/i', $statement, $m)) {
                $created[$m[1]] = true;
            }
        }

        foreach ($statements as $statement) {
            if (preg_match('/^ALTER\s+TABLE\s+`([^`]+)`/i', $statement, $m)) {
                $this->assertArrayHasKey($m[1], $created, "ALTER TABLE on `{$m[1]}` which is never created");
            }
        }
    }
}
