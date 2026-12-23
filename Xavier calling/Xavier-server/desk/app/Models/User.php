<?php

namespace App\Models;

use App\Support\Access;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'User';

    protected $keyType = 'string';

    protected $authPasswordName = 'passwordHash';

    protected $rememberTokenName = '';

    protected $guarded = [];

    protected $hidden = ['passwordHash', 'apiToken'];

    protected function casts(): array
    {
        return [
            'approved' => 'boolean',
            'permissions' => 'array',
        ];
    }

    public function counsellor()
    {
        return $this->belongsTo(Counsellor::class, 'counsellorId');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'ADMIN';
    }

    public function usesCustomAccess(): bool
    {
        return ! $this->isAdmin() && is_array($this->permissions);
    }

    public function permissionKeys(): array
    {
        if ($this->isAdmin()) {
            return Access::allKeys();
        }
        $stored = $this->permissions;
        $keys = is_array($stored) ? $stored : Access::defaults('COUNSELLOR');
        $allowed = array_values(array_intersect(Access::allKeys(), $keys));

        return array_values(array_diff($allowed, Access::locked()));
    }

    public function extraPermissionKeys(): array
    {
        return array_values(array_diff($this->permissionKeys(), Access::defaults('COUNSELLOR')));
    }

    public function canAccess(string $key): bool
    {
        if (in_array($key, Access::locked(), true)) {
            return $this->isAdmin();
        }

        return in_array($key, $this->permissionKeys(), true);
    }

    public function scopeLeads(): Builder
    {
        $query = Lead::query();
        if (! $this->isAdmin()) {
            $query->where('ownerId', $this->counsellorId ?: 'missing-counsellor');
        }

        return $query;
    }
}
