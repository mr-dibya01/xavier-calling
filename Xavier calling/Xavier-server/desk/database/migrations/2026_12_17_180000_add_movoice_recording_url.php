<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movoice_calls', fn (Blueprint $table) => $table->text('recording_url')->nullable());
    }

    public function down(): void
    {
        Schema::table('movoice_calls', fn (Blueprint $table) => $table->dropColumn('recording_url'));
    }
};
