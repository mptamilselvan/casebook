<?php

namespace App\Models;

use App\Mail\OfficeJoinRequestMail;
use App\Support\OneSignal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OfficeJoinInvite extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'office_id',
        'requester_id',
        'admin_id',
        'email',
        'title',
        'sent_at',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public static function notifyAdmins(Office $office, User $requester): void
    {
        $email = Str::lower(trim((string) $requester->email));
        $requesterName = trim((string) $requester->name);
        if ($requesterName === '') {
            $requesterName = $email;
        }
        $title = $office->name.' · '.$requesterName;
        $message = $requesterName.' wants to join '.$office->name.'. Approve to allow access.';

        $admins = $office->adminUsers()
            ->reject(fn (User $admin) => (int) $admin->id === (int) $requester->id)
            ->values();

        if ($admins->isEmpty()) {
            $owner = User::query()->find($office->owner_id);
            if ($owner !== null && (int) $owner->id !== (int) $requester->id) {
                $admins = collect([$owner]);
            }
        }

        foreach ($admins as $admin) {
            $invite = static::query()->firstOrNew([
                'office_id' => $office->id,
                'requester_id' => $requester->id,
                'admin_id' => $admin->id,
            ]);
            $invite->email = $email;
            $invite->title = $title;
            $invite->sent_at = now();
            if (! $invite->exists) {
                $invite->approved_at = null;
            }
            $invite->save();

            if ($invite->approved_at !== null) {
                continue;
            }

            try {
                Mail::to($admin->email)->send(new OfficeJoinRequestMail($office, $requester, $admin));
            } catch (\Throwable $exception) {
                report($exception);
            }

            try {
                app(OneSignal::class)->notifyUser($admin->id, $office->name, $message, [
                    'type' => 'office_join',
                    'action' => 'approve_office_join',
                    'office_id' => $office->id,
                    'requester_id' => $requester->id,
                    'invite_id' => $invite->id,
                ]);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }

    public function markApproved(): void
    {
        if ($this->approved_at !== null) {
            return;
        }

        $this->forceFill(['approved_at' => now()])->save();
    }

    public static function approveFor(Office $office, User $requester): void
    {
        $office->addMember((int) $requester->id, true);
        $requester->joinOffice($office);

        static::query()
            ->where('office_id', $office->id)
            ->where('requester_id', $requester->id)
            ->whereNull('approved_at')
            ->update(['approved_at' => now()]);
    }
}
