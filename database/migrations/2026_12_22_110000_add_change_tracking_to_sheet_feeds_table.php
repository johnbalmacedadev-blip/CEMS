<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sheet_feeds', function (Blueprint $table) {
            // Last-edited time of each watched spreadsheet, so unchanged sheets are not downloaded.
            $table->json('source_versions')->nullable()->after('content_hash');
            // plate => hash of its sheet row at the last sync, so only changed rows are applied.
            $table->longText('row_hashes')->nullable()->after('source_versions');
            $table->timestamp('last_change_seen_at')->nullable()->after('last_checked_at');
            $table->timestamp('last_downloaded_at')->nullable()->after('last_change_seen_at');
        });
    }

    public function down(): void
    {
        Schema::table('sheet_feeds', function (Blueprint $table) {
            $table->dropColumn(['source_versions', 'row_hashes', 'last_change_seen_at', 'last_downloaded_at']);
        });
    }
};
