<?php

namespace App\Support;

use App\Models\CaseType;
use App\Models\CourtCase;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Casebook
{
    public const FILE_DISK = 'hf';

    public const FILTERS = ['All', 'Today', 'Tomorrow', 'Upcoming', 'Starred', 'Unscheduled', 'District court', 'High court', 'Supreme court'];

    public const PER_PAGE = 10;

    public const COURT_TYPES = [
        'district' => 'District',
        'high' => 'High',
        'supreme' => 'Supreme',
    ];

    public const SUPREME_COURT = 'Supreme Court of India';

    public const TAMIL_NADU = 'Tamil Nadu';

    public const TAMIL_NADU_HIGH_COURT = 'Tamil Nadu High Court';

    public static function caseUniqueId(?string $number, ?string $year): string
    {
        $base = preg_replace('/[^A-Za-z0-9]/', '', trim((string) $number).trim((string) $year)) ?? '';
        if (strlen($base) > 140) {
            $base = substr($base, 0, 140);
        }

        do {
            $suffix = strtoupper(Str::random(6));
            $id = $base !== '' ? $base.$suffix : 'CASE'.$suffix;
        } while (CourtCase::withoutGlobalScopes()->where('case_unique_id', $id)->exists());

        return $id;
    }

    public static function officeUniqueId(): string
    {
        do {
            $id = strtoupper(Str::random(10));
        } while (DB::table('offices')->where('office_unique_id', $id)->exists());

        return $id;
    }

    public const TABS = ['Timeline', 'Documents', 'Templates', 'Parties', 'Tasks', 'Settings'];

    public const PARTY_1 = [
        'Petitioner' => 'Petitioners',
        'Plaintiff' => 'Plaintiffs',
        'Appellant' => 'Appellants',
        'Applicant' => 'Applicants',
    ];

    public const PARTY_2 = [
        'Respondent' => 'Respondents',
        'Defendant' => 'Defendants',
        'Opposite Party' => 'Opposite Parties',
    ];

    public const FOLDERS = ['Pleadings', 'Court Orders', 'Exhibits'];

    public const STATUSES = [
        'pending' => 'Pending',
        'ongoing' => 'Ongoing',
        'stayed' => 'Stayed',
        'disposed' => 'Disposed',
        'dismissed' => 'Dismissed',
        'withdrawn' => 'Withdrawn',
        'settled' => 'Settled',
    ];

    /**
     * @return array{0: string, 1: string}
     */
    public static function statusColor(string $status): array
    {
        return match ($status) {
            'ongoing' => ['#DBEAFE', '#1D4ED8'],
            'stayed', 'withdrawn' => ['#F3F4F6', '#4B5563'],
            'disposed', 'settled' => ['#D1FAE5', '#047857'],
            'dismissed' => ['#FEE2E2', '#B91C1C'],
            default => ['#FEF3C7', '#B45309'],
        };
    }

    public static function status(mixed $value): string
    {
        $key = strtolower(trim((string) $value));

        return match ($key) {
            'active', 'ongoing' => 'ongoing',
            'pending', 'stayed', 'disposed', 'dismissed', 'withdrawn', 'settled' => $key,
            default => 'pending',
        };
    }

    public const FILE_RULE = ['nullable', 'file', 'max:20480', 'mimes:pdf,doc,docx,jpg,jpeg,png,txt,rtf'];

    public static function files(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(self::FILE_DISK);

        return $disk;
    }

    public static function filter(mixed $value): string
    {
        return match ($value) {
            'All', 'All Cases' => 'All',
            'Today', "Today's Hearings" => 'Today',
            'Tomorrow' => 'Tomorrow',
            'Upcoming' => 'Upcoming',
            'Starred' => 'Starred',
            'Unscheduled' => 'Unscheduled',
            'District court' => 'District court',
            'High court' => 'High court',
            'Supreme court' => 'Supreme court',
            default => 'All',
        };
    }

    public static function listPage($query, int $perPage): LengthAwarePaginator
    {
        if ($perPage < 1) {
            $items = $query->get();

            return new Paginator($items, $items->count(), max($items->count(), 1), 1);
        }

        return $query->paginate(min($perPage, 50))->withQueryString();
    }

    public static function applyList($query, string $filter)
    {
        $today = today();

        return match ($filter) {
            'Today' => self::orderByNextHearing(
                $query->whereDate('next_hearing', $today)
            ),
            'Tomorrow' => self::orderByNextHearing(
                $query->whereDate('next_hearing', $today->copy()->addDay())
            ),
            'Upcoming' => self::orderByNextHearing(
                $query->whereDate('next_hearing', '>', $today)
            ),
            'Starred' => self::orderByNextHearing(
                $query->where('star', true)
            ),
            'Unscheduled' => self::orderByNextHearing(
                $query->where(function ($query) use ($today) {
                    $query->whereNull('next_hearing')->orWhereDate('next_hearing', '<', $today);
                })
            ),
            'District court' => self::orderByNextHearing(
                $query->where('court_type', 'district')
            ),
            'High court' => self::orderByNextHearing(
                $query->where('court_type', 'high')
            ),
            'Supreme court' => self::orderByNextHearing(
                $query->where('court_type', 'supreme')
            ),
            default => self::orderByNextHearing($query),
        };
    }

    /**
     * Pinned first, then today → tomorrow → later; past/null hearings last.
     */
    public static function orderByNextHearing($query)
    {
        $today = today()->toDateString();

        return $query
            ->orderByDesc('is_pinned')
            ->orderByRaw(
                'case when next_hearing is null or next_hearing < ? then 1 else 0 end',
                [$today]
            )
            ->orderBy('next_hearing')
            ->orderByDesc('id');
    }

    /**
     * @return array<string, int>
     */
    public static function caseCounts(): array
    {
        $today = today();
        $tomorrow = $today->copy()->addDay();

        return [
            'All' => CourtCase::query()->count(),
            'Today' => CourtCase::query()->whereDate('next_hearing', $today)->count(),
            'Tomorrow' => CourtCase::query()->whereDate('next_hearing', $tomorrow)->count(),
            'Upcoming' => CourtCase::query()->whereDate('next_hearing', '>', $today)->count(),
            'Starred' => CourtCase::query()->where('star', true)->count(),
            'Unscheduled' => CourtCase::query()->where(function ($query) use ($today) {
                $query->whereNull('next_hearing')->orWhereDate('next_hearing', '<', $today);
            })->count(),
            'District court' => CourtCase::query()->where('court_type', 'district')->count(),
            'High court' => CourtCase::query()->where('court_type', 'high')->count(),
            'Supreme court' => CourtCase::query()->where('court_type', 'supreme')->count(),
        ];
    }

    public static function tab(mixed $value): string
    {
        return in_array($value, self::TABS, true) ? $value : 'Timeline';
    }

    /**
     * @param  array<int, mixed>  $selected
     * @param  array<int, mixed>  $partyNames
     * @return array<int, string>
     */
    public static function counselList(array $selected, array $partyNames): array
    {
        $allowed = [];
        foreach ($partyNames as $name) {
            $name = trim((string) $name);
            if ($name !== '') {
                $allowed[$name] = true;
            }
        }

        $chosen = [];
        foreach ($selected as $name) {
            $name = trim((string) $name);
            if ($name !== '' && isset($allowed[$name]) && ! in_array($name, $chosen, true)) {
                $chosen[] = $name;
            }
        }

        return $chosen;
    }

    public static function sizeLabel(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }

    public static function isTamilNadu(?string $state): bool
    {
        $normalized = strtolower((string) preg_replace('/[^a-z]/i', '', (string) $state));

        return $normalized === 'tamilnadu';
    }

    public static function tamilNaduRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            // High court accepts every state; districts are limited in the form.
        };
    }

    public static function districtRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $type = request()->input('court_type');
            if ($type === 'supreme') {
                return;
            }
            if ($type === 'district' && ! filled($value)) {
                $fail('The district field is required.');

                return;
            }
            if ($type === 'high' && self::isTamilNadu(is_string(request()->input('state')) ? request()->input('state') : null) && ! filled($value)) {
                $fail('The district field is required.');
            }
        };
    }

    public static function otherCaseType(string $courtType, string $label): CaseType
    {
        $label = trim(preg_replace('/\s+/', ' ', $label) ?? '');
        $code = mb_substr($label, 0, 20);
        $existing = CaseType::query()
            ->where('court_type', $courtType)
            ->where('code', $code)
            ->first();
        if ($existing) {
            return $existing;
        }

        return CaseType::query()->create([
            'code' => $code,
            'name' => mb_substr($label, 0, 255),
            'category' => 'Other',
            'court_type' => $courtType,
            'sort_order' => ((int) CaseType::query()->where('court_type', $courtType)->max('sort_order')) + 1,
        ]);
    }

    public static function resolveCaseTypeId(?string $courtType, mixed $id, mixed $other): ?int
    {
        $label = trim((string) $other);
        if ($label !== '' && filled($courtType)) {
            return self::otherCaseType($courtType, $label)->id;
        }

        return filled($id) ? (int) $id : null;
    }

    public static function filledNameRule(string $label): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($label): void {
            $filled = collect(is_array($value) ? $value : [])->contains(
                fn ($name) => trim((string) $name) !== ''
            );
            if (! $filled) {
                $fail('A '.$label.' name is required.');
            }
        };
    }

    /**
     * @return array{state: ?string, district: ?string, area: ?string, court: string}
     */
    public static function placedCourt(?string $courtType, ?string $state, ?string $district, ?string $area, ?string $court): array
    {
        $state = filled($state) ? $state : null;
        $district = filled($district) ? $district : null;
        $area = filled($area) ? $area : null;
        $court = trim((string) $court);

        if ($courtType === 'supreme') {
            return [
                'state' => null,
                'district' => null,
                'area' => $area,
                'court' => $court !== '' ? $court : self::SUPREME_COURT,
            ];
        }

        if ($courtType === 'high') {
            $isTamilNadu = self::isTamilNadu($state);

            return [
                'state' => $state,
                'district' => $isTamilNadu ? $district : null,
                'area' => null,
                'court' => $court !== '' ? $court : ($isTamilNadu ? self::TAMIL_NADU_HIGH_COURT : ''),
            ];
        }

        if ($state && $district && $court !== '') {
            IndiaLocations::rememberCourt($state, $district, $court, $area);
        }

        return [
            'state' => $state,
            'district' => $district,
            'area' => $area,
            'court' => $court,
        ];
    }
}
