<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bulk "Write with AI" for follow-ups: which reminders are waiting for the AI, and what went wrong. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_follow_ups', function (Blueprint $table) {
            if (!Schema::hasColumn('email_follow_ups', 'ai_status')) {
                $table->string('ai_status', 20)->nullable(); // queued | failed (null = nothing to do)
            }
            if (!Schema::hasColumn('email_follow_ups', 'ai_error')) {
                $table->string('ai_error', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('email_follow_ups', function (Blueprint $table) {
            foreach (['ai_error', 'ai_status'] as $c) {
                if (Schema::hasColumn('email_follow_ups', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
