<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\GuestParticipationStatus;
use App\Enums\SessionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\VolleyballSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $group_id
 * @property int $created_by
 * @property string $title
 * @property string|null $description
 * @property string $location_name
 * @property string|null $location_address
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property int $target_capacity
 * @property int $max_capacity
 * @property CarbonImmutable|null $booking_opens_at
 * @property CarbonImmutable|null $booking_closes_at
 * @property CarbonImmutable $cancellation_deadline_at
 * @property CarbonImmutable|null $published_at
 * @property SessionStatus $status
 * @property-read Group $group
 * @property-read User $creator
 */
#[Fillable(['title', 'description', 'location_name', 'location_address', 'starts_at', 'ends_at', 'target_capacity', 'max_capacity', 'booking_opens_at', 'booking_closes_at', 'cancellation_deadline_at'])]
class VolleyballSession extends Model
{
    /** @use HasFactory<VolleyballSessionFactory> */
    use HasFactory;

    protected $attributes = ['target_capacity' => 12, 'max_capacity' => 14, 'status' => 'draft'];

    protected function casts(): array
    {
        return [
            'status' => SessionStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'booking_opens_at' => 'immutable_datetime',
            'booking_closes_at' => 'immutable_datetime',
            'cancellation_deadline_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'target_capacity' => 'integer',
            'max_capacity' => 'integer',
        ];
    }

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

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return HasMany<SessionParticipantGuest, $this> */
    public function guestParticipations(): HasMany
    {
        return $this->hasMany(SessionParticipantGuest::class);
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function confirmedCount(): int
    {
        return $this->bookings()->where('status', BookingStatus::Approved)->count()
            + $this->guestParticipations()->where('status', GuestParticipationStatus::Approved)->count();
    }

    public function bookingIsOpen(): bool
    {
        return $this->status === SessionStatus::Published && $this->published_at !== null && $this->starts_at->isFuture()
            && ($this->booking_opens_at === null || $this->booking_opens_at->lessThanOrEqualTo(now()))
            && ($this->booking_closes_at === null || $this->booking_closes_at->greaterThan(now()));
    }

    /** @param Builder<VolleyballSession> $query */
    public function scopePublishedHistory(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('status', '!=', SessionStatus::Draft);
    }
}
