<?php

// SQLite fixture for the isolated test database only. Never run against staging.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_timesheet_drafts', function (Blueprint $table) {
            $table->foreignId('client_id')->primary()->constrained('clients')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->unsignedSmallInteger('schema_version');
            $table->json('settings');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('client_timesheet_drafts')->exists()) {
            throw new RuntimeException('Drafts exist. Retain the table when rolling back application code.');
        }
        Schema::drop('client_timesheet_drafts');
    }
};
