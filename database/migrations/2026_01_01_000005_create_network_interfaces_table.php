<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('network_interfaces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('if_index');
            $table->string('name')->nullable();
            $table->string('description')->nullable();
            $table->string('mac_address', 32)->nullable();
            $table->unsignedBigInteger('speed_bps')->nullable();
            $table->unsignedTinyInteger('oper_status')->default(2)->index(); // 1=up 2=down
            $table->unsignedTinyInteger('admin_status')->default(2);
            $table->boolean('is_monitored')->default(true);
            $table->timestamp('last_change_at')->nullable();
            $table->timestamps();

            $table->unique(['device_id', 'if_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('network_interfaces');
    }
};
