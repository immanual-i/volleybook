<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SessionSeriesFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $group_id
 * @property int $created_by
 * @property int $generation_owner_id
 * @property string $title
 * @property string|null $description
 * @property string $location_name
 * @property string|null $location_address
 * @property string $timezone
 * @property int $weekday
 * @property string $local_start_time
 * @property int $duration_minutes
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property int $target_capacity
 * @property int $max_capacity
 * @property bool $is_active
 * @property CarbonImmutable|null $last_generated_at
 * @property array<string, mixed>|null $generation_report
 * @property-read Group $group
 * @property-read User $owner
 * @property-read User $creator
 */
class SessionSeries extends Model
{
    /** @use HasFactory<SessionSeriesFactory> */
    use HasFactory;

    protected $table = 'session_series';

    protected $guarded = ['*'];

    protected $attributes = ['is_active' => true, 'target_capacity' => 12, 'max_capacity' => 14, 'duration_minutes' => 120];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'duration_minutes' => 'integer', 'target_capacity' => 'integer', 'max_capacity' => 'integer', 'is_active' => 'boolean',
            'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'last_generated_at' => 'immutable_datetime', 'generation_report' => 'array'];
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generation_owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<VolleyballSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(VolleyballSession::class);
    }
}
