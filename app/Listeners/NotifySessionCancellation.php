<?php

namespace App\Listeners;

use App\Enums\SessionNoticeType;
use App\Events\SessionCancelled;
use App\Models\User;
use App\Models\VolleyballSession;
use App\Notifications\SessionNotice;

class NotifySessionCancellation
{
    public function handle(SessionCancelled $event): void
    {
        $session = VolleyballSession::with('group')->where('group_id', $event->groupId)->find($event->sessionId);
        if (! $session) {
            return;
        }
        $recipients = $session->group->organisers()->get()->merge(User::whereIn('id', $event->playerIds)->get())->unique('id');
        $notice = new SessionNotice(SessionNoticeType::SessionCancelled, $session->id);
        foreach ($recipients as $recipient) {
            if ($notice->shouldSend($recipient, 'mail')) {
                $recipient->notify($notice);
            }
        }
    }
}
