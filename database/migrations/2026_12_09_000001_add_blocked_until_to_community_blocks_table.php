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
        Schema::table('community_blocks', function (Blueprint $table) {
            $table->timestamp('blocked_until')->nullable()->after('reason');
            $table->index(['community_id', 'user_id', 'blocked_until'], 'community_blocks_comm_user_until_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('community_blocks', function (Blueprint $table) {
            $table->dropIndex('community_blocks_comm_user_until_idx');
            $table->dropColumn('blocked_until');
        });
    }
};
