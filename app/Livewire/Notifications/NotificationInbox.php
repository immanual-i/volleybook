<?php

namespace App\Livewire\Notifications;

use App\Models\Group;
use App\Notifications\SessionNotice;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class NotificationInbox extends Component
{
    use WithPagination;

    #[Url]
    public string $filter = 'all';

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    private function authorizedGroup(): Group
    {
        $group = Group::defaultGroup();
        abort_unless($group !== null, 404);
        Gate::authorize('view', $group);

        return $group;
    }

    public function markRead(string $notificationId): void
    {
        $group = $this->authorizedGroup();
        Auth::user()->notifications()->where('type', SessionNotice::class)->where('data->group_id', $group->id)->findOrFail($notificationId)->markAsRead();
        $this->resetPage();
    }

    public function markAllRead(): void
    {
        $group = $this->authorizedGroup();
        Auth::user()->unreadNotifications()->where('type', SessionNotice::class)->where('data->group_id', $group->id)->update(['read_at' => now()]);
        $this->resetPage();
    }

    public function render(): View
    {
        $group = Group::defaultGroup();
        $allowed = $group !== null && Gate::allows('view', $group);
        $query = Auth::user()->notifications()->where('type', SessionNotice::class)->where('data->group_id', $allowed ? $group->id : 0);
        $unread = (clone $query)->whereNull('read_at')->count();
        if ($this->filter === 'unread') {
            $query->whereNull('read_at');
        }

        return view('livewire.notifications.inbox', ['hasGroup' => $allowed, 'unread' => $unread, 'notifications' => $query->latest('created_at')->orderByDesc('id')->paginate(15)])->title('Notifications');
    }
}
