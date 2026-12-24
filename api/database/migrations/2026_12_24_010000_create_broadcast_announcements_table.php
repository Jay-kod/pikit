<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcast_announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('type', 32)->default('app_update');
            $table->string('audience', 20)->default('all');
            $table->string('title', 160);
            $table->text('body');
            $table->json('highlights')->nullable();
            $table->string('app_version', 32)->nullable();
            $table->string('download_url', 500)->nullable();
            $table->boolean('show_banner')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('send_email')->default(false);
            $table->unsignedInteger('recipients_count')->default(0);
            $table->unsignedInteger('push_dispatched_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcast_announcements');
    }
};
