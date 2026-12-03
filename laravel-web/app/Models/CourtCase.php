<?php

namespace App\Models;

use App\Enums\CaseMode;
use App\Support\Casebook;
use App\Support\Usage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

                $query->orWhereIn($builder->qualifyColumn('office_id'), function ($inner) use ($user) {
                    $inner->select('id')->from('offices');
                    Office::whereApprovedMember($inner, (int) $user->id);
                });
            });
        });

        static::addGlobalScope('mode', function (Builder $builder) {
            $mode = CaseMode::current();
            $user = auth()->user() ?? request()->user();
            if ($mode === null) {
                return;
            }

            $builder->where(function (Builder $query) use ($builder, $mode, $user) {
                $query->where($builder->qualifyColumn('mode'), $mode->value);
                if ($user === null) {
                    return;
                }

                $query->orWhereIn($builder->qualifyColumn('office_id'), function ($inner) use ($user) {
                    $inner->select('id')->from('offices');
                    Office::whereApprovedMember($inner, (int) $user->id);
                });
            });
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

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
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

    public function allowEmail(string $email): void
    {
        $email = Str::lower(trim($email));
        $rows = collect($this->allowed_users ?? [])
            ->filter(fn ($row) => is_array($row) && filled($row['email'] ?? null))
            ->reject(fn ($row) => Str::lower((string) $row['email']) === $email)
            ->map(fn ($row) => [
                'email' => Str::lower((string) $row['email']),
                'approved' => (bool) ($row['approved'] ?? false),
            ])
            ->values()
            ->all();
        $rows[] = [
            'email' => $email,
            'approved' => false,
        ];

        $this->allowed_users = $rows;
        $this->save();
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
