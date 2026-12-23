<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sheet_feeds', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('spreadsheet_id', 150);
            $table->string('sheet_gid', 30)->default('0');
            // available = one branch's AVAILABLE tab; combined = ALL UNITS tab with branch and status per row.
            $table->string('kind', 20)->default('available');
            $table->unsignedBigInteger('branch_location_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->boolean('auto_sync')->default(false);
            $table->boolean('add_new_units')->default(true);
            $table->string('content_hash', 64)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->longText('last_report')->nullable();
            $table->timestamps();

            $table->unique(['spreadsheet_id', 'sheet_gid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sheet_feeds');
    }
};
