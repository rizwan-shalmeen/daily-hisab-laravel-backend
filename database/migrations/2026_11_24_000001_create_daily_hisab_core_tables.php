<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_number')->nullable()->after('email');
            $table->string('role')->default('user')->after('password'); // 'user', 'admin'
            $table->boolean('is_active')->default(true)->after('role');
            $table->timestamp('deletion_requested_at')->nullable()->after('is_active');
            $table->softDeletes();
        });

        // 1. Devices table
        Schema::create('devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_id')->index(); // unique identifier reported by mobile device
            $table->string('device_name')->nullable();
            $table->string('platform')->default('android');
            $table->string('app_version')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'device_id']);
        });

        // 2. Customers table (Udhaar / Khata)
        Schema::create('customers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone_number')->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_archived')->default(false);
            $table->decimal('current_balance', 15, 2)->default(0.00); // Cached balance: credit - payment
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'is_archived']);
            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'updated_at']);
        });

        // 3. Customer Transactions table (Credit Given vs Payment Received)
        Schema::create('customer_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('customer_id');
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
            $table->enum('type', ['credit_given', 'payment_received']);
            $table->decimal('amount', 15, 2);
            $table->date('transaction_date');
            $table->text('description')->nullable();
            $table->string('idempotency_key')->nullable()->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'transaction_date']);
            $table->index(['customer_id', 'transaction_date']);
            $table->index(['customer_id', 'created_at']);
            $table->index(['user_id', 'updated_at']);
        });

        // 4. Income Categories
        Schema::create('income_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // null = system default
            $table->string('name');
            $table->string('name_ur')->nullable();
            $table->string('icon')->default('cash');
            $table->string('color')->default('#28a745');
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'is_default']);
        });

        // 5. Expense Categories
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // null = system default
            $table->string('name');
            $table->string('name_ur')->nullable();
            $table->string('icon')->default('receipt');
            $table->string('color')->default('#dc3545');
            $table->boolean('is_default')->default(false);
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'is_default']);
        });

        // 6. Incomes table
        Schema::create('incomes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('category_id')->nullable();
            $table->foreign('category_id')->references('id')->on('income_categories')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('transaction_date');
            $table->text('description')->nullable();
            $table->string('idempotency_key')->nullable()->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'transaction_date']);
            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'updated_at']);
        });

        // 7. Expenses table
        Schema::create('expenses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('category_id')->nullable();
            $table->foreign('category_id')->references('id')->on('expense_categories')->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('transaction_date');
            $table->text('description')->nullable();
            $table->string('idempotency_key')->nullable()->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'transaction_date']);
            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'updated_at']);
        });

        // 8. Sync Logs table
        Schema::create('sync_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('device_id')->nullable();
            $table->foreign('device_id')->references('id')->on('devices')->nullOnDelete();
            $table->enum('sync_type', ['push', 'pull', 'full']);
            $table->enum('status', ['success', 'partial', 'failed']);
            $table->integer('records_pushed')->default(0);
            $table->integer('records_pulled')->default(0);
            $table->integer('conflicts_resolved')->default(0);
            $table->json('details')->nullable();
            $table->string('client_ip')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['device_id', 'created_at']);
        });

        // 9. Admin Activity Logs
        Schema::create('admin_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('action');
            $table->string('target_entity')->nullable();
            $table->string('target_id')->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('sync_logs');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('incomes');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('income_categories');
        Schema::dropIfExists('customer_transactions');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('devices');

        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['phone_number', 'role', 'is_active', 'deletion_requested_at']);
        });
    }
};
