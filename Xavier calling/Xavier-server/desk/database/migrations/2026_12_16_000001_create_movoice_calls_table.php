<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movoice_calls', function (Blueprint $table) {
            $table->string('movoice_call_id', 191)->primary();
            $table->string('lead_id', 191)->nullable()->index();
            $table->string('customer_phone', 20)->nullable();
            $table->string('agent_id', 191)->nullable();
            $table->string('agent_name')->nullable();
            $table->string('direction', 16)->nullable();
            $table->string('status', 24);
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->text('summary')->nullable();
            $table->json('transcript')->nullable();
            $table->dateTime('started_at', 3)->nullable();
            $table->dateTime('ended_at', 3)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movoice_calls');
    }
};
