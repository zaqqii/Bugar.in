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
        Schema::table('users', function (Blueprint $table) {
            $table->text('suspended_reason')->nullable()->after('is_active');
            $table->timestamp('suspended_at')->nullable()->after('suspended_reason');
        });

        Schema::table('communities', function (Blueprint $table) {
            $table->text('suspended_reason')->nullable()->after('is_active');
            $table->timestamp('suspended_at')->nullable()->after('suspended_reason');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['suspended_reason', 'suspended_at']);
        });

        Schema::table('communities', function (Blueprint $table) {
            $table->dropColumn(['suspended_reason', 'suspended_at']);
        });
    }
};
