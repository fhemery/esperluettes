<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory;

use App\Domains\Auth\Public\Events\UserDeactivated;
use App\Domains\Auth\Public\Events\UserDeleted;
use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\ChapterHeldNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\PlannedChapterPublishedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\PlanningChangedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\TextSavedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\WithoutWriterNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\WritingOpenNotification;
use App\Domains\Notification\Public\Services\NotificationFactory;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Console\PublishCollaborativeChaptersCommand;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Listeners\RecordPlannedChapterPublication;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Listeners\RemoveParticipantOnUserRemoved;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Observers\GuardCollaborativeActivityDates;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Config\Public\Api\ConfigPublicApi;
use App\Domains\Config\Public\Contracts\ConfigParameterDefinition;
use App\Domains\Config\Public\Contracts\ConfigParameterVisibility;
use App\Domains\Events\Public\Api\EventBus;
use App\Domains\Shared\Contracts\ParameterType;
use App\Domains\Story\Public\Events\ChapterPublished;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class CollaborativeStoryServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $base = app_path('Domains/Calendar/Private/Activities/CollaborativeStory');

        $this->loadViewsFrom($base . '/Resources/views', 'collaborative-story');
        $this->loadTranslationsFrom($base . '/Resources/lang', 'collaborative-story');
        $this->loadMigrationsFrom($base . '/Database/Migrations');
        $this->loadRoutesFrom($base . '/Http/routes.php');

        Blade::componentNamespace('App\\Domains\\Calendar\\Private\\Activities\\CollaborativeStory\\View\\Components', 'collaborative-story');
        Blade::anonymousComponentPath($base . '/Resources/views/components', 'collaborative-story');

        Activity::observe(GuardCollaborativeActivityDates::class);

        // Scheduled from `bootstrap/app.php`, every five minutes.
        $this->commands([
            PublishCollaborativeChaptersCommand::class,
        ]);

        $this->registerEventListeners();
        $this->registerConfigParameters();
        $this->registerNotifications();
    }

    /** The official « Le Jardin » account, set once for the site by an admin (0 = not defined). */
    private function registerConfigParameters(): void
    {
        app(ConfigPublicApi::class)->registerParameter(new ConfigParameterDefinition(
            domain: CollaborativeStoryConfigService::CONFIG_DOMAIN,
            key: CollaborativeStoryConfigService::GARDEN_PARAMETER,
            type: ParameterType::INT,
            default: 0,
            constraints: ['min' => 0],
            visibility: ConfigParameterVisibility::ALL_ADMINS,
        ));
    }

    /**
     * The group `calendar` is registered by `QuoteContestServiceProvider`, booted just
     * before this one. Every type is switchable; N5 and N6 are shown to staff only.
     */
    private function registerNotifications(): void
    {
        $factory = app(NotificationFactory::class);
        $lang = 'collaborative-story::collaborative-story.notification.';

        $factory->register(
            type: PlanningChangedNotification::type(),
            class: PlanningChangedNotification::class,
            groupId: 'calendar',
            nameKey: $lang . 'planning_changed.name',
        );

        $factory->register(
            type: TextSavedNotification::type(),
            class: TextSavedNotification::class,
            groupId: 'calendar',
            nameKey: $lang . 'text_saved.name',
        );

        $factory->register(
            type: PlannedChapterPublishedNotification::type(),
            class: PlannedChapterPublishedNotification::class,
            groupId: 'calendar',
            nameKey: $lang . 'chapter_published.name',
        );

        $factory->register(
            type: WritingOpenNotification::type(),
            class: WritingOpenNotification::class,
            groupId: 'calendar',
            nameKey: $lang . 'writing_open.name',
        );

        $factory->register(
            type: ChapterHeldNotification::type(),
            class: ChapterHeldNotification::class,
            groupId: 'calendar',
            nameKey: $lang . 'chapter_held.name',
            visibleToRoles: [Roles::MODERATOR, Roles::ADMIN, Roles::TECH_ADMIN],
        );

        $factory->register(
            type: WithoutWriterNotification::type(),
            class: WithoutWriterNotification::class,
            groupId: 'calendar',
            nameKey: $lang . 'without_writer.name',
            visibleToRoles: [Roles::MODERATOR, Roles::ADMIN, Roles::TECH_ADMIN],
        );
    }

    /** Resolved when an event fires, not at boot (as in SecretGiftServiceProvider). */
    private function registerEventListeners(): void
    {
        /** @var EventBus $eventBus */
        $eventBus = app(EventBus::class);

        $eventBus->subscribe(
            UserDeleted::class,
            static fn (UserDeleted $event) => app(RemoveParticipantOnUserRemoved::class)->handle($event),
        );

        $eventBus->subscribe(
            UserDeactivated::class,
            static fn (UserDeactivated $event) => app(RemoveParticipantOnUserRemoved::class)->handle($event),
        );

        $eventBus->subscribe(
            ChapterPublished::class,
            static fn (ChapterPublished $event) => app(RecordPlannedChapterPublication::class)->handle($event),
        );
    }
}
