<?php

namespace App\Models;

use App\Support\OneSignal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseCloneInvite extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'case_id',
        'requester_id',
        'owner_id',
        'title',
        'sent_at',
        'approved_at',
        'cloned_case_id',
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

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function clonedCase(): BelongsTo
    {
        return $this->belongsTo(CourtCase::class, 'cloned_case_id');
    }

    public static function notifyClone(CourtCase $case, User $requester, User $owner): self
    {
        $title = filled($case->title)
            ? 'Clone request · '.$case->title
            : 'A case clone was requested';
        $requesterName = trim((string) $requester->name);
        $message = $requesterName !== ''
            ? $requesterName.' asked to clone this case. Approve to copy it to their office.'
            : 'Approve to copy this case to the requester\'s office.';

        $invite = static::query()->firstOrNew([
            'case_id' => $case->id,
            'requester_id' => $requester->id,
        ]);
        $invite->owner_id = $owner->id;
        $invite->title = $title;
        $invite->sent_at = now();
        $invite->approved_at = null;
        $invite->cloned_case_id = null;
        $invite->save();

        app(OneSignal::class)->notifyUser($owner->id, $title, $message, [
            'type' => 'case_clone',
            'action' => 'approve_case_clone',
            'case_id' => $case->id,
            'invite_id' => $invite->id,
            'requester_id' => $requester->id,
        ]);

        return $invite;
    }

    public function markApproved(CourtCase $cloned): void
    {
        $this->forceFill([
            'approved_at' => now(),
            'cloned_case_id' => $cloned->id,
        ])->save();
    }
}
