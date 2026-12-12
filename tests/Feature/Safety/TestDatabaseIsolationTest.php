<?php

namespace Tests\Feature\Safety;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\TestDatabase;
use Tests\TestCase;

/**
 * Proves the suite is wired to the throw-away database and that the guard really blocks
 * anything else. If this file is red, stop and fix it before running any other test.
 */
class TestDatabaseIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tests_run_against_a_local_database_ending_in_test(): void
    {
        $this->assertTrue(app()->environment('testing'));

        $name = DB::connection()->getDatabaseName();

        $this->assertMatchesRegularExpression('/_test$/', $name);
        // what the server itself reports, not just what the config says
        $this->assertSame($name, DB::selectOne('select database() as db')->db);
        $this->assertContains(config('database.connections.' . config('database.default') . '.host'), ['127.0.0.1', 'localhost', '::1']);
    }

    public function test_none_of_the_live_data_is_present(): void
    {
        foreach (['sysadmin@nks.co.za', 'director@nks.co.za', 'admin@nks.co.za', 'employee1@nks.co.za'] as $email) {
            $this->assertFalse(User::where('email', $email)->exists(), "{$email} should not exist in the test database");
        }
    }

    public function test_schema_contains_the_tables_the_app_depends_on(): void
    {
        $tables = [
            'users', 'roles', 'model_has_roles', 'personal_access_tokens', 'sessions', 'jobs', 'failed_jobs',
            'notifications', 'notification_preferences', 'leave_requests', 'leave_calendar', 'leave_balances',
            'leave_configs', 'leave_reasons', 'public_holidays', 'half_day_notices', 'overtime_authorizations',
            'timesheet_configs', 'documents', 'assets', 'contracts', 'audit_logs', 'audit_chain_locks',
            'login_otps', 'qr_login_challenges', 'webhooks', 'webhook_logs', 'password_reset_tokens',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "table `{$table}` is missing from tests/database/schema.sql");
        }
    }

    public function test_guard_accepts_the_current_setup(): void
    {
        TestDatabase::assertSafe();

        $this->addToAssertionCount(1);
    }

    public function test_guard_refuses_a_database_that_does_not_end_in_test(): void
    {
        $key = 'database.connections.' . config('database.default') . '.database';
        $original = config($key);

        config([$key => 'nks_hrms']);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('does not end in "_test"');
            TestDatabase::assertSafe();
        } finally {
            config([$key => $original]);
        }
    }

    public function test_guard_refuses_a_remote_host(): void
    {
        $key = 'database.connections.' . config('database.default') . '.host';
        $original = config($key);

        config([$key => 'db.production.example.com']);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('not a local host');
            TestDatabase::assertSafe();
        } finally {
            config([$key => $original]);
        }
    }

    public function test_guard_refuses_a_non_testing_environment(): void
    {
        $original = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('expected "testing"');
            TestDatabase::assertSafe();
        } finally {
            $this->app['env'] = $original;
        }
    }

    public function test_name_check(): void
    {
        $this->assertTrue(TestDatabase::looksLikeTestName('nks_hrms_test'));
        $this->assertFalse(TestDatabase::looksLikeTestName('nks_hrms'));
        $this->assertFalse(TestDatabase::looksLikeTestName('nks_hrms_st'));
        $this->assertFalse(TestDatabase::looksLikeTestName('nks_hrms_test_backup'));
        $this->assertFalse(TestDatabase::looksLikeTestName(''));
    }
}
