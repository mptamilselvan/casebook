<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    public const SLUGS = [
        'superadmin' => 'Superadmin',
        'admin' => 'Admin',
        'co-admin' => 'Co-admin',
        'elder' => 'Elder',
        'member' => 'Member',
    ];

    protected $fillable = [
        'owner_id',
        'slug',
        'name',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }
}
