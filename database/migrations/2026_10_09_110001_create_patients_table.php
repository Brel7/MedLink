<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->string('record_number', 16)->unique();
            // Identité chiffrée au repos (cast « encrypted », AES-256) : stockée en texte.
            $table->text('first_name');
            $table->text('last_name');
            $table->text('birth_date');
            $table->text('phone')->nullable();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestampTz('consent_at')->nullable();
            $table->string('consent_version', 16)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
