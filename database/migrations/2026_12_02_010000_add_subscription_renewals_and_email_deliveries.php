<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_subscriptions', fn (Blueprint $table) => $table->unique(['school_id', 'id'], 'subscriptions_tenant_record_unique'));
        Schema::create('school_renewal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            // Preserve the agreed price and duration when plans change later.
            $table->unsignedBigInteger('amount_pkr');
            $table->unsignedSmallInteger('duration_months');
            $table->string('payment_method');
            $table->string('transaction_reference', 120);
            $table->string('receipt_path');
            $table->string('status')->default('pending_review');
            $table->unsignedBigInteger('school_subscription_id')->nullable()->unique();
            $table->foreign(['school_id', 'school_subscription_id'], 'renewal_subscription_tenant_fk')->references(['school_id', 'id'])->on('school_subscriptions')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });

        Schema::create('school_email_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('school_application_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('school_admin_invitation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('recipient');
            $table->string('subject');
            $table->text('payload');
            $table->string('status')->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error')->nullable();
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_email_deliveries');
        Schema::dropIfExists('school_renewal_requests');
        Schema::table('school_subscriptions', fn (Blueprint $table) => $table->dropUnique('subscriptions_tenant_record_unique'));
    }
};
