<?php

namespace App\Models;

use App\Services\RatePremium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of the premium history: who changed a size's buy/sell premium, when, and the rates that came out of it. */
class RatePremiumChange extends Model
{
    protected $fillable = [
        'user_id', 'metal_rate_id', 'key', 'metal', 'label',
        'buy_type_before', 'buy_value_before', 'buy_type', 'buy_value',
        'sell_type_before', 'sell_value_before', 'sell_type', 'sell_value',
        'final_buy', 'final_sell', 'via',
    ];

    protected $casts = [
        'buy_value_before' => 'float', 'buy_value' => 'float',
        'sell_value_before' => 'float', 'sell_value' => 'float',
        'final_buy' => 'float', 'final_sell' => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "Gold 1 Tola" or "Silver 1 Tola (Silver price (not bar))". */
    public function lineName(): string
    {
        return ucfirst($this->metal).' '.$this->label;
    }

    /** "+0.5%", "-Rs. 500", "none" for the buy or sell premium after the change, and before it. */
    public function describe(string $side, bool $before = false): string
    {
        $p = $side === 'sell' ? 'sell' : 'buy';
        $type = $before ? $this->{$p.'_type_before'} : $this->{$p.'_type'};
        $value = $before ? $this->{$p.'_value_before'} : $this->{$p.'_value'};

        return $value === null ? '–' : RatePremium::describe($type, (float) $value);
    }

    public function buyChanged(): bool
    {
        return $this->buy_value_before === null || $this->buy_type_before !== $this->buy_type || abs($this->buy_value - $this->buy_value_before) > 1e-9;
    }

    public function sellChanged(): bool
    {
        return $this->sell_value_before === null || $this->sell_type_before !== $this->sell_type || abs($this->sell_value - $this->sell_value_before) > 1e-9;
    }
}
