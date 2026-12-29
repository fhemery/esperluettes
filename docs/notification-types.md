# Notification types catalog

> **Auto-generated** by `php artisan notifications:export-types-doc`. Do not edit by hand.

Generated at: 2026-12-27T10:44:35+00:00 (`locale`: `fr`)

## Group: Commentaires (`comments`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `story.chapter.comment` | `App\Domains\Story\Public\Notifications\ChapterCommentNotification` | J'ai reçu un commentaire sur l'une de mes histoires ou un de mes commentaires a reçu une réponse | `comment_id`, `author_name`, `author_slug`, `chapter_title`, `story_slug`, `chapter_slug`, `is_reply`, `story_name` | no | yes | all authenticated users |
| `story.chapter.root_comment` | `App\Domains\Story\Public\Notifications\ChapterRootCommentNotification` | J'ai reçu un commentaire sur l'une de mes histoires | `comment_id`, `author_name`, `author_slug`, `chapter_title`, `story_slug`, `chapter_slug`, `story_name` | no | no | all authenticated users |
| `story.chapter.reply_comment` | `App\Domains\Story\Public\Notifications\ChapterReplyCommentNotification` | Un de mes commentaires a reçu une réponse | `comment_id`, `author_name`, `author_slug`, `chapter_title`, `story_slug`, `chapter_slug`, `story_name` | no | no | all authenticated users |

## Group: Collaboration (`collaboration`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `story.coauthor.chapter.created` | `App\Domains\Story\Public\Notifications\CoAuthorChapterCreatedNotification` | Un·e de mes co-auteurices a créé un chapitre sur une de nos histoires | `user_name`, `user_slug`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug` | no | no | all authenticated users |
| `story.coauthor.chapter.updated` | `App\Domains\Story\Public\Notifications\CoAuthorChapterUpdatedNotification` | Un·e de mes co-auteurices a modifié un chapitre sur une de nos histoires | `user_name`, `user_slug`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug` | no | no | all authenticated users |
| `story.coauthor.chapter.deleted` | `App\Domains\Story\Public\Notifications\CoAuthorChapterDeletedNotification` | Un·e de mes co-auteurices a supprimé un chapitre sur une de nos histoires | `user_name`, `user_slug`, `story_title`, `story_slug`, `chapter_title` | no | no | all authenticated users |
| `story.collaborator.role_given` | `App\Domains\Story\Public\Notifications\CollaboratorRoleGivenNotification` | Un rôle de collaborateurice (auteurice, bêta-lecteurice...) m'a été accordé | `user_name`, `user_slug`, `story_title`, `story_slug`, `role` | no | no | all authenticated users |
| `story.collaborator.removed` | `App\Domains\Story\Public\Notifications\CollaboratorRemovedNotification` | Un rôle de collaborateurice (bêta-lecteurice...) m'a été retiré | `user_name`, `user_slug`, `story_title`, `story_slug` | no | no | all authenticated users |
| `story.collaborator.left` | `App\Domains\Story\Public\Notifications\CollaboratorLeftNotification` | Un·e collaborateurice a quitté une histoire | `user_name`, `user_slug`, `story_title`, `story_slug` | no | no | all authenticated users |

## Group: Publication (`publication`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `story.chapter.scheduled_published` | `App\Domains\Story\Public\Notifications\ChapterScheduledPublishedNotification` | Un de mes chapitres a été publié automatiquement à la date planifiée | `story_title`, `story_slug`, `chapter_title`, `chapter_slug` | no | no | all authenticated users |

## Group: Pile à Lire (PAL) (`readlist`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `readlist.story.added` | `App\Domains\ReadList\Public\Notifications\ReadListAddedNotification` | Une de mes histoires a été ajoutée à une PAL | `reader_name`, `reader_slug`, `story_title`, `story_slug` | no | no | all authenticated users |
| `readlist.chapter.published` | `App\Domains\ReadList\Public\Notifications\ReadListChapterPublishedNotification` | Un nouveau chapitre d'une histoire de ma PAL a été publié | `author_name`, `author_slug`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug` | no | no | all authenticated users |
| `readlist.chapter.unpublished` | `App\Domains\ReadList\Public\Notifications\ReadListChapterUnpublishedNotification` | Un chapitre d'une histoire de ma PAL a été dépublié | `author_name`, `author_slug`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug` | no | no | all authenticated users |
| `readlist.story.deleted` | `App\Domains\ReadList\Public\Notifications\ReadListStoryDeletedNotification` | Une histoire de ma PAL a été supprimée | `author_name`, `author_slug`, `story_title` | no | no | all authenticated users |
| `readlist.story.unpublished` | `App\Domains\ReadList\Public\Notifications\ReadListStoryUnpublishedNotification` | Une histoire de ma PAL a été dépubliée | `author_name`, `author_slug`, `story_title` | no | no | all authenticated users |
| `readlist.story.republished` | `App\Domains\ReadList\Public\Notifications\ReadListStoryRepublishedNotification` | Une histoire de ma PAL a été republiée | `author_name`, `author_slug`, `story_title`, `story_slug` | no | no | all authenticated users |
| `readlist.story.completed` | `App\Domains\ReadList\Public\Notifications\ReadListStoryCompletedNotification` | Une histoire de ma PAL a été marquée comme terminée | `author_name`, `author_slug`, `story_title`, `story_slug` | no | no | all authenticated users |

## Group: Actualités (`news`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `news.published` | `App\Domains\News\Public\Notifications\NewsPublishedNotification` | Une actualité d'être publiée sur le site | `news_title`, `news_slug` | no | no | all authenticated users |

## Group: Commentaires d'actualités (`news-comments`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `news.reply_comment` | `App\Domains\News\Public\Notifications\NewsReplyCommentNotification` | Un de mes commentaires d'actualité a reçu une réponse | `comment_id`, `author_name`, `author_slug`, `news_title`, `news_slug` | no | no | all authenticated users |

## Group: Promotions & modération (`moderation`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `moderation.report.submitted` | `App\Domains\Moderation\Public\Notifications\ReportSubmittedNotification` | Un nouveau signalement a été déposé | `user_name` | no | no | moderator, admin, tech-admin |
| `auth.promotion.accepted` | `App\Domains\Auth\Public\Notifications\PromotionAcceptedNotification` | Ma demande de promotion a été acceptée | `user_name` | yes | no | all authenticated users |
| `auth.promotion.rejected` | `App\Domains\Auth\Public\Notifications\PromotionRejectedNotification` | Ma demande de promotion a été refusée | `user_name` | yes | no | all authenticated users |
| `auth.promotion.requested` | `App\Domains\Auth\Public\Notifications\PromotionRequestedNotification` | Une nouvelle demande de promotion a été déposée | `user_name`, `user_slug` | no | no | moderator, admin, tech-admin |

## Group: Suivi (`follow`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `follow.new_follower` | `App\Domains\Follow\Private\Notifications\NewFollowerNotification` | Une Esperluette vous suit | `follower_id`, `follower_name`, `follower_slug` | no | no | all authenticated users |
| `follow.new_story` | `App\Domains\Follow\Private\Notifications\NewStoryNotification` | Une Esperluette que vous suivez a publié une nouvelle histoire | `author_id`, `author_name`, `author_slug`, `story_id`, `story_title`, `story_slug` | no | no | all authenticated users |

## Group: Citations (`quote`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `quote.chapter_quoted` | `App\Domains\Quote\Public\Notifications\ChapterQuotedNotification` | Quelqu'un a cité un passage de votre chapitre | `quoter_id`, `quoter_name`, `quoter_slug`, `chapter_id`, `chapter_title`, `chapter_slug`, `story_id`, `story_title`, `story_slug` | no | no | all authenticated users |

## Group: Fanarts (`fanart`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `fanart.submitted` | `App\Domains\Fanart\Public\Notifications\FanartSubmittedNotification` | Quelqu'un a proposé un fanart sur l'une de mes histoires | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |
| `fanart.accepted` | `App\Domains\Fanart\Public\Notifications\FanartAcceptedNotification` | Un de mes fanarts a été accepté | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |
| `fanart.declined` | `App\Domains\Fanart\Public\Notifications\FanartDeclinedNotification` | Un de mes fanarts a été refusé | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |
| `fanart.deleted` | `App\Domains\Fanart\Public\Notifications\FanartDeletedNotification` | Un de mes fanarts a été supprimé par l'auteurice | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |
| `fanart.deleted_by_moderation` | `App\Domains\Fanart\Public\Notifications\FanartDeletedByModerationNotification` | Un fanart a été supprimé par la modération | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |
| `fanart.audio_replaced` | `App\Domains\Fanart\Public\Notifications\FanartAudioReplacedNotification` | Mon fanart audio a été remplacé par l'auteurice | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |
| `fanart.removed_with_content` | `App\Domains\Fanart\Public\Notifications\FanartRemovedWithContentNotification` | Mon fanart a disparu avec son chapitre ou son histoire | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |
| `fanart.role_requested` | `App\Domains\Fanart\Public\Notifications\FanartRoleRequestedNotification` | Quelqu'un demande à devenir fanartiste sur l'une de mes histoires | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |
| `fanart.role_given` | `App\Domains\Fanart\Public\Notifications\FanartRoleGivenNotification` | Le rôle de fanartiste m'a été accordé sur une histoire | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |
| `fanart.role_declined` | `App\Domains\Fanart\Public\Notifications\FanartRoleDeclinedNotification` | Ma demande pour devenir fanartiste a été refusée | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |
| `fanart.role_revoked` | `App\Domains\Fanart\Public\Notifications\FanartRoleRevokedNotification` | Mon rôle de fanartiste sur une histoire m'a été retiré | `actor_id`, `actor_name`, `actor_slug`, `story_id`, `story_title`, `story_slug`, `chapter_title`, `chapter_slug`, `fanart_title`, `kind`, `comment` | no | no | all authenticated users |

## Group: Calendrier (`calendar`)

| Type key | PHP class | User-facing label | Payload fields | Forced on website | Hidden in preferences UI | Visible to roles |
| --- | --- | --- | --- | --- | --- | --- |
| `calendar.quote_contest.entry_removed` | `App\Domains\Calendar\Private\Activities\QuoteContest\Notifications\EntryRemovedNotification` | Une de mes citations a été retirée d'un concours par la modération | `category_title`, `activity_slug`, `activity_name` | no | no | all authenticated users |
| `calendar.quote_contest.submissions_open` | `App\Domains\Calendar\Private\Activities\QuoteContest\Notifications\SubmissionsOpenNotification` | Les soumissions d'un concours de citations sont ouvertes | `activity_name`, `activity_slug` | no | no | all authenticated users |
| `calendar.quote_contest.submissions_closing` | `App\Domains\Calendar\Private\Activities\QuoteContest\Notifications\SubmissionsClosingNotification` | Les soumissions d'un concours de citations ferment bientôt | `activity_name`, `activity_slug` | no | no | all authenticated users |
| `calendar.quote_contest.votes_open` | `App\Domains\Calendar\Private\Activities\QuoteContest\Notifications\VotesOpenNotification` | Les votes d'un concours de citations sont ouverts | `activity_name`, `activity_slug` | no | no | all authenticated users |
| `calendar.quote_contest.votes_closing` | `App\Domains\Calendar\Private\Activities\QuoteContest\Notifications\VotesClosingNotification` | Les votes d'un concours de citations ferment bientôt | `activity_name`, `activity_slug` | no | no | all authenticated users |
| `calendar.collaborative_story.planning_changed` | `App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\PlanningChangedNotification` | Le planning d'une écriture collaborative dont je suis plume a changé | `activity_name`, `activity_slug`, `changes` | no | no | all authenticated users |
| `calendar.collaborative_story.text_saved` | `App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\TextSavedNotification` | Un autre plume d'un chapitre d'une écriture collaborative a enregistré le texte | `activity_name`, `activity_slug`, `number`, `writer_name` | no | no | all authenticated users |
| `calendar.collaborative_story.chapter_published` | `App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\PlannedChapterPublishedNotification` | Un chapitre d'une écriture collaborative dont je suis plume est publié | `activity_name`, `activity_slug`, `number`, `chapter_title`, `story_slug`, `chapter_slug` | no | no | all authenticated users |
| `calendar.collaborative_story.writing_open` | `App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\WritingOpenNotification` | Je peux écrire un chapitre d'une écriture collaborative dont je suis plume | `activity_name`, `activity_slug`, `number` | no | no | all authenticated users |
| `calendar.collaborative_story.chapter_held` | `App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\ChapterHeldNotification` | Un chapitre d'une écriture collaborative que j'ai créée n'a pas été publié à sa date | `activity_name`, `activity_id`, `number`, `reason` | no | no | moderator, admin, tech-admin |
| `calendar.collaborative_story.without_writer` | `App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\WithoutWriterNotification` | Un chapitre d'une écriture collaborative que j'ai créée n'a plus de plume | `activity_name`, `activity_id`, `numbers` | no | no | moderator, admin, tech-admin |

## Delivery channels

The built-in `website` channel is always available and is not part of the channel registry.

| Channel id | User-facing label | Default for new users | Feature-gated |
| --- | --- | --- | --- |
| `discord` | Discord | off | no |

## Stored payload

Each notification row stores a `content_key` (the type key) and JSON from `NotificationContent::toData()`. The "Payload fields" column above lists the keys each type stores; see `toData()` and `fromData()` on the PHP class for value types.

External delivery channels receive this payload **verbatim**. In particular, the Discord bot API (`GET /api/discord/notifications/pending`) returns it unchanged as the `data` object, so the key names below are part of that endpoint's contract — renaming one is a breaking change for the bot.
