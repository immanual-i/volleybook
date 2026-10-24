<?php

namespace App\Livewire\Groups;

use App\Actions\Groups\AddVerifiedMember;
use App\Actions\Groups\ChangeMemberRole;
use App\Actions\Groups\RemoveGroupMember;
use App\Enums\GroupRole;
use App\Models\Group;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Group members')]
class Members extends Component
{
    use WithPagination;

    #[Locked]
    public Group $group;

    public string $email = '';

    public string $search = '';

    public function mount(Group $group): void
    {
        Gate::authorize('manageMembers', $group);
        $this->group = $group;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function addMember(AddVerifiedMember $add): void
    {
        Gate::authorize('manageMembers', $this->group->fresh());
        $this->validate(['email' => ['required', 'email', 'max:255']]);
        $add->execute(Auth::user(), $this->group, $this->email);
        $this->reset('email', 'search');
        $this->resetPage();
        Flux::toast(variant: 'success', text: __('Player added to your group.'));
    }

    public function changeRole(int $membershipId, string $role, ChangeMemberRole $change): void
    {
        Gate::authorize('manageMembers', $this->group->fresh());
        Validator::make(['role' => $role], ['role' => [Rule::enum(GroupRole::class)]])->validate();
        $change->execute(Auth::user(), $this->group, $membershipId, GroupRole::from($role));
        $this->resetErrorBag();

        if (! Gate::allows('manageMembers', $this->group->fresh())) {
            $this->redirectRoute('dashboard', navigate: true);

            return;
        }

        Flux::toast(variant: 'success', text: __('Member role updated.'));
    }

    public function removeMember(int $membershipId, RemoveGroupMember $remove): void
    {
        Gate::authorize('manageMembers', $this->group->fresh());
        $remove->execute(Auth::user(), $this->group, $membershipId);
        $this->resetErrorBag();
        $this->resetPage();

        if (! Gate::allows('manageMembers', $this->group->fresh())) {
            $this->redirectRoute('dashboard', navigate: true);

            return;
        }

        Flux::toast(variant: 'success', text: __('Member removed from your group.'));
    }

    public function render(): View
    {
        $this->group->refresh();
        Gate::authorize('manageMembers', $this->group);
        $search = mb_substr(trim($this->search), 0, 100);

        $memberships = $this->group->memberships()->with('user')
            ->when($search !== '', fn ($query) => $query->whereHas('user', fn ($users) => $users
                ->where(fn ($users) => $users->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'))))
            ->orderBy('joined_at')->orderBy('id')->paginate(15);

        return view('livewire.groups.members', ['memberships' => $memberships, 'roles' => GroupRole::cases()]);
    }
}
