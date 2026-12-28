<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The premium for one bar weight (gold or silver): none, a percentage of the metal value, or a fixed amount per bar. */
class BarPremium extends Model
{
    public const TYPES = ['none' => 'No premium', 'percent' => 'Percentage (%)', 'fixed' => 'Fixed (Rs per bar)'];

    protected $table = 'bar_premiums';

    protected $fillable = ['metal', 'weight_key', 'grams', 'label', 'type', 'value', 'updated_by'];

    protected $casts = ['grams' => 'float', 'value' => 'float'];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** What this premium adds to a bar whose metal is worth $base (never makes the price negative). */
    public function amount(float $base): float
    {
        return match ($this->type) {
            'percent' => round($base * $this->value / 100, 6),
            'fixed' => $this->value,
            default => 0.0,
        };
    }

    /** "none", "+2%", "+Rs. 500" ... */
    public function describe(): string
    {
        $text = rtrim(rtrim(number_format(abs($this->value), 6, '.', ','), '0'), '.');

        return match (true) {
            $this->type === 'none' || abs($this->value) < 1e-9 => 'none',
            $this->type === 'fixed' => ($this->value < 0 ? '-' : '+').'Rs. '.$text,
            default => ($this->value < 0 ? '-' : '+').$text.'%',
        };
    }
}