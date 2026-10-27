<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\SessionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $volleyball_session_id
 * @property int $user_id
 * @property BookingStatus $status
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $rejection_reason
 * @property CarbonImmutable|null $waitlisted_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable $created_at
 * @property-read VolleyballSession $session
 * @property-read User $user
 */
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    protected $attributes = ['status' => 'pending'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'reviewed_at' => 'immutable_datetime',
            'waitlisted_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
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

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Timing/state only; callers must still authorize ownership and group membership. */
    public function withdrawalIsOpen(): bool
    {
        return $this->session->status === SessionStatus::Published && $this->session->starts_at->isFuture()
            && $this->status->isActive()
            && ($this->status !== BookingStatus::Approved || $this->session->cancellation_deadline_at->isFuture());
    }

    /** @return HasMany<BookingActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(BookingActivity::class);
    }
}
