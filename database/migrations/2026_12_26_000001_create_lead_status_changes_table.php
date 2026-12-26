<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When each lead status was set, and by whom (shown in the lead activity popup). */
return new class extends Migration
{
    public function up(): void
    {
        \App\Support\MigrationGuard::prepare('lead_status_changes', ['users', 'saved_leads']);

        Schema::create('lead_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('saved_lead_id')->constrained('saved_leads')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // null = automatic
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_status_changes');
    }
};
