<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One paid add-on (AI Outreach, Email sending, Resend & campaigns) on one subscription.
        // pending = waiting for the admin to approve the payment; active = features on until
        // the subscription ends; cancelled = payment rejected or add-on removed.
        Schema::create('subscription_addons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('subscription_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('payment_id')->nullable()->index();
            $table->string('addon_key', 32);
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('status', 16)->default('pending');
            // true = bought together with the plan (turns on when the subscription is activated);
            // false = bought later for a running plan (turns on when its own payment is approved).
            $table->boolean('with_plan')->default(false);
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->foreign('subscription_id')->references('id')->on('subscriptions')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->index(['subscription_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_addons');
    }
};
