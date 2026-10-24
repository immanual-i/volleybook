<?php

namespace App\Livewire\Groups;

use App\Enums\GroupRole;
use App\Models\Group;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Your group')]
class Overview extends Component
{
    #[Locked]
    public Group $group;

    public function mount(Group $group): void
    {
        Gate::authorize('view', $group);
        $this->group = $group;
    }

    public function render(): View
    {
        $this->group->refresh();
        Gate::authorize('view', $this->group);

        return view('livewire.groups.overview', [
            'role' => $this->group->roleFor(Auth::user()),
            'memberCount' => $this->group->memberships()->count(),
            'organiserCount' => $this->group->memberships()->whereIn('role', [GroupRole::Admin, GroupRole::Organiser])->count(),
        ]);
    }
}
