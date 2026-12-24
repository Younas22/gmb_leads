<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-up campaigns reuse the folder-send tables: kind = follow_up, and every item
 * points to the reminder it answers.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('lead_folder_sends', 'kind')) {
            Schema::table('lead_folder_sends', function (Blueprint $table) {
                $table->string('kind', 20)->default('folder')->after('user_id'); // folder | follow_up
            });
        }
        if (!Schema::hasColumn('lead_folder_send_items', 'follow_up_id')) {
            Schema::table('lead_folder_send_items', function (Blueprint $table) {
                $table->unsignedBigInteger('follow_up_id')->nullable()->after('draft_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('lead_folder_send_items', 'follow_up_id')) {
            Schema::table('lead_folder_send_items', function (Blueprint $table) {
                $table->dropIndex(['follow_up_id']);
                $table->dropColumn('follow_up_id');
            });
        }
        if (Schema::hasColumn('lead_folder_sends', 'kind')) {
            Schema::table('lead_folder_sends', fn (Blueprint $table) => $table->dropColumn('kind'));
        }
    }
};
