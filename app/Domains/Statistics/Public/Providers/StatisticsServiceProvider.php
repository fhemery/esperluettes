<?php

namespace App\Domains\Statistics\Public\Providers;

use App\Domains\Administration\Public\Contracts\AdminNavigationRegistry;
use App\Domains\Administration\Public\Contracts\AdminRegistryTarget;
use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Auth\Public\Events\UserDeleted;
use App\Domains\Auth\Public\Events\UserRegistered;
use App\Domains\Events\Public\Api\EventBus;
use App\Domains\Statistics\Private\Console\ComputeStatisticCommand;
use App\Domains\Comment\Public\Events\CommentPosted;
use App\Domains\Statistics\Private\Definitions\Global\TotalChaptersStatistic;
use App\Domains\Statistics\Private\Definitions\Global\TotalCommentsStatistic;
use App\Domains\Quote\Public\Events\ChapterPassageQuoted;
use App\Domains\Quote\Public\Events\ChapterPassageQuoteDeleted;
use App\Domains\Quote\Public\Events\UserQuotesRemoved;
use App\Domains\Quote\Public\Events\UserQuotesRestored;
use App\Domains\Statistics\Private\Definitions\Global\TotalQuotesStatistic;
use App\Domains\Statistics\Private\Definitions\Global\TotalRootCommentsStatistic;
use App\Domains\Statistics\Private\Definitions\Global\TotalStoriesStatistic;
use App\Domains\Statistics\Private\Definitions\Global\TotalUsersStatistic;
use App\Domains\Statistics\Private\Definitions\Global\TotalWordsStatistic;
use App\Domains\Statistics\Private\Definitions\User\UserTotalChaptersStatistic;
use App\Domains\Statistics\Private\Definitions\User\UserTotalStoriesStatistic;
use App\Domains\Statistics\Private\Definitions\User\UserTotalWordsStatistic;
use App\Domains\Statistics\Private\Listeners\UpdateStatisticsOnEvent;
use App\Domains\Statistics\Private\Services\StatisticComputeService;
use App\Domains\Statistics\Private\Services\StatisticQueryService;
use App\Domains\Statistics\Private\Services\StatisticRegistry;
use App\Domains\Statistics\Public\Visibility\StatisticsTabVisibility;
use App\Domains\Profile\Public\Api\ProfileTabRegistry;
use App\Domains\Profile\Public\Contracts\ProfileTabDefinition;
use App\Domains\Profile\Public\Contracts\ProfileTabPrivacy;
use App\Domains\Settings\Public\Api\SettingsPublicApi;
use App\Domains\Settings\Public\Contracts\SettingsParameterDefinition;
use App\Domains\Shared\Contracts\ParameterType;
use App\Domains\Story\Public\Events\ChapterCreated;
use App\Domains\Story\Public\Events\ChapterDeleted;
use App\Domains\Story\Public\Events\ChapterUpdated;
use App\Domains\Story\Public\Events\StoryCreated;
use App\Domains\Story\Public\Events\StoryDeleted;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class StatisticsServiceProvider extends ServiceProvider
{
    public const KEY_HIDE_STATISTICS_TAB = 'hide-statistics-tab';
    public const TAB_PROFILE = 'profile';
    public const SECTION_PRIVACY = 'privacy';

    public function register(): void
    {
        $this->app->singleton(StatisticRegistry::class);
        $this->app->singleton(StatisticComputeService::class);
        $this->app->singleton(StatisticQueryService::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(app_path('Domains/Statistics/Database/Migrations'));
        $this->loadTranslationsFrom(app_path('Domains/Statistics/Private/Resources/lang'), 'statistics');
        $this->loadRoutesFrom(app_path('Domains/Statistics/Private/routes.php'));
        $this->loadViewsFrom(app_path('Domains/Statistics/Private/Resources/views'), 'statistics');

        Blade::anonymousComponentPath(
            app_path('Domains/Statistics/Private/Resources/views/components'),
            'statistics'
        );
        Blade::componentNamespace('App\\Domains\\Statistics\\Private\\View\\Components', 'statistics');

        $this->registerStatistics();
        $this->registerEventListeners();
        $this->registerCommands();
        $this->registerAdminNavigation();
        $this->registerProfileTab();

        // After all providers boot so the Profile tab/section already exist
        $this->app->booted(function () {
            $this->registerSettings();
        });
    }

    private function registerProfileTab(): void
    {
        app(ProfileTabRegistry::class)->register(new ProfileTabDefinition(
            key: 'statistics',
            order: 60,
            component: 'statistics::profile-tab',
            labelKey: 'statistics::profile.tab',
            ownLabelKey: 'statistics::profile.my_tab',
            visibility: StatisticsTabVisibility::class,
            privacy: new ProfileTabPrivacy(
                settingsTabId: self::TAB_PROFILE,
                settingsKey: self::KEY_HIDE_STATISTICS_TAB,
            ),
        ));
    }

    private function registerSettings(): void
    {
        $settingsApi = app(SettingsPublicApi::class);

        if ($settingsApi->getParameter(self::TAB_PROFILE, self::KEY_HIDE_STATISTICS_TAB) !== null) {
            return;
        }

        $settingsApi->registerParameter(new SettingsParameterDefinition(
            tabId: self::TAB_PROFILE,
            sectionId: self::SECTION_PRIVACY,
            key: self::KEY_HIDE_STATISTICS_TAB,
            type: ParameterType::BOOL,
            default: false,
            order: 50,
            nameKey: 'statistics::settings.params.hide-statistics-tab.name',
            descriptionKey: 'statistics::settings.params.hide-statistics-tab.description',
        ));
    }

    protected function registerAdminNavigation(): void
    {
        $registry = app(AdminNavigationRegistry::class);

        $registry->registerGroup('statistics', 'statistics::admin.nav_group', 55);

        $registry->registerPage(
            'statistics.admin',
            'statistics',
            'statistics::admin.nav_label',
            AdminRegistryTarget::route('statistics.admin.index'),
            'bar_chart',
            [Roles::ADMIN, Roles::TECH_ADMIN],
            1,
        );
    }

    private function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                ComputeStatisticCommand::class,
            ]);
        }
    }

    private function registerStatistics(): void
    {
        $registry = app(StatisticRegistry::class);

        $registry->register(TotalUsersStatistic::class);
        $registry->register(TotalStoriesStatistic::class);
        $registry->register(TotalChaptersStatistic::class);
        $registry->register(TotalWordsStatistic::class);
        $registry->register(TotalCommentsStatistic::class);
        $registry->register(TotalRootCommentsStatistic::class);
        $registry->register(TotalQuotesStatistic::class);
        $registry->register(UserTotalStoriesStatistic::class);
        $registry->register(UserTotalChaptersStatistic::class);
        $registry->register(UserTotalWordsStatistic::class);
    }

    private function registerEventListeners(): void
    {
        $eventBus = app(EventBus::class);

        foreach ([
            UserRegistered::class,
            UserDeleted::class,
            StoryCreated::class,
            StoryDeleted::class,
            ChapterCreated::class,
            ChapterDeleted::class,
            ChapterUpdated::class,
            CommentPosted::class,
            ChapterPassageQuoted::class,
            ChapterPassageQuoteDeleted::class,
            UserQuotesRemoved::class,
            UserQuotesRestored::class,
        ] as $eventClass) {
            $eventBus->subscribe($eventClass, [UpdateStatisticsOnEvent::class, 'handle']);
        }
    }
}
