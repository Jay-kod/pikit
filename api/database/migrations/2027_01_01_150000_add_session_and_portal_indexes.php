<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('personal_access_tokens')) {
            Schema::table('personal_access_tokens', function (Blueprint $table): void {
                $table->index('last_used_at', 'pat_last_used_at_idx');
            });
        }

        if (Schema::hasTable('jobs')) {
            Schema::table('jobs', function (Blueprint $table): void {
                $table->index(['customer_id', 'status', 'created_at'], 'jobs_customer_status_created_idx');
                $table->index(['rider_id', 'status', 'id'], 'jobs_rider_status_id_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('personal_access_tokens')) {
            Schema::table('personal_access_tokens', function (Blueprint $table): void {
                $table->dropIndex('pat_last_used_at_idx');
            });
        }

        if (Schema::hasTable('jobs')) {
            Schema::table('jobs', function (Blueprint $table): void {
                $table->dropIndex('jobs_customer_status_created_idx');
                $table->dropIndex('jobs_rider_status_id_idx');
            });
        }
    }
};
