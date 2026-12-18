<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('vendor')->nullable();
            $table->string('model')->nullable();
            // Vendor-specific CPU/memory OID definitions:
            // [{"oid":"1.3.6.1.4.1.9.9.109.1.1.1.1.7.1","label":"CPU","scale":1}]
            $table->json('cpu_oids')->nullable();
            $table->json('memory_oids')->nullable();
            $table->boolean('is_default')->default(false)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_profiles');
    }
};
