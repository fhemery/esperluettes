<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory;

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

        Blade::componentNamespace('App\\Domains\\Calendar\\Private\\Activities\\CollaborativeStory\\View\\Components', 'collaborative-story');
        Blade::anonymousComponentPath($base . '/Resources/views/components', 'collaborative-story');
    }
}
