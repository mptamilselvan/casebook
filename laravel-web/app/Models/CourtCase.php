<?php

namespace App\Models;

use App\Enums\CaseMode;
use App\Mail\ShareCase;
use App\Support\Casebook;
use App\Support\Usage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CourtCase extends Model
{
    use SoftDeletes;

    protected $table = 'cases';

    protected $fillable = [
        'user_id',
        'office_id',
        'title',
        'parties_label',
        'state',
        'district',
        'area',
        'court',
        'client_phone',
        'case_number',
        'case_unique_id',
        'allowed_users',
        'case_year',
        'case_type_id',
        'type',
        'status',
        'priority',
        'next_hearing',
        'judge',
        'stage',
        'is_pinned',
        'star',
        'tasks',
        'party1_role',
        'party2_role',
        'mode',
        'counsel',
        'court_type',
    ];

    protected function casts(): array
    {
        return [
            'next_hearing' => 'date',
            'is_pinned' => 'boolean',
            'star' => 'boolean',
            'counsel' => 'array',
            'allowed_users' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('owner', function (Builder $builder) {
            $user = auth()->user() ?? request()->user();
            if ($user === null) {
                return;
            }

            $builder->where(function (Builder $query) use ($builder, $user) {
                if ($user->owner_id) {
                    $query->where(function (Builder $assigned) use ($builder, $user) {
                        $assigned->where($builder->qualifyColumn('user_id'), $user->owner_id)
                            ->whereIn($builder->qualifyColumn('id'), function ($inner) use ($user) {
                                $inner->select('case_id')
                                    ->from('case_user')
                                    ->where('user_id', $user->id);
                            });
                    });
                } else {
                    $query->where($builder->qualifyColumn('user_id'), $user->id);
                }

                self::orWhereSharedOffice($query, $builder, $user);
                self::orWhereApprovedShare($query, $builder, $user);
                self::orWhereJoinedOffice($query, $builder, $user);
            });
        });

        static::addGlobalScope('mode', function (Builder $builder) {
            $mode = CaseMode::current();
            if ($mode === null) {
                return;
            }

            // Cases list/detail follow the logged-in workspace mode only.
            $builder->where($builder->qualifyColumn('mode'), $mode->value);
        });

        static::creating(function (CourtCase $case) {
            $user = auth()->user() ?? request()->user();
            if ($user !== null) {
                $case->user_id = $user->owner_id ?: $user->id;
                if (! filled($case->mode)) {
                    $case->mode = CaseMode::current()?->value ?? CaseMode::Personal->value;
                }
            }
            if (! filled($case->case_unique_id)) {
                $case->case_unique_id = Casebook::caseUniqueId($case->case_number, $case->case_year);
            }
        });

        static::created(function (CourtCase $case) {
            $user = auth()->user() ?? request()->user();
            if ($user && $user->owner_id && (int) $case->user_id === (int) $user->owner_id) {
                $case->viewers()->syncWithoutDetaching([$user->id]);
            }

            if ($case->user_id) {
                Usage::change((int) $case->user_id, cases: 1);
            }
        });

        static::deleting(function (CourtCase $case) {
            if (! $case->user_id) {
                return;
            }

            $bytes = (int) $case->documents()->withoutGlobalScope('owner')->sum('bytes')
                + (int) $case->events()->withoutGlobalScope('owner')->sum('bytes');
            Usage::change((int) $case->user_id, bytes: -$bytes, cases: -1);
        });
    }

    /**
     * @param  list<int|string>|int|string|null  $value
     * @return list<int>
     */
    public static function parseOfficeIds(mixed $value): array
    {
        if (is_array($value)) {
            $parts = $value;
        } elseif (is_int($value) || (is_string($value) && preg_match('/^\d+$/', trim($value)))) {
            $parts = [(int) $value];
        } elseif (is_string($value) && trim($value) !== '') {
            $parts = explode(',', $value);
        } else {
            $parts = [];
        }

        return collect($parts)
            ->map(fn ($id) => (int) trim((string) $id))
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  list<int|string>|int|string|null  $value
     */
    public static function encodeOfficeIds(mixed $value): ?string
    {
        $ids = self::parseOfficeIds($value);

        return $ids === [] ? null : implode(',', $ids);
    }

    /**
     * @return list<int>
     */
    public function officeIds(): array
    {
        return self::parseOfficeIds($this->office_id);
    }

    /**
     * @return Collection<int, Office>
     */
    public function offices(): Collection
    {
        $ids = $this->officeIds();
        if ($ids === []) {
            return collect();
        }

        return Office::query()->whereIn('id', $ids)->orderBy('name')->get();
    }

    /**
     * @param  list<int|string>|int|string|null  $ids
     */
    public function mergeOfficeIds(mixed $ids): void
    {
        $this->office_id = self::encodeOfficeIds([...$this->officeIds(), ...self::parseOfficeIds($ids)]);
        $this->save();
    }

    public static function whereHasOfficeId(Builder $query, int $officeId): Builder
    {
        return self::whereHasAnyOfficeId($query, [$officeId]);
    }

    /**
     * @param  list<int>  $officeIds
     */
    public static function whereHasAnyOfficeId(Builder $query, array $officeIds): Builder
    {
        $officeIds = array_values(array_unique(array_filter(
            array_map(fn ($id) => (int) $id, $officeIds),
            fn (int $id) => $id > 0,
        )));
        if ($officeIds === []) {
            return $query->whereRaw('0 = 1');
        }

        $column = $query->qualifyColumn('office_id');
        $sqlite = $query->getConnection()->getDriverName() === 'sqlite';

        return $query->where(function (Builder $match) use ($column, $officeIds, $sqlite) {
            $match->whereNotNull($column)->where($column, '!=', '');
            $match->where(function (Builder $any) use ($column, $officeIds, $sqlite) {
                foreach ($officeIds as $officeId) {
                    if ($sqlite) {
                        $any->orWhereRaw("(',' || {$column} || ',') LIKE ?", ['%,'.$officeId.',%']);
                    } else {
                        $any->orWhereRaw("FIND_IN_SET(?, {$column})", [$officeId]);
                    }
                }
            });
        });
    }

    protected static function orWhereSharedOffice(Builder $query, Builder $builder, User $user): void
    {
        $column = $builder->qualifyColumn('office_id');
        $query->orWhere(function (Builder $shared) use ($column, $user) {
            $shared->whereNotNull($column)
                ->where($column, '!=', '')
                ->whereExists(function ($inner) use ($column, $user) {
                    $inner->selectRaw('1')
                        ->from('offices')
                        ->where(function ($officeQuery) use ($user) {
                            $officeQuery->where('owner_id', Office::accountId($user))
                                ->orWhere(fn ($approved) => Office::whereApprovedMember($approved, (int) $user->id));
                        });
                    if ($inner->getConnection()->getDriverName() === 'sqlite') {
                        $inner->whereRaw("(',' || {$column} || ',') LIKE ('%,' || offices.id || ',%')");
                    } else {
                        $inner->whereRaw("FIND_IN_SET(offices.id, {$column})");
                    }
                });
        });
    }

    protected static function orWhereJoinedOffice(Builder $query, Builder $builder, User $user): void
    {
        $joinedOfficeId = (int) ($user->getAttributes()['joined_office_id'] ?? $user->joined_office_id ?? 0);
        if ($joinedOfficeId <= 0) {
            return;
        }

        $column = $builder->qualifyColumn('office_id');
        $sqlite = $builder->getQuery()->getConnection()->getDriverName() === 'sqlite';
        $query->orWhere(function ($joined) use ($column, $joinedOfficeId, $sqlite) {
            $joined->whereNotNull($column)->where($column, '!=', '');
            if ($sqlite) {
                $joined->whereRaw("(',' || {$column} || ',') LIKE ?", ['%,'.$joinedOfficeId.',%']);
            } else {
                $joined->whereRaw("FIND_IN_SET(?, {$column})", [$joinedOfficeId]);
            }
        });
    }

    protected static function orWhereApprovedShare(Builder $query, Builder $builder, User $user): void
    {
        $email = Str::lower(trim((string) $user->email));
        if ($email === '') {
            return;
        }

        // Match approved share entries by email; office_id is not required.
        // MySQL JSON columns re-serialize with spaces; SQLite/Eloquent text stays compact.
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $email);
        $column = $builder->qualifyColumn('allowed_users');
        $query->orWhere(function (Builder $shared) use ($column, $escaped) {
            $shared->whereRaw(
                $column." like ? escape '!'",
                ['%"email":"'.$escaped.'","approved":true%']
            )->orWhereRaw(
                $column." like ? escape '!'",
                ['%"email": "'.$escaped.'", "approved": true%']
            );
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function caseType(): BelongsTo
    {
        return $this->belongsTo(CaseType::class);
    }

    public function viewers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'case_user', 'case_id', 'user_id');
    }

    public function caseParties(): HasMany
    {
        return $this->hasMany(CaseParty::class, 'case_id')->orderBy('side')->orderBy('sort_order');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CaseEvent::class, 'case_id')->orderByDesc('event_date')->orderByDesc('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'case_id')->latest();
    }

    /**
     * Invite office owners to approve a shared case before linking office ids.
     *
     * @param  list<int>  $officeIds
     */
    public function inviteOfficeShares(array $officeIds): void
    {
        $officeIds = array_values(array_unique(array_filter(
            array_map(fn ($id) => (int) $id, $officeIds),
            fn (int $id) => $id > 0,
        )));
        if ($officeIds === []) {
            throw ValidationException::withMessages([
                'office_id' => 'Enter a valid office unique id.',
            ]);
        }

        $offices = Office::query()
            ->whereIn('id', $officeIds)
            ->with('owner')
            ->get()
            ->keyBy('id');

        $notified = [];
        foreach ($officeIds as $officeId) {
            $office = $offices->get($officeId);
            if ($office === null) {
                throw ValidationException::withMessages([
                    'office_id' => 'Enter a valid office unique id.',
                ]);
            }

            $owner = $office->owner;
            $email = Str::lower(trim((string) ($owner?->email ?? '')));
            if ($owner === null || $email === '') {
                throw ValidationException::withMessages([
                    'office_id' => 'Office '.$office->name.' has no owner email to notify.',
                ]);
            }

            $this->allowEmail($email, $officeId);

            if (isset($notified[$email])) {
                continue;
            }

            Mail::to($email)->send(new ShareCase($this, $email, $office->name));
            CaseShareInvite::notifyShare($this, $email);
            $notified[$email] = true;
        }
    }

    public function allowEmail(string $email, ?int $officeId = null): void
    {
        $email = Str::lower(trim($email));
        $rows = collect($this->allowed_users ?? [])
            ->filter(fn ($row) => is_array($row) && filled($row['email'] ?? null))
            ->map(fn ($row) => $this->normalizeAllowedUser($row))
            ->keyBy('email');

        $row = $rows->get($email) ?? [
            'email' => $email,
            'approved' => false,
            'office_ids' => [],
        ];

        if ($officeId && $officeId > 0 && ! in_array($officeId, $row['office_ids'], true)) {
            $row['office_ids'][] = $officeId;
            $row['office_ids'] = array_values(array_unique($row['office_ids']));
        }

        $rows[$email] = $row;
        $this->allowed_users = $rows->map(fn (array $item) => $this->exportAllowedUser($item))->values()->all();
        $this->save();

        if (($row['approved'] ?? false) && $officeId && $officeId > 0) {
            $this->mergeOfficeIds([$officeId]);
        }
    }

    public function approveEmail(string $email): void
    {
        $email = Str::lower(trim($email));
        $rows = collect($this->allowed_users ?? [])
            ->filter(fn ($row) => is_array($row) && filled($row['email'] ?? null))
            ->map(fn ($row) => $this->normalizeAllowedUser($row))
            ->keyBy('email');

        $row = $rows->get($email) ?? [
            'email' => $email,
            'approved' => false,
            'office_ids' => [],
        ];
        $officeIds = $row['office_ids'];
        $row['approved'] = true;
        $rows[$email] = $row;

        $this->allowed_users = $rows->map(fn (array $item) => $this->exportAllowedUser($item))->values()->all();
        $this->save();

        if ($officeIds !== []) {
            $this->mergeOfficeIds($officeIds);
        }

        CaseShareInvite::query()
            ->where('case_id', $this->id)
            ->where('email', $email)
            ->whereNull('approved_at')
            ->update(['approved_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{email: string, approved: bool, office_ids: list<int>}
     */
    private function normalizeAllowedUser(array $row): array
    {
        $officeIds = self::parseOfficeIds($row['office_ids'] ?? null);
        $legacy = (int) ($row['office_id'] ?? 0);
        if ($legacy > 0) {
            $officeIds[] = $legacy;
        }

        return [
            'email' => Str::lower((string) $row['email']),
            'approved' => (bool) ($row['approved'] ?? false),
            'office_ids' => array_values(array_unique(array_filter($officeIds, fn (int $id) => $id > 0))),
        ];
    }

    /**
     * @param  array{email: string, approved: bool, office_ids: list<int>}  $row
     * @return array{email: string, approved: bool}|array{email: string, approved: bool, office_ids: list<int>}
     */
    private function exportAllowedUser(array $row): array
    {
        $exported = [
            'email' => $row['email'],
            'approved' => $row['approved'],
        ];
        if ($row['office_ids'] !== []) {
            $exported['office_ids'] = array_values($row['office_ids']);
        }

        return $exported;
    }

    public function isSharedWith(?User $user): bool
    {
        if ($user === null || (int) $user->id === (int) $this->user_id) {
            return false;
        }

        $email = Str::lower(trim((string) $user->email));
        if ($email === '') {
            return false;
        }

        return collect($this->allowed_users ?? [])
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => $this->normalizeAllowedUser($row))
            ->contains(fn (array $row) => $row['email'] === $email && $row['approved']);
    }

    public function syncPartiesLabel(): void
    {
        $this->load('caseParties');

        $left = $this->caseParties->where('side', 1)->pluck('name')->map(fn ($name) => trim((string) $name))->filter()->implode(', ');
        $right = $this->caseParties->where('side', 2)->pluck('name')->map(fn ($name) => trim((string) $name))->filter()->implode(', ');

        $this->parties_label = ($left !== '' ? $left : $this->party1_role)
            .' vs. '
            .($right !== '' ? $right : $this->party2_role);
        $this->save();
    }

    public function deleteStoredFiles(): void
    {
        $disk = Casebook::files();

        foreach ($this->documents as $document) {
            if ($document->file_path) {
                $disk->delete($document->file_path);
            }
        }

        foreach ($this->events as $event) {
            if ($event->file_path) {
                $disk->delete($event->file_path);
            }
        }
    }
}
