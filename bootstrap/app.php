<?php

use App\Domains\Auth\Public\Middleware\CheckRole;
use App\Domains\Auth\Public\Middleware\EnsureUserCompliance;
use App\Domains\Shared\Http\Middleware\ResolveThemeMiddleware;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        \App\Console\Commands\ParallelTestCommand::class,
    ])
    ->withSchedule(function (Schedule $schedule): void {
        // Clean up old notifications daily at midnight
        $schedule->command('notifications:cleanup')->daily();
        // Publish chapters whose scheduled publication date has been reached (every 5 min at :00, :05, :10…)
        $schedule->command('story:publish-scheduled-chapters')->cron('*/5 * * * *');
        // Collaborative-story chapters whose planned date has been reached, after Story's own schedule
        $schedule->command('calendar:collaborative-story-publish')->cron('*/5 * * * *');
        // Quote contest lifecycle broadcasts, each fired once when its date is reached
        $schedule->command('calendar:quote-contest-notify')->cron('*/5 * * * *');
        $schedule->command('queue:work --stop-when-empty')->everyMinute()->withoutOverlapping();
        // Garbage-collect unused media, daily at 03:30 (off midnight to avoid the job pile-up)
        $schedule->command('media:gc')->dailyAt('03:30');
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            ResolveThemeMiddleware::class,
        ]);

        $middleware->alias([
            'role' => CheckRole::class,
            'compliant' => EnsureUserCompliance::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (NotFoundHttpException $e, $request) {
            return response()->view('shared::errors.404', [], 404);
        });

        $exceptions->render(function (HttpException $e, $request) {
            if ($e->getStatusCode() === 419) {
                return response()->view('shared::errors.419', [], 419);
            }
        });

        // We should not catch 500 here, the error page is configured in /resources/views/errors/500.blade.php
    })->create();
