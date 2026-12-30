<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->index(
                ['notifiable_type', 'notifiable_id', 'read_at', 'created_at'],
                'notifications_notifiable_read_created_idx',
            );
        });

        Schema::table('jobs', function (Blueprint $table): void {
            $table->index(['status', 'rider_id'], 'jobs_status_rider_idx');
            $table->index(['status', 'updated_at'], 'jobs_status_updated_idx');
            $table->index(['created_at'], 'jobs_created_at_idx');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->index(['status', 'paid_at'], 'payments_status_paid_at_idx');
        });

        Schema::table('job_status_history', function (Blueprint $table): void {
            $table->index(['created_at'], 'job_status_history_created_at_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->index(['created_at'], 'audit_logs_created_at_idx');
        });

        Schema::table('broadcast_announcements', function (Blueprint $table): void {
            $table->index(['is_active', 'show_banner', 'audience', 'id'], 'broadcasts_active_banner_audience_idx');
        });

        Schema::table('queue_jobs', function (Blueprint $table): void {
            $table->index(['queue', 'reserved_at', 'available_at'], 'queue_jobs_poll_idx');
        });
    }

    public function down(): void
    {
        Schema::table('queue_jobs', function (Blueprint $table): void {
            $table->dropIndex('queue_jobs_poll_idx');
        });

        Schema::table('broadcast_announcements', function (Blueprint $table): void {
            $table->dropIndex('broadcasts_active_banner_audience_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex('audit_logs_created_at_idx');
        });

        Schema::table('job_status_history', function (Blueprint $table): void {
            $table->dropIndex('job_status_history_created_at_idx');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_status_paid_at_idx');
        });

        Schema::table('jobs', function (Blueprint $table): void {
            $table->dropIndex('jobs_status_rider_idx');
            $table->dropIndex('jobs_status_updated_idx');
            $table->dropIndex('jobs_created_at_idx');
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_notifiable_read_created_idx');
        });
    }
};
