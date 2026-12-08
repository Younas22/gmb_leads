<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An add-on can be bought several times (and several units at once): limits are
        // multiplied by the total active quantity, e.g. AI Outreach x2 = 400 analyses/month.
        // granted_by: the admin who gave it by hand (null = bought by the user).
        Schema::table('subscription_addons', function (Blueprint $table) {
            if (!Schema::hasColumn('subscription_addons', 'quantity')) {
                $table->unsignedSmallInteger('quantity')->default(1)->after('addon_key');
            }
            if (!Schema::hasColumn('subscription_addons', 'granted_by')) {
                $table->unsignedBigInteger('granted_by')->nullable()->after('with_plan');
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscription_addons', function (Blueprint $table) {
            if (Schema::hasColumn('subscription_addons', 'granted_by')) {
                $table->dropColumn('granted_by');
            }
            if (Schema::hasColumn('subscription_addons', 'quantity')) {
                $table->dropColumn('quantity');
            }
        });
    }
};
