<?php

namespace App\Models;

use App\Enums\GroupRole;
use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $timezone
 * @property bool $is_active
 */
#[Fillable(['name', 'slug', 'description', 'timezone', 'is_active'])]
class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public static function defaultGroup(): ?self
    {
        return self::where('slug', config('volleyhub.default_group_slug'))->first();
    }

    public function isDefault(): bool
    {
        return $this->slug === config('volleyhub.default_group_slug');
    }

    /** @return HasMany<GroupUser, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(GroupUser::class);
    }

    /** @return BelongsToMany<User, $this, GroupUser> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(GroupUser::class)
            ->withPivot(['id', 'role', 'joined_at'])
            ->withTimestamps();
    }

    /** @return HasMany<GuestPlayer, $this> */
    public function guests(): HasMany
    {
        return $this->hasMany(GuestPlayer::class);
    }

    /** @return HasMany<SessionSeries, $this> */
    public function sessionSeries(): HasMany
    {
        return $this->hasMany(SessionSeries::class);
    }

    /** @return BelongsToMany<User, $this, GroupUser> */
    public function organisers(): BelongsToMany
    {
        return $this->users()->wherePivotIn('role', [GroupRole::Admin->value, GroupRole::Organiser->value])->whereNotNull('email_verified_at');
    }

    public function roleFor(User $user): ?GroupRole
    {
        // Query the current membership, never a previously loaded permission cache.
        return $this->memberships()->where('user_id', $user->id)->first()?->role;
    }

    /** @return HasMany<VolleyballSession, $this> */
    public function volleyballSessions(): HasMany
    {
        return $this->hasMany(VolleyballSession::class);
    }
}
