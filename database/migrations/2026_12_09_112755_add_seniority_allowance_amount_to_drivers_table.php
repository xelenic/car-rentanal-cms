<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            // Defaults to the company-wide Rs. 5,000 figure, but an admin can
            // override it per driver — see DriverSalaryCalculator, which
            // reads this instead of a hardcoded amount once a driver has
            // completed 12 months of service.
            $table->decimal('seniority_allowance_amount', 10, 2)->default(5000)->after('joined_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->dropColumn('seniority_allowance_amount');
        });
    }
};
