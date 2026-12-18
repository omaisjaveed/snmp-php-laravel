<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interface_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_interface_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('in_octets')->nullable();
            $table->unsignedBigInteger('out_octets')->nullable();
            $table->unsignedBigInteger('in_rate_bps')->nullable();  // computed rate
            $table->unsignedBigInteger('out_rate_bps')->nullable(); // computed rate
            $table->unsignedInteger('in_errors')->nullable();
            $table->unsignedInteger('out_errors')->nullable();
            $table->unsignedInteger('in_discards')->nullable();
            $table->unsignedInteger('out_discards')->nullable();
            $table->timestamp('sampled_at')->index();
            $table->timestamps();

            $table->index(['network_interface_id', 'sampled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interface_metrics');
    }
};
