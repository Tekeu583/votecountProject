<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('election_round_candidates', function (Blueprint $table) {
            $table->foreignId('election_round_id')->constrained('election_rounds')->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('eligible');
            $table->unsignedSmallInteger('rank')->nullable();
            $table->string('selection_method', 24)->nullable();
            $table->timestampTz('selected_at')->nullable();
            $table->timestamps();

            $table->primary(['election_round_id', 'candidate_id']);
            $table->index(['election_round_id', 'status', 'rank']);
        });

        DB::table('election_rounds')->orderBy('id')->cursor()->each(function (object $round): void {
            DB::table('candidates')
                ->where('election_id', $round->election_id)
                ->where('status', 'approved')
                ->whereNull('deleted_at')
                ->orderBy('id')
                ->get(['id'])
                ->each(function (object $candidate) use ($round): void {
                    DB::table('election_round_candidates')->insert([
                        'election_round_id' => $round->id,
                        'candidate_id' => $candidate->id,
                        'status' => 'eligible',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('election_round_candidates');
    }
};
