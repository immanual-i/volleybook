<?php

namespace App\Models;

use App\Enums\GroupRole;
use Database\Factories\GroupUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $group_id
 * @property int $user_id
 * @property GroupRole $role
 * @property Carbon $joined_at
 * @property-read Group $group
 * @property-read User $user
 */
#[Fillable(['group_id', 'user_id', 'role', 'joined_at'])]
class GroupUser extends Pivot
{
    /** @use HasFactory<GroupUserFactory> */
    use HasFactory;

    protected $table = 'group_user';

    public $incrementing = true;

    protected function casts(): array
    {
        return ['role' => GroupRole::class, 'joined_at' => 'datetime'];
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
