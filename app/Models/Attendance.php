<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Carbon\CarbonImmutable;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $volleyball_session_id
 * @property int|null $user_id
 * @property int|null $guest_player_id
 * @property AttendanceStatus $status
 * @property int $marked_by
 * @property CarbonImmutable $marked_at
 * @property-read VolleyballSession $session
 * @property-read User|null $user
 * @property-read GuestPlayer|null $guest
 * @property-read User $marker
 */
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['status' => AttendanceStatus::class, 'marked_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<VolleyballSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(VolleyballSession::class, 'volleyball_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<GuestPlayer, $this> */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(GuestPlayer::class, 'guest_player_id');
    }

    /** @return BelongsTo<User, $this> */
    public function marker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
