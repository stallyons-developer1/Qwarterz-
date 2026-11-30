<?php

namespace App\Models;

use App\Support\Edition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A banner ad (image + title + link) from an Advertiser-plan player. Shown on Qwarterz.com only,
 * after an admin approves it, while the advertiser still has the plan.
 */
class Ad extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const PAUSED = 'paused';

    protected $fillable = ['title', 'link_url', 'image_path'];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'impressions' => 'integer',
            'clicks' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Ads that may be shown now: approved, and the owner still has the Advertiser plan and isn't banned.
     *
     * @param  Builder<Ad>  $query
     */
    public function scopeServable(Builder $query): void
    {
        $query->where('status', self::APPROVED)
            ->whereHas('user', fn ($q) => $q
                ->whereNull('banned_at')
                ->whereHas('subscriptions', fn ($q) => $q->where('type', 'advertiser')->active()));
    }

    /** Whether ads should be shown to this viewer (guests included) on this site. */
    public static function showTo(?User $viewer): bool
    {
        return Edition::current()->hasPaidFeatures() && ! $viewer?->canUse('no_ads');
    }

    /** A random ad for one slot; counts the impression. */
    public static function serve(?User $viewer): ?self
    {
        if (! self::showTo($viewer)) {
            return null;
        }

        $ad = self::servable()->inRandomOrder()->first();
        $ad?->increment('impressions');

        return $ad;
    }

    public function imageUrl(): string
    {
        return Storage::disk('public')->url($this->image_path);
    }

    public function clickThroughRate(): ?float
    {
        return $this->impressions > 0 ? round($this->clicks / $this->impressions * 100, 2) : null;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PENDING => 'Waiting for review',
            self::APPROVED => 'Live',
            self::REJECTED => 'Not approved',
            self::PAUSED => 'Paused',
            default => ucfirst($this->status),
        };
    }

    /** Payload for the result-screen slot (loaded by play.js). */
    public function toSlot(): array
    {
        return [
            'title' => $this->title,
            'image' => $this->imageUrl(),
            'url' => route('ads.click', $this),
        ];
    }
}
