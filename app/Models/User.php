<?php

namespace App\Models;

use App\Game\Level;
use App\Support\Countries;
use App\Support\Edition;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Cashier\Billable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'country',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'settings' => 'array',
            'rating' => 'integer',
            'ranked_wins' => 'integer',
            'ranked_losses' => 'integer',
            'ranked_draws' => 'integer',
            'is_admin' => 'boolean',
            'banned_at' => 'datetime',
        ];
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    public function ban(?string $reason): void
    {
        $this->forceFill(['banned_at' => now(), 'ban_reason' => $reason])->save();
    }

    public function unban(): void
    {
        $this->forceFill(['banned_at' => null, 'ban_reason' => null])->save();
    }

    /**
     * @return HasMany<SoloGame, $this>
     */
    public function soloGames(): HasMany
    {
        return $this->hasMany(SoloGame::class);
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    /** What other players see (online list, battle scoreboard). */
    public function presenceInfo(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'avatar' => $this->avatarUrl(),
            'country' => $this->country,
        ];
    }

    /**
     * @return HasMany<BattlePlayer, $this>
     */
    public function battlePlayers(): HasMany
    {
        return $this->hasMany(BattlePlayer::class);
    }

    /**
     * @return HasMany<ContestEntry, $this>
     */
    public function contestEntries(): HasMany
    {
        return $this->hasMany(ContestEntry::class);
    }

    /**
     * @return HasMany<Ad, $this>
     */
    public function ads(): HasMany
    {
        return $this->hasMany(Ad::class);
    }

    public function countryName(): ?string
    {
        return Countries::name($this->country);
    }

    /**
     * Whether the player may use a feature (multiplayer, group, messaging, ranking, no_ads, upload_ads).
     * Breeze: multiplayer, group and messaging are free; nothing paid exists there.
     * Qwarterz: unlocked by an active plan that includes the feature.
     */
    public function canUse(string $feature): bool
    {
        if (Edition::current()->isBreeze()) {
            return in_array($feature, config('qwarterz.breeze_free_features'), true);
        }

        foreach (config('qwarterz.plans') as $plan => $config) {
            if (in_array($feature, $config['features'], true) && $this->subscribed($plan)) {
                return true;
            }
        }

        return false;
    }

    /** Lowest winning time (ms) on a level, or null. */
    public function bestTime(Level $level): ?int
    {
        $best = $this->soloGames()->where('level', $level->value)->where('status', SoloGame::WON)->min('time_ms');

        return $best === null ? null : (int) $best;
    }
}
