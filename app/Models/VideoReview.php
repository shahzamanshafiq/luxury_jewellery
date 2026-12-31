<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A customer video review. The video is hosted on YouTube and shown on the Customer Reviews page (loaded only when someone presses play). */
class VideoReview extends Model
{
    protected $fillable = ['youtube_id', 'title', 'customer_name', 'caption', 'poster', 'published_on', 'is_published', 'sort_order'];

    protected $casts = [
        'published_on' => 'date',
        'is_published' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /** The order set in Admin, then the newest first. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderByDesc('published_on')->orderByDesc('id');
    }

    /** The 11-character YouTube id from a pasted link (watch, youtu.be, shorts or embed) or from the bare id; null when it is not one. */
    public static function extractYoutubeId(?string $input): ?string
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $input)) {
            return $input;
        }
        if (preg_match('~(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/|v/))([A-Za-z0-9_-]{11})~', $input, $m)) {
            return $m[1];
        }

        return null;
    }

    /** Our own poster when there is one, otherwise the thumbnail YouTube makes. */
    public function getPosterUrlAttribute(): string
    {
        if ($this->poster) {
            return Str::startsWith($this->poster, ['http://', 'https://']) ? $this->poster : asset(ltrim($this->poster, '/'));
        }

        return 'https://i.ytimg.com/vi/'.$this->youtube_id.'/hqdefault.jpg';
    }

    public function getEmbedUrlAttribute(): string
    {
        return 'https://www.youtube-nocookie.com/embed/'.$this->youtube_id;
    }

    public function getWatchUrlAttribute(): string
    {
        return 'https://www.youtube.com/watch?v='.$this->youtube_id;
    }
}
