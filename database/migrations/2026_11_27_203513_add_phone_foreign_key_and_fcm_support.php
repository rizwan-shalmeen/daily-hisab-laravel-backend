<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Add unique constraint to users.phone_number (required for FK reference)
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_number')->unique()->change();
            $table->string('fcm_token')->nullable()->after('remember_token');
        });

        // 2. Ensure all mobile_number fields match standardized format in committee_members
        DB::table('committee_members')->where('mobile_number', '+923001234567')->update([
            'mobile_number' => '03001234567',
            'normalized_mobile_number' => '03001234567',
        ]);

        // 3. Add foreign key from committee_members.mobile_number to users.phone_number
        Schema::table('committee_members', function (Blueprint $table) {
            $table->foreign('mobile_number')
                ->references('phone_number')
                ->on('users')
                ->nullOnDelete()
                ->cascadeOnUpdate();
        });

        // 4. Also add fcm_token to devices table for multi-device push notification tracking
        Schema::table('devices', function (Blueprint $table) {
            $table->string('fcm_token')->nullable()->after('platform');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('committee_members', function (Blueprint $table) {
            $table->dropForeign(['mobile_number']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone_number']);
            $table->dropColumn('fcm_token');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('fcm_token');
        });
    }
};
