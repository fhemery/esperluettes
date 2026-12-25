<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('deletes user-scoped rows and leaves global ones untouched', function () {
    $now = now();

    DB::table('statistic_snapshots')->insert([
        ['statistic_key' => 'global.total_words', 'scope_type' => 'global', 'scope_id' => null, 'value' => 1234, 'computed_at' => $now, 'created_at' => $now, 'updated_at' => $now],
        ['statistic_key' => 'global.total_stories', 'scope_type' => 'global', 'scope_id' => null, 'value' => 7, 'computed_at' => $now, 'created_at' => $now, 'updated_at' => $now],
        ['statistic_key' => 'user.total_words', 'scope_type' => 'user', 'scope_id' => 42, 'value' => 500, 'computed_at' => $now, 'created_at' => $now, 'updated_at' => $now],
        ['statistic_key' => 'user.total_stories', 'scope_type' => 'user', 'scope_id' => 43, 'value' => 2, 'computed_at' => $now, 'created_at' => $now, 'updated_at' => $now],
    ]);
    DB::table('statistic_time_series')->insert([
        ['statistic_key' => 'global.total_words', 'scope_type' => 'global', 'scope_id' => null, 'granularity' => 'daily', 'period_start' => '2026-12-01', 'value' => 34, 'cumulative_value' => 1234, 'created_at' => $now, 'updated_at' => $now],
        ['statistic_key' => 'global.total_stories', 'scope_type' => 'global', 'scope_id' => null, 'granularity' => 'daily', 'period_start' => '2026-12-02', 'value' => 1, 'cumulative_value' => 7, 'created_at' => $now, 'updated_at' => $now],
        ['statistic_key' => 'user.total_words', 'scope_type' => 'user', 'scope_id' => 42, 'granularity' => 'daily', 'period_start' => '2026-12-01', 'value' => 500, 'cumulative_value' => 500, 'created_at' => $now, 'updated_at' => $now],
    ]);

    $globalSnapshotsBefore = DB::table('statistic_snapshots')->where('scope_type', 'global')->orderBy('id')->get()->toArray();
    $globalSeriesBefore = DB::table('statistic_time_series')->where('scope_type', 'global')->orderBy('id')->get()->toArray();

    (require base_path('app/Domains/Statistics/Database/Migrations/2026_12_26_100000_delete_user_scoped_statistics.php'))->up();

    expect(DB::table('statistic_snapshots')->where('scope_type', 'user')->count())->toBe(0)
        ->and(DB::table('statistic_time_series')->where('scope_type', 'user')->count())->toBe(0)
        ->and(DB::table('statistic_snapshots')->orderBy('id')->get()->toArray())->toEqual($globalSnapshotsBefore)
        ->and(DB::table('statistic_time_series')->orderBy('id')->get()->toArray())->toEqual($globalSeriesBefore);
});
