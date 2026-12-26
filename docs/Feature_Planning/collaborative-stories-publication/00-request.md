# Collaborative writing: automatic publication at the planned date — request

*Split from `collaborative-stories-writing`, which ships before this one (`docs/Feature_Planning/collaborative-stories-writing/`, then `docs/Feature_Planning/_done/collaborative-stories-writing.md`). Written by the agent that split it, from the user's request and the refined spec.*

## What the earlier slices leave in place

A Calendar activity « Écriture collaborative » (`app/Domains/Calendar/Private/Activities/CollaborativeStory/`):

- members sign up; gestionnaires (moderator, admin, tech-admin) keep a planning: ordered chapters, each with its « plumes » (assigned participants), a writing deadline and a planned publication date;
- a plume writes in the activity page once the previous chapter is published; the text is an unpublished chapter of the attached story;
- the story account (the account that authors the story) publishes each chapter by hand, from the ordinary chapter form. The planned date publishes nothing, and the screens say « Dates indicatives : les chapitres sont publiés à la main par le compte de l'histoire. »;
- at a chapter's first publication, however it happens, its plumes are credited once in the author note and the next chapter opens for writing.

## What I want

1. At its publication date (checked every 5 minutes), a planned chapter is published if it has a text, at least one plume, the previous planned chapter has been published, and the story is available with the story account among its authors. It then behaves like any chapter: library, comments, quotes, reading-list notifications.
2. Otherwise it waits, and so do the following chapters. The planning shows it « En retard », and « sans plume » to gestionnaires when that is the reason.
3. It leaves this state when gestionnaires assign someone, give new dates or remove it, or when the story account publishes it by hand. If the obstacle disappears without a planning change (story restored, for example), it is published at the next check.
4. The text is published as last saved, without approval by a gestionnaire.
5. A chapter due before the end of the activity is still published if the check runs just after the end.
6. A chapter withdrawn or deleted after its publication is never republished or recreated.
7. The sentence « Dates indicatives… » goes, on the activity page and on the edit page. The date is no longer only planned.
8. Deleting the activity cancels what was not published yet.

## Why

Joanne's points: publish the chapters on dates agreed in advance, without someone having to be there.

## Constraints or ideas I already have

**Decided by the user**
- A chapter whose turn has come and that nobody is assigned to waits. Gestionnaires see it marked « sans plume », and later chapters wait until they assign someone or remove it.
- The planning is seen by all participants and by gestionnaires, by nobody else.
- One unfinished collaborative activity per story.

**Assumptions from the earlier refinements (reversible)**
- The rule also holds when the departed writer left a saved text: without a plume it is not published automatically. The story account can still publish it by hand, uncredited.
- An empty chapter is held and blocks the next ones; a text present at the date is published as it is.
- Late chapters never shift later dates.
- The story account keeps all its rights: it can publish earlier, or set its own date in the chapter form.

**Design constraints — check them against the code as shipped**
- *Dates stay in Calendar.* Do not fill Story's `publish_at`: `story:publish-scheduled-chapters` publishes an empty chapter and ignores the order. Use a Calendar command every 5 minutes in `bootstrap/app.php`, like `calendar:quote-contest-notify`.
- *Publishing goes through `StoryPublicApi`*, by one new method. Like the draft methods of the earlier slice, it receives the story, the owner account and the chapter, and refuses by itself: story deleted, account no longer an author, chapter of another story, already published once, blank text (test the text without tags or spaces, including non-breaking ones).
- *`ChapterService::publishScheduledChapter()` trusts the model it receives.* Lock and re-read the row, so that two runs, a save by a plume or the story account's own schedule cannot collide. The existing command must keep working: a change there needs a checkpoint on scheduled chapters.
- *Lock order*: the activity row first, then the chapter row, as everywhere in the plugin.
- *Credit and next turn need nothing new*: `ChapterPublished` already triggers them, after commit. The command should also call the publication service's `settle()`, which adds a mention that failed earlier.
- *One chapter per activity and per run at most*: the next one could not be written before the previous one was published.
- One activity's failure must not stop the others.
- Story already tells its authors of a scheduled publication (`ChapterScheduledPublishedNotification`).
- No new deptrac edge is expected.

## Questions for REFINE

- **Activities under way when this ships.** Their dates were only indicative, so a chapter whose date has passed and that someone deliberately held back would be published by the first run. Publish them, or only dates that come after the release? Suggestion: leave past dates to the story account.
- A chapter held past the end of the activity whose obstacle then disappears (story restored a month later): still published? Suggestion: no, once the activity has ended for more than a short delay.
- A chapter that the story account turned into a block document (advanced mode) and that holds only images: does it count as having a text?

## Explicitly out of scope

- Notifications to plumes and gestionnaires: `collaborative-stories-notifications`, the task after this one.
- Approval before publication; shifting dates automatically; Discord publication.
