<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. expense_groups
        Schema::create('expense_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('status', 30)->default('active'); // active, archived, closed
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['created_by', 'status']);
        });

        // 2. expense_group_members
        Schema::create('expense_group_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // linked if registered user
            $table->string('member_name');
            $table->string('phone', 50)->nullable();
            $table->string('status', 30)->default('active'); // active, removed
            $table->boolean('is_creator')->default(false);
            $table->timestamp('joined_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('group_id')->references('id')->on('expense_groups')->onDelete('cascade');
            $table->index(['group_id', 'status']);
            $table->unique(['group_id', 'phone']);
        });

        // 3. group_expenses
        Schema::create('group_expenses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('payer_member_id'); // member who paid
            $table->date('expense_date');
            $table->decimal('total_amount', 14, 2);
            $table->text('notes')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('group_id')->references('id')->on('expense_groups')->onDelete('cascade');
            $table->foreign('payer_member_id')->references('id')->on('expense_group_members')->onDelete('restrict');
            $table->index(['group_id', 'expense_date']);
            $table->index(['group_id', 'payer_member_id']);
        });

        // 4. group_expense_items (Multiple purpose/price items)
        Schema::create('group_expense_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('expense_id');
            $table->string('purpose');
            $table->decimal('price', 14, 2);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('expense_id')->references('id')->on('group_expenses')->onDelete('cascade');
            $table->index('expense_id');
        });

        // 5. group_expense_splits (Equal split recorded per active member at time of expense)
        Schema::create('group_expense_splits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('expense_id');
            $table->uuid('member_id');
            $table->decimal('share_amount', 14, 2);
            $table->timestamps();

            $table->foreign('expense_id')->references('id')->on('group_expenses')->onDelete('cascade');
            $table->foreign('member_id')->references('id')->on('expense_group_members')->onDelete('cascade');
            $table->unique(['expense_id', 'member_id']);
            $table->index('member_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('group_expense_splits');
        Schema::dropIfExists('group_expense_items');
        Schema::dropIfExists('group_expenses');
        Schema::dropIfExists('expense_group_members');
        Schema::dropIfExists('expense_groups');
    }
};
