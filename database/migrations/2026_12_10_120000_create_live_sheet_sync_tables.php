<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_sheet_syncs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('spreadsheet_id', 128);
            $table->string('spreadsheet_name')->nullable();
            $table->string('spreadsheet_url', 500)->nullable();
            $table->unsignedInteger('added_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('removed_count')->default(0);
            $table->longText('changes');
            $table->timestamp('reverted_at')->nullable();
            $table->foreignId('reverted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('live_release_sources', function (Blueprint $table) {
            $table->id();
            $table->string('spreadsheet_id', 128);
            $table->string('plate_number', 32);
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->boolean('created_by_sync')->default(false);
            $table->string('status_before', 50)->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->unique(['spreadsheet_id', 'plate_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_release_sources');
        Schema::dropIfExists('live_sheet_syncs');
    }
};
