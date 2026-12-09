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
        Schema::table('drivers', function (Blueprint $table) {
            $table->date('joined_at')->nullable()->after('email');
        });

        // Backfill existing drivers with the date they were added to the
        // system — the closest available stand-in for when they actually
        // joined, until an admin corrects it by hand.
        DB::table('drivers')->select(['id', 'created_at'])->get()->each(
            fn ($driver) => DB::table('drivers')->where('id', $driver->id)
                ->update(['joined_at' => Carbon::parse($driver->created_at)->toDateString()])
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->dropColumn('joined_at');
        });
    }
};
