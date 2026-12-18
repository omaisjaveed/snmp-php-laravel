<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A management endpoint is identified by IP address AND SNMP port,
 * so the same host may be monitored over multiple SNMP agents/ports.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropUnique(['ip_address']);
            $table->unique(['ip_address', 'snmp_port']);
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropUnique(['ip_address', 'snmp_port']);
            $table->unique('ip_address');
        });
    }
};
