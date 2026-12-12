<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestDatabase;

abstract class TestCase extends BaseTestCase
{
    private static bool $schemaReady = false;

    /**
     * Runs before RefreshDatabase and every other trait, so nothing can touch a database
     * until it has been proven to be the local "*_test" one.
     *
     * The schema is built once per run from tests/database/schema.sql. Marking the state as
     * migrated makes RefreshDatabase skip `migrate:fresh` and just wrap each test in a
     * transaction that is rolled back, so tests never leave data behind.
     */
    protected function setUpTraits()
    {
        TestDatabase::assertSafe();

        if (! self::$schemaReady) {
            TestDatabase::rebuild();
            self::$schemaReady = true;
        }

        RefreshDatabaseState::$migrated = true;

        return parent::setUpTraits();
    }
}
