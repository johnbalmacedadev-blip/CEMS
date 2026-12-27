<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('vehicle_status_details', 'report_month')) {
            Schema::table('vehicle_status_details', function (Blueprint $table) {
                // First day of the month block the price sheet counts this sale in (its TOTALS GROUP).
                $table->date('report_month')->nullable()->after('release_date')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehicle_status_details', 'report_month')) {
            Schema::table('vehicle_status_details', function (Blueprint $table) {
                $table->dropIndex(['report_month']);
                $table->dropColumn('report_month');
            });
        }
    }
};
