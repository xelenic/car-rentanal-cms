<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('vehicle_maintenance_records', function (Blueprint $table) {
            $table->date('recorded_at')->nullable()->after('type')->index();
        });

        // Backfill existing records with the date they were logged — the
        // closest available stand-in until an admin corrects it by hand.
        DB::table('vehicle_maintenance_records')->select(['id', 'created_at'])->get()->each(
            fn ($record) => DB::table('vehicle_maintenance_records')->where('id', $record->id)
                ->update(['recorded_at' => Carbon::parse($record->created_at)->toDateString()])
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vehicle_maintenance_records', function (Blueprint $table) {
            $table->dropColumn('recorded_at');
        });
    }
};
