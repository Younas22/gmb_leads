<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keep the message mode (and the user's own message, when "one message for everyone" was used)
 * on a folder send, so leads added or analysed later can be sent the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_folder_sends', function (Blueprint $table) {
            if (!Schema::hasColumn('lead_folder_sends', 'message')) {
                $table->string('message', 20)->nullable()->after('resend_sender_id'); // ai | custom (null = older runs)
            }
            if (!Schema::hasColumn('lead_folder_sends', 'custom_subject')) {
                $table->string('custom_subject', 200)->nullable()->after('message');
            }
            if (!Schema::hasColumn('lead_folder_sends', 'custom_body')) {
                $table->text('custom_body')->nullable()->after('custom_subject');
            }
        });
    }

    public function down(): void
    {
        Schema::table('lead_folder_sends', function (Blueprint $table) {
            foreach (['custom_body', 'custom_subject', 'message'] as $c) {
                if (Schema::hasColumn('lead_folder_sends', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
