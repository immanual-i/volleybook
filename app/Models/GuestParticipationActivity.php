<?php

namespace App\Models;

use App\Enums\GuestParticipationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $participation_id
 * @property GuestParticipationStatus|null $from_status
 * @property GuestParticipationStatus $to_status
 * @property string|null $reason
 * @property bool $overflow_authorized
 * @property bool $waitlist_override
 * @property CarbonImmutable $created_at
 * @property-read SessionParticipantGuest $participation
 * @property-read User $actor
 */
class GuestParticipationActivity extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_status' => GuestParticipationStatus::class, 'to_status' => GuestParticipationStatus::class, 'overflow_authorized' => 'boolean', 'waitlist_override' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<SessionParticipantGuest, $this> */
    public function participation(): BelongsTo
    {
        return $this->belongsTo(SessionParticipantGuest::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
