<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('statistic_snapshots')->where('scope_type', 'user')->delete();
        DB::table('statistic_time_series')->where('scope_type', 'user')->delete();
    }

    public function down(): void
    {
        // Nothing to restore: the per-member definitions that wrote these rows
        // are removed, and member figures are now counted on read.
    }
};
