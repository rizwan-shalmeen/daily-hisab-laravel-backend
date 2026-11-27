<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Committees Table
        Schema::create('committees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('frequency', ['daily', 'weekly', 'monthly'])->default('monthly');
            $table->decimal('contribution_amount', 15, 2);
            $table->string('currency', 10)->default('PKR');
            $table->date('start_date');
            $table->unsignedInteger('due_day_of_period')->default(1); // e.g. 5th of month or 1st day of week
            $table->unsignedInteger('total_members');
            $table->unsignedInteger('total_periods');
            $table->enum('payout_method', ['fixed_order', 'random_draw'])->default('fixed_order');
            $table->enum('joining_method', ['open', 'invite_code', 'approval_required', 'manual_only'])->default('invite_code');
            $table->string('invite_code', 32)->nullable()->unique();
            $table->text('rules_and_notes')->nullable();
            $table->enum('status', ['draft', 'open_for_joining', 'active', 'paused', 'completed', 'cancelled'])->default('open_for_joining');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['created_by', 'status']);
            $table->index(['status', 'start_date']);
        });

        // 2. Committee Members Table
        Schema::create('committee_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('committee_id');
            $table->foreign('committee_id')->references('id')->on('committees')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('member_name');
            $table->string('mobile_number')->nullable();
            $table->string('normalized_mobile_number')->nullable();
            $table->enum('membership_status', ['invited', 'pending_approval', 'active', 'rejected', 'left', 'removed'])->default('active');
            $table->boolean('is_creator_member')->default(false);
            $table->unsignedInteger('payout_position')->nullable(); // For fixed_order: 1, 2, 3...
            $table->timestamp('joined_at')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['committee_id', 'membership_status']);
            $table->index(['user_id', 'membership_status']);
            $table->index(['committee_id', 'normalized_mobile_number']);
        });

        // 3. Committee Periods Table (e.g. Month 1, Month 2...)
        Schema::create('committee_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('committee_id');
            $table->foreign('committee_id')->references('id')->on('committees')->cascadeOnDelete();
            $table->unsignedInteger('period_number'); // 1 to total_periods
            $table->date('start_date');
            $table->date('due_date');
            $table->decimal('target_amount', 15, 2); // total_members * contribution_amount
            $table->decimal('total_collected', 15, 2)->default(0.00);
            $table->enum('status', ['upcoming', 'in_progress', 'completed', 'overdue'])->default('upcoming');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['committee_id', 'period_number']);
            $table->index(['committee_id', 'due_date']);
        });

        // 4. Committee Contributions / Payments Table
        Schema::create('committee_contributions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('committee_id');
            $table->foreign('committee_id')->references('id')->on('committees')->cascadeOnDelete();
            $table->uuid('committee_member_id');
            $table->foreign('committee_member_id')->references('id')->on('committee_members')->cascadeOnDelete();
            $table->uuid('period_id');
            $table->foreign('period_id')->references('id')->on('committee_periods')->cascadeOnDelete();
            $table->unsignedInteger('period_number');
            $table->date('due_date');
            $table->decimal('amount_due', 15, 2);
            $table->decimal('amount_paid', 15, 2)->default(0.00);
            $table->date('payment_date')->nullable();
            $table->string('payment_method')->nullable(); // 'cash', 'bank_transfer', etc.
            $table->string('payment_reference')->nullable();
            $table->enum('status', ['pending', 'partially_paid', 'paid', 'overdue', 'waived'])->default('pending');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->string('idempotency_key')->nullable()->index();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['committee_member_id', 'period_id']);
            $table->index(['committee_id', 'period_number', 'status']);
        });

        // 5. Committee Draws Table (Random Draw Record Keeping)
        Schema::create('committee_draws', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('committee_id');
            $table->foreign('committee_id')->references('id')->on('committees')->cascadeOnDelete();
            $table->uuid('period_id');
            $table->foreign('period_id')->references('id')->on('committee_periods')->cascadeOnDelete();
            $table->unsignedInteger('period_number');
            $table->uuid('selected_member_id');
            $table->foreign('selected_member_id')->references('id')->on('committee_members')->cascadeOnDelete();
            $table->json('eligible_member_ids');
            $table->timestamp('draw_date');
            $table->foreignId('conducted_by')->constrained('users')->cascadeOnDelete();
            $table->string('draw_method')->default('random_server');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['committee_id', 'period_number']);
        });

        // 6. Committee Payouts Table
        Schema::create('committee_payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('committee_id');
            $table->foreign('committee_id')->references('id')->on('committees')->cascadeOnDelete();
            $table->uuid('period_id');
            $table->foreign('period_id')->references('id')->on('committee_periods')->cascadeOnDelete();
            $table->unsignedInteger('period_number');
            $table->uuid('recipient_member_id')->nullable();
            $table->foreign('recipient_member_id')->references('id')->on('committee_members')->nullOnDelete();
            $table->decimal('total_collected', 15, 2)->default(0.00);
            $table->decimal('deductions', 15, 2)->default(0.00);
            $table->decimal('net_payout_amount', 15, 2);
            $table->enum('status', ['scheduled', 'pending', 'paid', 'failed', 'disputed'])->default('scheduled');
            $table->date('payout_date')->nullable();
            $table->string('payment_reference')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['committee_id', 'period_number']);
            $table->index(['committee_id', 'status']);
        });

        // 7. Committee Activity / Audit Logs Table
        Schema::create('committee_activity_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('committee_id');
            $table->foreign('committee_id')->references('id')->on('committees')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action'); // 'created', 'member_added', 'payment_recorded', 'draw_conducted', etc.
            $table->text('description');
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['committee_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('committee_activity_logs');
        Schema::dropIfExists('committee_payouts');
        Schema::dropIfExists('committee_draws');
        Schema::dropIfExists('committee_contributions');
        Schema::dropIfExists('committee_periods');
        Schema::dropIfExists('committee_members');
        Schema::dropIfExists('committees');
    }
};
