<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUsersCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseParty extends Model
{
    use BelongsToUsersCase;

    protected $fillable = [
        'side',
        'name',
        'phone',
        'sort_order',
    ];

    public function courtCase(): BelongsTo
    {
        return $this->belongsTo(CourtCase::class, 'case_id');
    }
}
