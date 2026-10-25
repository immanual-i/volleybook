<?php

namespace App\Models;

use Database\Factories\GuestPlayerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $group_id
 * @property int $created_by
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property-read Group $group
 */
class GuestPlayer extends Model
{
    /** @use HasFactory<GuestPlayerFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<SessionParticipantGuest, $this> */
    public function participations(): HasMany
    {
        return $this->hasMany(SessionParticipantGuest::class);
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }
}
