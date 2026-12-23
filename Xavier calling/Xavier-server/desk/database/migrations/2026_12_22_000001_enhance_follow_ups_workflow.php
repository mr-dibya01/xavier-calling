<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('FollowUp')) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement("ALTER TABLE `FollowUp` MODIFY `status` ENUM('PENDING','DONE','RESCHEDULED','CANCELLED','OVERDUE') NOT NULL DEFAULT 'PENDING'");
                DB::statement('ALTER TABLE `FollowUp` MODIFY `reason` VARCHAR(255) NOT NULL');
            }

            Schema::table('FollowUp', function (Blueprint $table) {
                if (! Schema::hasColumn('FollowUp', 'note')) {
                    $table->text('note')->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'previousContext')) {
                    $table->text('previousContext')->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'resolutionNote')) {
                    $table->text('resolutionNote')->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'parentFollowUpId')) {
                    $table->string('parentFollowUpId', 191)->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'rootFollowUpId')) {
                    $table->string('rootFollowUpId', 191)->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'rescheduledToId')) {
                    $table->string('rescheduledToId', 191)->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'rescheduledAt')) {
                    $table->dateTime('rescheduledAt', 3)->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'cancelledAt')) {
                    $table->dateTime('cancelledAt', 3)->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'overdueAt')) {
                    $table->dateTime('overdueAt', 3)->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'overdueNotifiedAt')) {
                    $table->dateTime('overdueNotifiedAt', 3)->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'staffReminderSentAt')) {
                    $table->dateTime('staffReminderSentAt', 3)->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'createdById')) {
                    $table->string('createdById', 191)->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'updatedById')) {
                    $table->string('updatedById', 191)->nullable();
                }
                if (! Schema::hasColumn('FollowUp', 'updatedAt')) {
                    $table->dateTime('updatedAt', 3)->nullable();
                }
            });

            $this->ensureIndex('FollowUp', 'FollowUp_lead_due_idx', ['leadId', 'dueAt']);
            $this->ensureIndex('FollowUp', 'FollowUp_counsellor_status_due_idx', ['counsellorId', 'status', 'dueAt']);
            $this->ensureIndex('FollowUp', 'FollowUp_parent_idx', ['parentFollowUpId']);
            $this->ensureIndex('FollowUp', 'FollowUp_root_idx', ['rootFollowUpId']);
            $this->ensureIndex('FollowUp', 'FollowUp_overdue_idx', ['status', 'overdueNotifiedAt', 'dueAt']);
        }

        if (Schema::hasTable('WhatsAppMessage')) {
            Schema::table('WhatsAppMessage', function (Blueprint $table) {
                if (! Schema::hasColumn('WhatsAppMessage', 'followUpId')) {
                    $table->string('followUpId', 191)->nullable();
                }
            });
            $this->ensureIndex('WhatsAppMessage', 'WhatsAppMessage_followUp_idx', ['followUpId', 'template', 'status']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('WhatsAppMessage')) {
            $this->dropIndexIfExists('WhatsAppMessage', 'WhatsAppMessage_followUp_idx');
            if (Schema::hasColumn('WhatsAppMessage', 'followUpId')) {
                Schema::table('WhatsAppMessage', function (Blueprint $table) {
                    $table->dropColumn('followUpId');
                });
            }
        }

        if (Schema::hasTable('FollowUp')) {
            foreach ([
                'FollowUp_lead_due_idx',
                'FollowUp_counsellor_status_due_idx',
                'FollowUp_parent_idx',
                'FollowUp_root_idx',
                'FollowUp_overdue_idx',
            ] as $idx) {
                $this->dropIndexIfExists('FollowUp', $idx);
            }

            $cols = array_values(array_filter([
                'note',
                'previousContext',
                'resolutionNote',
                'parentFollowUpId',
                'rootFollowUpId',
                'rescheduledToId',
                'rescheduledAt',
                'cancelledAt',
                'overdueAt',
                'overdueNotifiedAt',
                'staffReminderSentAt',
                'createdById',
                'updatedById',
                'updatedAt',
            ], fn (string $c) => Schema::hasColumn('FollowUp', $c)));

            if ($cols !== []) {
                Schema::table('FollowUp', function (Blueprint $table) use ($cols) {
                    $table->dropColumn($cols);
                });
            }

            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement("UPDATE `FollowUp` SET `status` = 'CANCELLED' WHERE `status` = 'RESCHEDULED'");
                DB::statement("UPDATE `FollowUp` SET `status` = 'PENDING' WHERE `status` = 'OVERDUE'");
                DB::statement("ALTER TABLE `FollowUp` MODIFY `status` ENUM('PENDING','DONE','CANCELLED') NOT NULL DEFAULT 'PENDING'");
                DB::statement('ALTER TABLE `FollowUp` MODIFY `reason` VARCHAR(191) NOT NULL');
            }
        }
    }

    private function ensureIndex(string $table, string $name, array $columns): void
    {
        try {
            if (! Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        } catch (\Throwable) {
            try {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            } catch (\Throwable) {
                // Ignore if already created under equivalent constraint.
            }
        }
    }

    private function dropIndexIfExists(string $table, string $name): void
    {
        try {
            if (Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        } catch (\Throwable) {
            // Ignore when absent on minimal test schemas.
        }
    }
};
