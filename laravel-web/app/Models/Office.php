<?php

namespace App\Models;

use App\Support\Casebook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Office extends Model
{
    use SoftDeletes;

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

    protected static function booted(): void
    {
        static::creating(function (Office $office) {
            if (! filled($office->office_unique_id)) {
                $office->office_unique_id = Casebook::officeUniqueId();
            }
        });
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function cases(): Builder
    {
        return CourtCase::query()
            ->withoutGlobalScopes()
            ->tap(fn (Builder $query) => CourtCase::whereHasOfficeId($query, (int) $this->id));
    }

    public static function accountId(User $user): int
    {
        return (int) ($user->owner_id ?: $user->id);
    }

    /**
     * Offices are public — every signed-in user can list and search them.
     *
     * @return Collection<int, self>
     */
    public static function forUser(User $user): Collection
    {
        return static::query()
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

    public function isListedMember(User $user): bool
    {
        return $this->memberships()->contains(
            fn (array $row) => (int) $row['user_id'] === (int) $user->id
        );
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
        return true;
    }

    public function isAdmin(User $user): bool
    {
        if ((int) $user->id === (int) $this->owner_id) {
            return true;
        }

        if ((int) ($user->owner_id ?: 0) !== (int) $this->owner_id) {
            return false;
        }

        return in_array($user->role, [User::ROLE_ADMIN, User::ROLE_SUPERADMIN, User::ROLE_CO_ADMIN], true);
    }

    /**
     * @return Collection<int, User>
     */
    public function adminUsers(): Collection
    {
        $accountId = (int) $this->owner_id;

        return User::query()
            ->where(function ($query) use ($accountId) {
                $query->where('id', $accountId)
                    ->orWhere('owner_id', $accountId);
            })
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_SUPERADMIN, User::ROLE_CO_ADMIN])
            ->orderBy('id')
            ->get();
    }

    public static function findByUniqueId(?string $uniqueId): ?self
    {
        $uniqueId = strtoupper(trim((string) $uniqueId));
        if ($uniqueId === '' || preg_match('/^[A-Z0-9]+$/', $uniqueId) !== 1) {
            return null;
        }

        return static::query()->where('office_unique_id', $uniqueId)->first();
    }

    /**
     * @return array<int, mixed>
     */
    public static function idRule(User $user, bool $required = false): array
    {
        return array_values(array_filter([
            $required ? 'required' : 'nullable',
            'array',
            $required ? 'min:1' : null,
        ]));
    }

    public static function requiredForRequest(\Illuminate\Http\Request $request): bool
    {
        $mode = $request->input('mode') ?? \App\Enums\CaseMode::current()?->value;

        return $mode === \App\Enums\CaseMode::Office->value;
    }

    public static function applyJoinedOffice(\Illuminate\Http\Request $request): void
    {
        if (! self::requiredForRequest($request)) {
            return;
        }

        $joined = $request->user()?->joined_office_id;
        if ($joined) {
            $request->merge(['office_id' => [(int) $joined]]);
        }
    }

    public static function joinRequiredMessage(): string
    {
        return 'Please join the office and create cases.';
    }

    /**
     * @return array<int, mixed>
     */
    public static function idItemRule(User $user): array
    {
        return [
            'integer',
            Rule::exists('offices', 'id')->where(function ($query) use ($user) {
                $query->where('owner_id', self::accountId($user))
                    ->orWhere(fn ($approved) => self::whereApprovedMember($approved, $user->id));
            }),
        ];
    }

    /**
     * @return array<int, mixed>
     */
    public static function anyIdItemRule(): array
    {
        return [
            'integer',
            Rule::exists('offices', 'id'),
        ];
    }

    /**
     * @return Collection<int, self>
     */
    public static function allOrdered(): Collection
    {
        return static::query()->orderBy('name')->get();
    }

    /**
     * @param  list<int|string>|int|string|null  $value
     */
    public static function normalizeRequestIds(mixed $value): array
    {
        return CourtCase::parseOfficeIds($value);
    }

    /**
     * @return list<string>
     */
    public static function parseUniqueIds(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $parts = is_array($value)
            ? $value
            : (preg_split('/[\s,]+/', (string) $value) ?: []);

        return collect($parts)
            ->map(fn ($item) => strtoupper(trim((string) $item)))
            ->filter(fn (string $item) => $item !== '' && preg_match('/^[A-Z0-9]+$/', $item) === 1)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Resolve share-form unique office ids into numeric office ids.
     *
     * @return list<int>
     */
    public static function resolveShareOfficeIds(mixed $value): array
    {
        $uniqueIds = self::parseUniqueIds($value);
        if ($uniqueIds === []) {
            return [];
        }

        $found = static::query()
            ->whereIn('office_unique_id', $uniqueIds)
            ->get(['id', 'office_unique_id'])
            ->keyBy(fn (self $office) => strtoupper((string) $office->office_unique_id));

        $missing = [];
        $ids = [];
        foreach ($uniqueIds as $uniqueId) {
            $office = $found->get($uniqueId);
            if ($office === null) {
                $missing[] = $uniqueId;
                continue;
            }
            $ids[] = (int) $office->id;
        }

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'office_id' => 'Unknown office id: '.implode(', ', $missing).'.',
            ]);
        }

        return array_values(array_unique($ids));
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

    public function removeMember(int $userId): void
    {
        $this->refresh();
        $this->members = $this->memberships()
            ->reject(fn (array $row) => (int) $row['user_id'] === (int) $userId)
            ->values()
            ->all();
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
     * @return array{id: int, owner_id: int, office_unique_id: ?string, name: string, city: ?string, address: ?string, members: list<int>, join_requested?: bool}
     */
    public function brief(?User $viewer = null): array
    {
        $data = [
            'id' => $this->id,
            'owner_id' => (int) $this->owner_id,
            'office_unique_id' => $this->office_unique_id,
            'name' => $this->name,
            'city' => $this->city,
            'address' => $this->address,
            'members' => $this->approvedMemberIds(),
        ];

        if ($viewer !== null) {
            $data['join_requested'] = (int) $viewer->joined_office_id !== (int) $this->id
                && $this->isListedMember($viewer)
                && ! $this->hasMember($viewer);
        }

        return $data;
    }
}
