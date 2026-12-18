<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create tournaments and tournament_fixtures tables.
     */
    public function up(): void
    {
        if (!Schema::hasTable('tournaments')) {
            Schema::create('tournaments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('format', 40)->default('ipl_style'); // ipl_style, groups_knockout, round_robin, knockout
                $table->unsignedSmallInteger('overs')->default(10);
                $table->string('ball_type', 40)->default('Tennis Ball');
                $table->string('venue')->nullable();
                $table->date('start_date');
                $table->string('daily_start_time', 10)->default('09:00');
                $table->unsignedTinyInteger('matches_per_day')->default(4);
                $table->unsignedSmallInteger('match_duration_mins')->default(60);
                $table->unsignedSmallInteger('break_mins')->default(15);
                $table->json('teams')->nullable();
                $table->json('awards')->nullable();
                $table->string('status', 30)->default('upcoming'); // upcoming, live, completed
                $table->text('rules_notes')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'status']);
                $table->index('start_date');
            });
        }

        if (!Schema::hasTable('tournament_fixtures')) {
            Schema::create('tournament_fixtures', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tournament_id')->constrained('tournaments')->cascadeOnDelete();
                $table->foreignId('cricket_match_id')->nullable()->constrained('matches')->nullOnDelete();
                $table->unsignedSmallInteger('match_number');
                $table->string('round_name', 80)->default('League Match');
                $table->string('pool_name', 40)->nullable();
                $table->string('team1_name');
                $table->string('team2_name');
                $table->date('scheduled_date');
                $table->string('scheduled_time', 20);
                $table->string('venue')->nullable();
                $table->string('status', 30)->default('scheduled'); // scheduled, live, completed
                $table->string('winner_name')->nullable();
                $table->string('result_summary')->nullable();
                $table->string('man_of_the_match')->nullable();
                $table->unsignedSmallInteger('team1_runs')->nullable();
                $table->unsignedTinyInteger('team1_wickets')->nullable();
                $table->string('team1_overs', 20)->nullable();
                $table->unsignedSmallInteger('team2_runs')->nullable();
                $table->unsignedTinyInteger('team2_wickets')->nullable();
                $table->string('team2_overs', 20)->nullable();
                $table->timestamps();

                $table->index(['tournament_id', 'match_number'], 'tf_tournament_match_num_idx');
                $table->index(['tournament_id', 'pool_name'], 'tf_tournament_pool_idx');
                $table->index('cricket_match_id', 'tf_cricket_match_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tournament_fixtures');
        Schema::dropIfExists('tournaments');
    }
};
