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
        Schema::table('elections', function (Blueprint $table) {
            $table->boolean('auto_advance_rounds')->default(false);
        });

        DB::table('elections')->orderBy('id')->cursor()->each(function (object $election): void {
            DB::table('election_rounds')->insert([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'election_id' => $election->id,
                'round_number' => 1,
                'candidates_to_advance' => null,
                'starts_at' => $election->start_at,
                'ends_at' => $election->end_at,
                'status' => in_array($election->status, ['ongoing', 'paused'], true) ? 'active' : (in_array($election->status, ['closed', 'completed'], true) ? 'completed' : 'scheduled'),
                'results_calculated_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Schema::table('votes', function (Blueprint $table) {
            $table->foreignId('election_round_id')->nullable()->after('election_id')->constrained('election_rounds')->nullOnDelete();
        });

        Schema::table('results', function (Blueprint $table) {
            $table->dropUnique('results_election_id_candidate_id_unique');
            $table->foreignId('election_round_id')->nullable()->after('election_id')->constrained('election_rounds')->nullOnDelete();
            $table->unique(['election_round_id', 'candidate_id']);
        });

        Schema::table('jury_scores', function (Blueprint $table) {
            $table->dropUnique('unique_jury_score');
            $table->foreignId('election_round_id')->nullable()->after('election_id')->constrained('election_rounds')->nullOnDelete();
            $table->unique(['election_round_id', 'candidate_id', 'jury_user_id', 'criteria_id'], 'unique_jury_score_per_round');
        });

        Schema::table('result_snapshots', function (Blueprint $table) {
            $table->foreignId('election_round_id')->nullable()->after('election_id')->constrained('election_rounds')->nullOnDelete();
        });

        DB::statement('UPDATE votes SET election_round_id = election_rounds.id FROM election_rounds WHERE votes.election_id = election_rounds.election_id AND election_rounds.round_number = 1');
        DB::statement('UPDATE results SET election_round_id = election_rounds.id FROM election_rounds WHERE results.election_id = election_rounds.election_id AND election_rounds.round_number = 1');
        DB::statement('UPDATE jury_scores SET election_round_id = election_rounds.id FROM election_rounds WHERE jury_scores.election_id = election_rounds.election_id AND election_rounds.round_number = 1');
        DB::statement('UPDATE result_snapshots SET election_round_id = election_rounds.id FROM election_rounds WHERE result_snapshots.election_id = election_rounds.election_id AND election_rounds.round_number = 1');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('jury_scores', function (Blueprint $table) {
            $table->dropUnique('unique_jury_score_per_round');
            $table->dropConstrainedForeignId('election_round_id');
            $table->unique(['candidate_id', 'jury_user_id', 'criteria_id'], 'unique_jury_score');
        });

        Schema::table('results', function (Blueprint $table) {
            $table->dropUnique(['election_round_id', 'candidate_id']);
            $table->dropConstrainedForeignId('election_round_id');
            $table->unique(['election_id', 'candidate_id']);
        });

        Schema::table('votes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('election_round_id');
        });

        Schema::table('result_snapshots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('election_round_id');
        });

        Schema::table('elections', function (Blueprint $table) {
            $table->dropColumn('auto_advance_rounds');
        });
    }
};
