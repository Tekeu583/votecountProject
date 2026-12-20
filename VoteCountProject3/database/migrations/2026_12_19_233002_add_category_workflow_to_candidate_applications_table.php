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
        Schema::table('candidate_applications', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->nullable()->after('election_id');
            $table->unsignedBigInteger('proposed_category_id')->nullable()->after('category_id');
            $table->string('category_confirmation_status', 24)->default('none')->after('proposed_category_id');
            $table->string('category_confirmation_token_hash')->nullable()->after('category_confirmation_status');
            $table->timestampTz('category_confirmation_expires_at')->nullable()->after('category_confirmation_token_hash');

            $table->foreign('category_id')->references('id')->on('categories')->nullOnDelete();
            $table->foreign('proposed_category_id')->references('id')->on('categories')->nullOnDelete();
            $table->index(['election_id', 'category_id']);
            $table->index(['election_id', 'category_confirmation_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('candidate_applications', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropForeign(['proposed_category_id']);
            $table->dropIndex(['election_id', 'category_id']);
            $table->dropIndex(['election_id', 'category_confirmation_status']);
            $table->dropColumn([
                'category_id',
                'proposed_category_id',
                'category_confirmation_status',
                'category_confirmation_token_hash',
                'category_confirmation_expires_at',
            ]);
        });
    }
};
