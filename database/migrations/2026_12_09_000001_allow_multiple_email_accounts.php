<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Several Gmail accounts per user and several Resend accounts per business (up to 5,
     * set per package: gmail_accounts_limit / resend_accounts_limit). One of each is the default.
     * Existing connections become the default one.
     */
    public function up(): void
    {
        Schema::table('connected_email_accounts', function (Blueprint $table) {
            if (!Schema::hasColumn('connected_email_accounts', 'is_default')) {
                $table->boolean('is_default')->default(false)->after('status');
            }
        });
        if ($this->hasIndex('connected_email_accounts', 'connected_email_accounts_user_id_unique')) {
            Schema::table('connected_email_accounts', function (Blueprint $table) {
                // Plain index first: MySQL needs one for the user_id foreign key
                $table->index('user_id', 'connected_email_accounts_user_id_index');
                $table->dropUnique('connected_email_accounts_user_id_unique');
            });
        }
        DB::table('connected_email_accounts')->update(['is_default' => true]);

        Schema::table('resend_integrations', function (Blueprint $table) {
            if (!Schema::hasColumn('resend_integrations', 'is_default')) {
                $table->boolean('is_default')->default(false)->after('status');
            }
            if (!Schema::hasColumn('resend_integrations', 'label')) {
                $table->string('label', 60)->nullable()->after('owner_user_id');
            }
        });
        if ($this->hasIndex('resend_integrations', 'resend_integrations_owner_user_id_unique')) {
            Schema::table('resend_integrations', function (Blueprint $table) {
                $table->index('owner_user_id', 'resend_integrations_owner_user_id_index');
                $table->dropUnique('resend_integrations_owner_user_id_unique');
            });
        }
        DB::table('resend_integrations')->update(['is_default' => true]);
    }

    public function down(): void
    {
        // Not reversible without deleting extra accounts; only the new columns are removed.
        Schema::table('connected_email_accounts', function (Blueprint $table) {
            if (Schema::hasColumn('connected_email_accounts', 'is_default')) {
                $table->dropColumn('is_default');
            }
        });
        Schema::table('resend_integrations', function (Blueprint $table) {
            foreach (['is_default', 'label'] as $col) {
                if (Schema::hasColumn('resend_integrations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn ($i) => $i['name'] === $name);
    }
};
