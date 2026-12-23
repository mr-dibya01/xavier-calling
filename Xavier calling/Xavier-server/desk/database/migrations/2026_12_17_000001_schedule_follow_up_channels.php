<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('FollowUp', function (Blueprint $table) {
            // Existing manual tasks and Exotel jobs must never be picked up by this worker.
            $table->string('dispatchKey', 36)->nullable();
            $table->string('scheduledPhone', 20)->nullable();
            $table->string('voiceState', 24)->nullable();
            $table->string('reminderState', 24)->nullable();
            $table->dateTime('remindAt', 3)->nullable();
            $table->string('providerCallId', 191)->nullable();
            $table->index(['reminderState', 'remindAt'], 'FollowUp_reminder_idx');
            $table->index(['voiceState', 'dueAt'], 'FollowUp_voice_idx');
        });
    }

    public function down(): void
    {
        Schema::table('FollowUp', function (Blueprint $table) {
            $table->dropIndex('FollowUp_reminder_idx');
            $table->dropIndex('FollowUp_voice_idx');
            $table->dropColumn(['dispatchKey', 'scheduledPhone', 'voiceState', 'reminderState', 'remindAt', 'providerCallId']);
        });
    }
};
