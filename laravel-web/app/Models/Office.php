<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class Office extends Model
{
    protected $fillable = [
        'owner_id',
        'name',
        'city',
        'address',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function cases(): HasMany
    {
        return $this->hasMany(CourtCase::class);
    }

    public static function accountId(User $user): int
    {
        return (int) ($user->owner_id ?: $user->id);
    }

    /**
     * @return Collection<int, self>
     */
    public static function forUser(User $user): Collection
    {
        return static::query()
            ->where('owner_id', self::accountId($user))
            ->orderBy('name')
            ->get();
    }

    public function belongsToAccount(User $user): bool
    {
        return (int) $this->owner_id === self::accountId($user);
    }

    /**
     * @return array<int, mixed>
     */
    public static function idRule(User $user): array
    {
        return [
            'nullable',
            'integer',
            Rule::exists('offices', 'id')->where('owner_id', self::accountId($user)),
        ];
    }

    /**
     * @return array{id: int, name: string, city: ?string, address: ?string}
     */
    public function brief(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'city' => $this->city,
            'address' => $this->address,
        ];
    }
}
