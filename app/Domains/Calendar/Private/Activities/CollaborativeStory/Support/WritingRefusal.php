<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Support;

/**
 * Why a member may not write a planned chapter now. `NotAssigned` also covers an
 * unknown chapter and a chapter of another activity: it says nothing about them.
 */
enum WritingRefusal: string
{
    case NotAssigned = 'not_assigned';
    case NotActive = 'not_active';
    case PreviousNotPublished = 'previous_not_published';
    case DeadlinePassed = 'deadline_passed';
    case AlreadyPublished = 'already_published';
    case NoStory = 'no_story';
    case StoryUnavailable = 'story_unavailable';
    case OwnerNotAuthor = 'owner_not_author';
    case BlockDocument = 'block_document';
    case ChapterMissing = 'chapter_missing';
}
