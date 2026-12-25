<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Listeners;

use App\Domains\Auth\Public\Events\UserDeactivated;
use App\Domains\Auth\Public\Events\UserDeleted;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryParticipantService;

/** A user who goes away is signed out of every collaborative-story activity. */
final class RemoveParticipantOnUserRemoved
{
    public function __construct(
        private readonly CollaborativeStoryParticipantService $participants,
    ) {}

    public function handle(UserDeleted|UserDeactivated $event): void
    {
        $this->participants->removeUser($event->userId);
    }
}
