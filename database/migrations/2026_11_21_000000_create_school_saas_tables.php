<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('email');
            $table->string('phone');
            $table->string('address');
            $table->string('city');
            $table->string('province');
            $table->string('country')->default('Pakistan');
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price_pkr')->default(0);
            $table->unsignedSmallInteger('duration_months')->default(12);
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('school_applications', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->string('school_name');
            $table->string('school_email');
            $table->string('school_phone');
            $table->string('school_address');
            $table->string('city');
            $table->string('province');
            $table->string('country')->default('Pakistan');
            $table->string('administrator_name');
            $table->string('administrator_email');
            $table->string('administrator_phone');
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('payment_method');
            $table->string('status')->default('awaiting_payment');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('school_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_application_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_pkr');
            $table->string('transaction_reference')->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('status')->default('pending_review');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('school_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('price_pkr');
            $table->string('status')->default('pending');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('school_admin_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_application_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->string('name');
            $table->string('phone');
            $table->string('token_hash')->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('school_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('role')->default('student')->after('school_id')->index();
            $table->boolean('is_active')->default(true)->after('role');
        });

        Schema::table('school_applications', function (Blueprint $table) {
            $table->unique('administrator_email');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('school_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('school_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('school_id');
            $table->dropColumn(['role', 'is_active']);
        });

        Schema::table('school_applications', function (Blueprint $table) {
            $table->dropUnique(['administrator_email']);
        });

        Schema::dropIfExists('school_admin_invitations');
        Schema::dropIfExists('school_subscriptions');
        Schema::dropIfExists('school_payments');
        Schema::dropIfExists('school_applications');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('schools');
    }
};
