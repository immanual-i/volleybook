<?php

namespace App\Models;

use App\Enums\GuestParticipationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SessionParticipantGuestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $volleyball_session_id
 * @property int $guest_player_id
 * @property int $added_by
 * @property GuestParticipationStatus $status
 * @property CarbonImmutable|null $cancelled_at
 * @property-read VolleyballSession $session
 * @property-read GuestPlayer $guest
 */
class SessionParticipantGuest extends Model
{
    /** @use HasFactory<SessionParticipantGuestFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'approved'];

    protected function casts(): array
    {
        return ['status' => GuestParticipationStatus::class, 'cancelled_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<VolleyballSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(VolleyballSession::class, 'volleyball_session_id');
    }

    /** @return BelongsTo<GuestPlayer, $this> */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(GuestPlayer::class, 'guest_player_id');
    }

    /** @return BelongsTo<User, $this> */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** @return HasMany<GuestParticipationActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(GuestParticipationActivity::class, 'participation_id');
    }
}
