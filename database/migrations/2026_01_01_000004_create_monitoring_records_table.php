<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitoring_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->enum('status', ['online', 'offline', 'unreachable'])->index();
            $table->decimal('cpu_usage', 5, 2)->nullable();
            $table->decimal('memory_usage', 5, 2)->nullable();
            $table->unsignedInteger('memory_total_mb')->nullable();
            $table->unsignedInteger('memory_used_mb')->nullable();
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('polled_at')->index();
            $table->timestamps();

            $table->index(['device_id', 'polled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoring_records');
    }
};
