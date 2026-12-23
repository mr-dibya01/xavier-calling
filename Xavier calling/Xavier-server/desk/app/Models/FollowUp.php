<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FollowUp extends Model
{
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_DONE = 'DONE';
    public const STATUS_RESCHEDULED = 'RESCHEDULED';
    public const STATUS_CANCELLED = 'CANCELLED';
    public const STATUS_OVERDUE = 'OVERDUE';

    public const ACTIVE_STATUSES = [self::STATUS_PENDING, self::STATUS_OVERDUE];
    public const CLOSED_STATUSES = [self::STATUS_DONE, self::STATUS_RESCHEDULED, self::STATUS_CANCELLED];

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'FollowUp';

    protected $keyType = 'string';

    protected $guarded = [];

    /** @var array<string, array<string, bool>> */
    private static array $columnCache = [];

    protected function casts(): array
    {
        return [
            'dueAt' => 'datetime',
            'remindAt' => 'datetime',
            'completedAt' => 'datetime',
            'rescheduledAt' => 'datetime',
            'cancelledAt' => 'datetime',
            'overdueAt' => 'datetime',
            'overdueNotifiedAt' => 'datetime',
            'staffReminderSentAt' => 'datetime',
            'createdAt' => 'datetime',
            'updatedAt' => 'datetime',
            'autoCall' => 'boolean',
        ];
    }

    public static function tableHasCol(string $table, string $column): bool
    {
        try {
            $pdo = DB::connection()->getPdo();
            $cacheKey = spl_object_id($pdo).':'.strtolower($table);
            if (! isset(self::$columnCache[$cacheKey])) {
                $cols = Schema::getColumnListing($table);
                $map = [];
                foreach ($cols as $col) {
                    $map[$col] = true;
                }
                self::$columnCache[$cacheKey] = $map;
            }

            return isset(self::$columnCache[$cacheKey][$column]);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function hasCol(string $column): bool
    {
        return self::tableHasCol('FollowUp', $column);
    }

    /** @param array<string, mixed> $attributes @return array<string, mixed> */
    public static function filterAttrs(array $attributes): array
    {
        $filtered = [];
        foreach ($attributes as $key => $value) {
            if (self::hasCol((string) $key)) {
                $filtered[$key] = $value;
            }
        }

        return $filtered;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    public function scopeOverdue(Builder $query, ?Carbon $now = null): Builder
    {
        $at = $now ?? now();

        return $query->where(function (Builder $q) use ($at) {
            $q->where('status', self::STATUS_OVERDUE)
                ->orWhere(function (Builder $inner) use ($at) {
                    $inner->where('status', self::STATUS_PENDING)->where('dueAt', '<', $at);
                });
        });
    }

    public function scopeDueToday(Builder $query, Carbon $start, Carbon $end, ?Carbon $now = null): Builder
    {
        $at = $now ?? now();

        return $query->where('status', self::STATUS_PENDING)
            ->where('dueAt', '>=', $at)
            ->whereBetween('dueAt', [$start, $end]);
    }

    public function scopeUpcoming(Builder $query, Carbon $endOfToday): Builder
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES)->where('dueAt', '>', $endOfToday);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isOverdue(?Carbon $now = null): bool
    {
        if ($this->status === self::STATUS_OVERDUE) {
            return true;
        }

        return $this->status === self::STATUS_PENDING && $this->dueAt !== null && $this->dueAt->lt($now ?? now());
    }

    public function effectiveStatus(?Carbon $now = null): string
    {
        if ($this->isOverdue($now)) {
            return self::STATUS_OVERDUE;
        }
        if ($this->status === self::STATUS_DONE) {
            return 'COMPLETED';
        }

        return (string) $this->status;
    }

    public function sectionBucket(?Carbon $nowIst = null): string
    {
        $ist = $nowIst ?? Carbon::now('Asia/Kolkata');
        $utcNow = $ist->copy()->utc();

        if ($this->status === self::STATUS_DONE) {
            return 'completed';
        }
        if ($this->status === self::STATUS_RESCHEDULED) {
            return 'rescheduled';
        }
        if ($this->status === self::STATUS_CANCELLED) {
            return 'cancelled';
        }
        if ($this->isOverdue($utcNow)) {
            return 'overdue';
        }
        if ($this->dueAt && $this->dueAt->lte($ist->copy()->endOfDay()->utc())) {
            return 'today';
        }

        return 'upcoming';
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class, 'leadId');
    }

    public function counsellor()
    {
        return $this->belongsTo(Counsellor::class, 'counsellorId');
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parentFollowUpId');
    }

    public function rescheduledTo()
    {
        return $this->belongsTo(self::class, 'rescheduledToId');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parentFollowUpId');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'createdById');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updatedById');
    }

    public function dialJobs()
    {
        return $this->hasMany(DialJob::class, 'followUpId');
    }

    public function whatsappMessages()
    {
        return $this->hasMany(WhatsAppMessage::class, 'followUpId');
    }
}
