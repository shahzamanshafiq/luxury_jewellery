<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A raw market rate per tola typed in by the staff (one row per category: 24K, 22K, 21K, 18K gold, 999 silver). */
class RateInput extends Model
{
    protected $fillable = ['key', 'metal', 'label', 'raw_per_tola', 'premium_percent', 'updated_by'];

    protected $casts = ['raw_per_tola' => 'float', 'premium_percent' => 'float'];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}