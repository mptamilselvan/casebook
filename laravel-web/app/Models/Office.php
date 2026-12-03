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
        'members',
        'join_requests',
    ];

    protected function casts(): array
    {
        return [
            'members' => 'array',
            'join_requests' => 'array',
        ];
    }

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
            ->where(function ($query) use ($user) {
                $query->where('owner_id', self::accountId($user))
                    ->orWhere(fn ($approved) => self::whereApprovedMember($approved, $user->id));
            })
            ->orderBy('name')
            ->get();
    }

    public function belongsToAccount(User $user): bool
    {
        return (int) $this->owner_id === self::accountId($user);
    }

    public function hasMember(User $user): bool
    {
        return in_array($user->id, $this->approvedMemberIds(), true);
    }

    /**
     * @return array{user_id: int, approved: bool}
     */
    public static function approvedMember(int $userId): array
    {
        return ['user_id' => $userId, 'approved' => true];
    }

    public static function whereApprovedMember(object $query, int $userId): void
    {
        if ($query->getConnection()->getDriverName() === 'sqlite') {
            $query->whereRaw(
                'exists (select 1 from json_each("members") where json_extract(json_each.value, \'$.user_id\') = ? and json_extract(json_each.value, \'$.approved\') = 1)',
                [$userId],
            );

            return;
        }

        $query->whereJsonContains('members', self::approvedMember($userId));
    }

    /**
     * @return Collection<int, array{user_id: int, approved: bool}>
     */
    public function memberships(): Collection
    {
        return collect($this->members ?? [])
            ->map(function ($item) {
                if (is_numeric($item)) {
                    return ['user_id' => (int) $item, 'approved' => true];
                }

                if (! is_array($item)) {
                    return null;
                }

                $id = (int) ($item['user_id'] ?? 0);

                return $id > 0
                    ? ['user_id' => $id, 'approved' => (bool) ($item['approved'] ?? false)]
                    : null;
            })
            ->filter()
            ->unique('user_id')
            ->values();
    }

    /**
     * @return list<int>
     */
    public function approvedMemberIds(): array
    {
        return $this->memberships()
            ->filter(fn (array $member) => $member['approved'])
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * The office owner plus everyone who accepted an invitation.
     *
     * @return list<int>
     */
    public function memberIds(): array
    {
        return collect([$this->owner_id])
            ->merge($this->approvedMemberIds())
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    public function visibleTo(User $user): bool
    {
        return $this->belongsToAccount($user) || $this->hasMember($user);
    }

    /**
     * @return array<int, mixed>
     */
    public static function idRule(User $user): array
    {
        return [
            'nullable',
            'integer',
            Rule::exists('offices', 'id')->where(function ($query) use ($user) {
                $query->where('owner_id', self::accountId($user))
                    ->orWhere(fn ($approved) => self::whereApprovedMember($approved, $user->id));
            }),
        ];
    }

    public function addMember(int $userId, bool $approved = false): void
    {
        $this->refresh();
        $members = $this->memberships()->keyBy('user_id');
        $current = $members->get($userId);
        if ($current === null) {
            $members->put($userId, ['user_id' => $userId, 'approved' => $approved]);
        } elseif ($approved && ! $current['approved']) {
            $members->put($userId, ['user_id' => $userId, 'approved' => true]);
        }
        $this->members = $members->values()->all();
        $this->save();
    }

    public function addJoinRequest(string $email): void
    {
        $email = strtolower(trim($email));
        $requests = collect($this->join_requests ?? [])
            ->map(fn ($item) => strtolower(trim((string) $item)))
            ->filter()
            ->unique()
            ->values();
        if ($email !== '' && ! $requests->contains($email)) {
            $requests->push($email);
        }
        $this->join_requests = $requests->all();
        $this->save();
    }

    /**
     * @return array{id: int, name: string, city: ?string, address: ?string, members: list<int>}
     */
    public function brief(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'city' => $this->city,
            'address' => $this->address,
            'members' => $this->approvedMemberIds(),
        ];
    }
}
