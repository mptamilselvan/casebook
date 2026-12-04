<?php

namespace App\Models;

use App\Support\OneSignal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CaseShareInvite extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'case_id',
        'user_id',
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

    public function courtCase(): BelongsTo
    {
        return $this->belongsTo(CourtCase::class, 'case_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function notifyShare(CourtCase $case, string $email): void
    {
        $email = Str::lower(trim($email));
        $invitee = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        if ($invitee === null) {
            return;
        }

        $title = filled($case->title)
            ? 'Case shared with you · '.$case->title
            : 'A case was shared with you';
        $message = filled($case->case_unique_id)
            ? 'Approve access. Case id: '.$case->case_unique_id
            : 'Open notifications and approve access to this case.';

        $invite = static::query()->firstOrNew([
            'case_id' => $case->id,
            'user_id' => $invitee->id,
        ]);
        $invite->email = $email;
        $invite->title = $title;
        $invite->sent_at = now();
        if (! $invite->exists) {
            $invite->approved_at = null;
        }
        $invite->save();

        if ($invite->approved_at !== null) {
            return;
        }

        app(OneSignal::class)->notifyUser($invitee->id, $title, $message, [
            'type' => 'case_share',
            'action' => 'approve_share',
            'case_id' => $case->id,
            'invite_id' => $invite->id,
        ]);
    }

    public function markApproved(): void
    {
        if ($this->approved_at !== null) {
            return;
        }

        $this->forceFill(['approved_at' => now()])->save();
    }
}
