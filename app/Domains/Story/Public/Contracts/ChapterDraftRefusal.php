<?php

declare(strict_types=1);

namespace App\Domains\Story\Public\Contracts;

/**
 * Why StoryPublicApi refused to read or save a chapter draft.
 */
enum ChapterDraftRefusal: string
{
    /** Story deleted (soft or not), or the given owner is not among its authors. */
    case StoryUnavailable = 'story_unavailable';
    /** Chapter gone, or not of this story. */
    case ChapterMissing = 'chapter_missing';
    /** Published now or ever: its text is no longer a draft. */
    case AlreadyPublished = 'already_published';
    /** Written in blocks (advanced mode): a draft save would lose them. */
    case BlockDocument = 'block_document';
    /** The chapter changed since the text the save started from. */
    case Stale = 'stale';
}
