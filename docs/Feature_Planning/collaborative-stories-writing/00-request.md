# Collaborative writing: assignment, writing, publication, credit — request

*Second slice of `collaborative-stories-activities` (first `docs/Feature_Planning/collaborative-stories-activities/`, then `docs/Feature_Planning/_done/collaborative-stories-activities.md`), which ships before this one. Written by the agent that split it, from the user's request and the refined spec.*

## What the first slice leaves in place

A Calendar activity type « Écriture collaborative » (`app/Domains/Calendar/Private/Activities/CollaborativeStory/`) with:

- a settings row per activity: sign-up deadline, the attached story (`base_story_id`) and the account that made it acceptable (`base_story_owner_id`);
- « Le Jardin », one account for the whole site: the Config parameter `calendar.collaborative_story_garden_user_id`, set by admins (decided at the try-out of the first slice, in place of a designation per activity);
- participants: confirmed members, with free-text availability.

Chapters are still written and scheduled by hand on the account that owns the story.

## What I want

**Vocabulary.** Gestionnaire: moderator, admin or tech-admin. Plume: participant assigned to a chapter. Mention des plumes: the line crediting them in the chapter's author note.

**Assignment**, by hand, by gestionnaires
1. A gestionnaire sets the number of chapters.
2. For each chapter: one or more participants, a writing deadline, a publication date equal to or later than it. Both dates increase with the chapter order.
3. A participant may have several chapters. Only participants can be assigned; a gestionnaire who wants to write signs up.
4. Assignment and dates can change until the chapter is published, then they are frozen.

**Writing**
1. The window of chapter N opens when chapter N-1 is published (at once for chapter 1) and closes at its writing deadline. Moving the deadline later reopens it.
2. A plume enters a title, the text (rich text, no images) and an optional author note, and saves as often as they like. No chapter credit is spent.
3. Each save is stored as the story's unpublished chapter. Plumes get no other right on the story or its other chapters.
4. Co-plumes share one text. A save made from an outdated text is refused once: the plume keeps what they typed, sees the current version, and can then save over it knowingly.
5. The note limit is the usual 1000 characters less the room for the mention des plumes, and the form says the mention will be added.
6. Gestionnaires can read the current text at any time.

**Publication**
1. At its publication date a chapter with text is published automatically and behaves like any chapter (library, comments, quotes, annotations, reading-list notifications).
2. A chapter without text is never published, and later chapters do not publish before it. The planning shows it as late; gestionnaires give new dates or reassign.

**Credit**
1. When an assigned chapter is published for the first time, by the schedule or by hand, a line is added to its author note: « Chapitre écrit par Alice. », « … par Alice et Bruno. », « … par Alice, Bruno et Chloé. ».
2. It names the plumes assigned at that moment, by current pseudonym, in plain text without links. No plume, no line.
3. It is a separate paragraph after the existing note, which is untouched, or the whole note if there was none.
4. It is added once: never again on republication or later saves, and never restored if the story account edits or removes it.

**Lifecycle**
- Plume deactivated or deleted: unassigned from unpublished chapters; saved text stays. A published mention keeps the old pseudonym, as it does after a rename.
- Activity deleted: the story and its chapters remain; pending publications are cancelled.
- Activity ended or archived: no more writing.
- Story deleted, or its owner no longer an author of it: writing is closed and the page says so.
- Chapter deleted or unpublished by the story account or moderation: not recreated or republished automatically.

## Why

Joanne's points: assign each chapter to one or more authors, who can edit only their own chapter; ideally not before the previous chapter is published; publish on dates agreed in advance.

## Constraints or ideas I already have

**Decided by the user**
- D1: the story is authored by the managing gestionnaire's own account or by the account designated as « Le Jardin ».
- D2: writers are credited automatically in the chapter's author note; no separate per-chapter signature.

**Assumptions from the first refinement (reversible unless noted)**
- Plumes are not story collaborators, because collaborators can edit every chapter (costly to reverse).
- An empty chapter is held and blocks the next ones; text present at the date is published as is.
- Writing deadline and publication date are two fields.
- Plumes count as readers for comments on their chapter.
- A finished story needs no new lock.

**Found in the code on 2026-12-26 — proposals for DESIGN, check them again**
- *Deptrac.* `CalendarPrivate → StoryPublic` exists. New methods on `StoryPublicApi` need no new edge. Calendar must not touch `ChapterService` or `Chapter`.
- *Story API.* Three operations are missing: read a draft with its text; create or update an unpublished chapter; publish one. A fourth appends the mention to the note. Pass the owner's id (`base_story_owner_id`) and let Story refuse unless that account is still an author of the story: Story keeps an invariant of its own, and the caller checks the plume.
- *Do not reuse `createChapter()` / `updateChapter()` as they are.* They take a `ChapterRequest`, spend the acting user's credits, and `updateChapter()` can change the publication status and `publish_at`. Extract the shared part first, without behaviour change, in its own phase with a checkpoint on the chapter create and edit pages.
- *Sanitising.* It happens in `ChapterRequest::prepareForValidation()`: Purifier `strict-with-links`, then `HtmlLinkUtils::stripExternalLinks()`, for text and note. A call through the API skips it, so Story must sanitise inside the API, with the same code. That profile allows no image. Escape pseudonyms before building the mention.
- *Blank text.* `content: required` accepts `<p><br></p>`. Test the text without tags.
- *Block documents.* A chapter edited in advanced mode has `content_blocks`, and `content` is only their rendering. A plain-text save would set the blocks to null and lose images and layout. Refuse the plume's save on such a chapter, with a message, rather than convert it. The story account can cause this by opening the chapter in the normal form.
- *Concurrent saves.* Compare a fingerprint of title, text and note, computed by Story under a row lock, with the one the form was loaded with. It also catches an edit made by the story account in the normal form, which a counter in Calendar would miss. Two co-plumes making the first save together must create one chapter only.
- *Creating the chapter at the first non-blank save*, instead of at assignment, means no empty chapter ever exists in the story, and chapters are appended in order because each window waits for the previous publication.
- *Publication.* `story:publish-scheduled-chapters` publishes any unpublished chapter whose `publish_at` has passed, empty or not, and moderation can empty a draft after it was saved. So keep the date in Calendar, leave `publish_at` null, and publish from a Calendar command (every 5 minutes in `bootstrap/app.php`, like the quote contest). Holding, ordering, and cancelling on activity deletion then come without extra work. If the story account sets `publish_at` itself or publishes by hand, Story publishes the chapter, which is allowed.
- *Publishing twice.* `publishScheduledChapter()` trusts the model it is given. Lock and re-read the row, so that two runs, or a plume's save at the same moment, cannot collide.
- *Mention.* `ChapterPublished` is emitted by both the schedule and the edit form, synchronously, inside the publishing transaction, and neither path saves the chapter afterwards. One Calendar listener can therefore cover both, with a "credited" timestamp on the assignment claimed once. A failure there must not cancel the publication; the Calendar command can add a missing mention later. Appending changes neither the word count nor the "last edited" date.
- *Reading drafts.* `ChapterPolicy::view` and `StoryPolicy::view` already let moderators, admins and tech-admins open any unpublished chapter at its normal address, so gestionnaires need only a link. Plumes must not: they see their text through the activity form alone. Test that a plume, another participant and a plume of another chapter each get a refusal on a draft that is not theirs.
- *Existing effects to know.* Story authors get the existing co-author notification at each save. Statistics credit chapters and words to the story's authors, not to the plumes. Reading lists notify on `ChapterPublished` only, so saving a draft tells readers nothing.
- *Possible split.* If the plan is too long: assignment and writing form first, automatic publication and credit second. In between, the planned dates would not publish anything, so the screen would have to say so.

## Questions for REFINE

- May two activities use the same story, or a story that already has chapters? Nothing prevents either today.
- What do other participants and members see of the planning: everyone's, or only their own chapters?
- What happens to a chapter assigned to nobody once its window is open?

## Explicitly out of scope

- Notifications to plumes and gestionnaires: next task, `collaborative-stories-notifications`.
- Word-count constraints, automatic assignment, structured availability.
- Plumes editing the story's title, summary or cover.
- Discord publication; contacting participants outside the site.
