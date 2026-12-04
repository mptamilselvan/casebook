<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class District extends Model
{
    protected $fillable = ['state_id', 'name', 'court_type'];

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function courts(): HasMany
    {
        return $this->hasMany(Court::class);
    }

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class);
    }
}
