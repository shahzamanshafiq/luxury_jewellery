<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of the rate history: who changed a raw rate, the margin or a bar premium, when, and the values before and after. */
class RateAudit extends Model
{
    protected $table = 'rate_audit';

    protected $fillable = ['user_id', 'scope', 'subject', 'label', 'before_value', 'after_value', 'via'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}