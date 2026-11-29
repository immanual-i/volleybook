<?php

namespace App\Listeners;

use App\Enums\SessionNoticeType;
use App\Events\WaitlistVacancyAvailable;
use App\Models\VolleyballSession;
use App\Notifications\SessionNotice;

class NotifyWaitlistVacancy
{
    public function handle(WaitlistVacancyAvailable $event): void
    {
        $session = VolleyballSession::with('group')->where('group_id', $event->groupId)->find($event->sessionId);
        if (! $session) {
            return;
        }
        $notice = new SessionNotice(SessionNoticeType::Vacancy, $session->id);
        foreach ($session->group->organisers()->get() as $recipient) {
            if ($notice->shouldSend($recipient, 'mail')) {
                $recipient->notify($notice);
            }
        }
    }
}
