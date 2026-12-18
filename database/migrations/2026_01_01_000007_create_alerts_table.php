<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('network_interface_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('type', ['device_down', 'device_up', 'cpu_high', 'memory_high', 'interface_down', 'interface_up'])->index();
            $table->enum('severity', ['critical', 'warning', 'info'])->default('warning')->index();
            $table->enum('state', ['active', 'resolved', 'acknowledged'])->default('active')->index();
            $table->unsignedInteger('occurrence_count')->default(1); // dedup: ongoing issue bumps this
            $table->text('message');
            $table->timestamp('first_triggered_at')->nullable();
            $table->timestamp('last_triggered_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
