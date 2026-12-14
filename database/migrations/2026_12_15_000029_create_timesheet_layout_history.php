<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('client_timesheet_publications')) {
            throw new RuntimeException('Install the 028 publication table first.');
        }
        if (!Schema::hasTable('timesheet_layout_history')) {
            Schema::create('timesheet_layout_history', function (Blueprint $table) {
                $table->id();
                $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
                $table->unsignedInteger('revision');
                $table->unsignedSmallInteger('schema_version');
                $table->longText('settings');
                $table->char('sha256', 64);
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->unsignedBigInteger('restored_from')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['client_id', 'id']);
            });
        }
        // Resume safely after a partial installation. Preserve the original publisher and time.
        DB::table('client_timesheet_publications')->select('client_id')->chunkById(100, function ($rows) {
            foreach ($rows as $item) {
                DB::transaction(function () use ($item) {
                    DB::table('clients')->where('id', $item->client_id)->lockForUpdate()->first();
                    $row = DB::table('client_timesheet_publications')->where('client_id', $item->client_id)->first();
                    if ($row && !DB::table('timesheet_layout_history')->where('client_id', $item->client_id)->exists()) {
                        DB::table('timesheet_layout_history')->insert([
                            'client_id'=>$row->client_id, 'revision'=>$row->revision, 'schema_version'=>$row->schema_version,
                            'settings'=>$row->settings, 'sha256'=>hash('sha256', $row->settings),
                            'actor_id'=>$row->updated_by, 'created_at'=>$row->updated_at,
                        ]);
                    }
                });
            }
        }, 'client_id');
    }

    public function down(): void
    {
        if (DB::table('timesheet_layout_history')->exists()) {
            throw new RuntimeException('Retain publication history when reverting application code.');
        }
        Schema::dropIfExists('timesheet_layout_history');
    }
};
