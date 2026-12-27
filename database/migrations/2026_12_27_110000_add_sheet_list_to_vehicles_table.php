<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('vehicles', 'sheet_list')) {
            Schema::table('vehicles', function (Blueprint $table) {
                // Where the combined sheet lists the unit: main, fastbreak, old_file or not_in_sheet.
                $table->string('sheet_list', 20)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehicles', 'sheet_list')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->dropIndex(['sheet_list']);
                $table->dropColumn('sheet_list');
            });
        }
    }
};
