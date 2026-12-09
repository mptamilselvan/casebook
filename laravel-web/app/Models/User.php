<?php

namespace App\Models;

use App\Mail\VerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'photo', 'mobile', 'password', 'role', 'owner_id', 'joined_office_id', 'joined_office_role', 'is_enabled', 'plan_id', 'price_id', 'plan_name', 'plan_created_date', 'billing_interval', 'razorpay_subscription_id', 'subscription_status', 'plan_renews_on', 'email_otp', 'email_otp_expires_at'])]
#[Hidden(['password', 'remember_token', 'email_otp'])]
class User extends Authenticatable implements MustVerifyEmail
{
    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_CO_ADMIN = 'co-admin';

    public const ROLE_ELDER = 'elder';

    public const ROLE_MEMBER = 'member';

    public const ROLES = [
        self::ROLE_SUPERADMIN,
        self::ROLE_ADMIN,
        self::ROLE_CO_ADMIN,
        self::ROLE_ELDER,
        self::ROLE_MEMBER,
    ];

    /** @var list<string> */
    public const OFFICE_ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_CO_ADMIN,
        self::ROLE_ELDER,
        self::ROLE_MEMBER,
    ];

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, MustVerifyEmailTrait, Notifiable;

    protected $attributes = [
        'role' => self::ROLE_ADMIN,
        'is_enabled' => true,
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (! filled($user->role)) {
                $user->role = self::ROLE_ADMIN;
            }
        });
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN;
    }

    public function roleName(): string
    {
        return Role::SLUGS[$this->role] ?? $this->role;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(self::class, 'owner_id');
    }

    public function joinedOffice(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'joined_office_id');
    }

    public function joinOffice(Office $office, ?string $role = null): void
    {
        if ($role === null) {
            $isOfficeOwner = (int) $office->owner_id === (int) $this->id
                || $office->belongsToAccount($this);
            $role = $isOfficeOwner ? self::ROLE_ADMIN : self::ROLE_MEMBER;
        }

        $role = strtolower(trim((string) $role));
        if ($role === '') {
            $role = self::ROLE_MEMBER;
        }

        $updates = [];
        if ((int) $this->joined_office_id !== (int) $office->id) {
            $updates['joined_office_id'] = $office->id;
        }
        if ((string) $this->joined_office_role !== $role) {
            $updates['joined_office_role'] = $role;
        }
        if ($updates === []) {
            return;
        }

        $this->forceFill($updates)->save();
    }

    public function clearJoinedOffice(?Office $office = null): void
    {
        if ($this->joined_office_id === null && $this->joined_office_role === null) {
            return;
        }

        if ($office !== null && $this->joined_office_id !== null && (int) $this->joined_office_id !== (int) $office->id) {
            return;
        }

        $this->forceFill([
            'joined_office_id' => null,
            'joined_office_role' => null,
        ])->save();
    }

    public function joinedOfficeRoleLabel(): string
    {
        $role = trim((string) $this->joined_office_role);

        return $role === '' ? '' : ucfirst($role);
    }

    public function people(): HasMany
    {
        return $this->hasMany(self::class, 'owner_id');
    }

    public function cases(): HasMany
    {
        return $this->hasMany(CourtCase::class);
    }

    public function assignedCases(): BelongsToMany
    {
        return $this->belongsToMany(CourtCase::class, 'case_user', 'user_id', 'case_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function usage(): HasOne
    {
        return $this->hasOne(UserUsage::class);
    }

    public function price(): BelongsTo
    {
        return $this->belongsTo(Price::class);
    }

    public function assignFreePlan(): void
    {
        if ($this->plan_id !== null) {
            return;
        }

        $plan = Plan::query()->with('prices')->where('code', Plan::FREE)->first();
        $price = $plan?->inrPrice();
        if ($plan === null || $price === null) {
            return;
        }

        $this->assignPlan($plan, $price);
    }

    /**
     * @param  array{id?: string|null, status?: string|null, renews_on?: string|null}  $subscription
     */
    public function assignPlan(Plan $plan, Price $price, array $subscription = []): void
    {
        $previous = $this->plan_id ? Plan::query()->find($this->plan_id) : null;
        $changingPlan = $previous === null || (int) $previous->id !== (int) $plan->id;
        $free = $price->amount === 0;
        $carriedCases = (int) $this->carried_cases;
        $carriedSpace = (int) $this->carried_space_gb;
        if ($changingPlan && $previous !== null && $plan->sort_order > $previous->sort_order) {
            $carriedCases += (int) ($previous->cases_limit ?? 0);
            $carriedSpace += (int) $previous->space_limit;
        } elseif ($changingPlan && $previous !== null && $plan->sort_order < $previous->sort_order) {
            $carriedCases = 0;
            $carriedSpace = 0;
        }

        $this->forceFill([
            'plan_id' => $plan->id,
            'price_id' => $price->id,
            'plan_name' => $plan->name,
            'carried_cases' => $carriedCases,
            'carried_space_gb' => $carriedSpace,
            'plan_created_date' => $this->plan_created_date === null || $changingPlan
                ? now()->toDateString()
                : $this->plan_created_date,
            'billing_interval' => $free ? null : $price->interval,
            'razorpay_subscription_id' => $free ? null : ($subscription['id'] ?? $this->razorpay_subscription_id),
            'subscription_status' => $free ? null : ($subscription['status'] ?? 'active'),
            'plan_renews_on' => $free ? null : ($subscription['renews_on'] ?? $this->plan_renews_on),
        ])->save();
    }

    /**
     * @return array{cases: int|null, space_gb: int|null}
     */
    public function allowance(): array
    {
        $this->loadMissing('plan');
        $plan = $this->plan;
        $cases = $plan?->cases_limit;
        if ($cases !== null) {
            $cases += (int) $this->carried_cases;
        }

        return [
            'cases' => $cases,
            'space_gb' => $plan === null ? null : (int) $plan->space_limit + (int) $this->carried_space_gb,
        ];
    }

    public function sendEmailVerificationNotification(): void
    {
        Mail::to($this)->send(new VerifyEmail($this));
    }

    public static function photoUrl(?string $photo): ?string
    {
        $photo = trim((string) $photo);

        if ($photo === '') {
            return null;
        }

        $path = parse_url($photo, PHP_URL_PATH) ?: $photo;
        $marker = '/storage/profiles/';
        $position = strpos($path, $marker);

        if ($position === false) {
            return $photo;
        }

        return asset('storage/profiles/'.basename($path));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'email_otp_expires_at' => 'datetime',
            'password' => 'hashed',
            'is_enabled' => 'boolean',
            'joined_office_id' => 'integer',
            'plan_created_date' => 'date',
            'plan_renews_on' => 'date',
        ];
    }
}
