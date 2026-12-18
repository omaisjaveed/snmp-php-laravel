<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('ip_address', 45)->unique();
            $table->enum('device_type', ['router', 'switch', 'server', 'firewall', 'printer', 'other'])->default('other')->index();
            $table->string('location')->nullable();

            // SNMP connection settings
            $table->unsignedTinyInteger('snmp_version')->default(2); // 1, 2, 3
            $table->unsignedSmallInteger('snmp_port')->default(161);
            $table->text('snmp_community')->nullable();          // encrypted
            $table->string('snmp_v3_username')->nullable();
            $table->string('snmp_v3_auth_protocol', 20)->nullable();   // MD5, SHA, SHA256, SHA512
            $table->text('snmp_v3_auth_password')->nullable();   // encrypted
            $table->string('snmp_v3_priv_protocol', 20)->nullable();   // DES, AES128, AES192, AES256
            $table->text('snmp_v3_priv_password')->nullable();   // encrypted

            $table->foreignId('device_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('monitoring_interval_seconds')->default(300)->index();
            $table->boolean('is_monitoring_enabled')->default(true)->index();
            $table->unsignedTinyInteger('cpu_threshold')->default(80);
            $table->unsignedTinyInteger('memory_threshold')->default(85);

            // Live state (updated by monitoring)
            $table->enum('status', ['unknown', 'online', 'offline', 'unreachable'])->default('unknown')->index();
            $table->timestamp('last_polled_at')->nullable();
            $table->string('system_name')->nullable();
            $table->string('system_description')->nullable();
            $table->unsignedBigInteger('sys_uptime_ticks')->nullable();

            $table->boolean('is_simulated')->default(false)->index(); // simulator vs real device
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
