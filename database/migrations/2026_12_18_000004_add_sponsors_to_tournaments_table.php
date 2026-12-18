<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add sponsors JSON to tournaments and tournament_id FK to matches.
     */
    public function up(): void
    {
        if (Schema::hasTable('tournaments') && !Schema::hasColumn('tournaments', 'sponsors')) {
            Schema::table('tournaments', function (Blueprint $table) {
                $table->json('sponsors')->nullable()->after('awards');
            });
        }

        if (Schema::hasTable('matches') && !Schema::hasColumn('matches', 'tournament_id')) {
            Schema::table('matches', function (Blueprint $table) {
                $table->foreignId('tournament_id')->nullable()->after('user_id')->constrained('tournaments')->nullOnDelete();
                $table->index('tournament_id', 'matches_tournament_id_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('matches') && Schema::hasColumn('matches', 'tournament_id')) {
            Schema::table('matches', function (Blueprint $table) {
                if (Schema::hasIndex('matches', 'matches_tournament_id_idx')) {
                    $table->dropIndex('matches_tournament_id_idx');
                }
                $table->dropConstrainedForeignId('tournament_id');
            });
        }

        if (Schema::hasTable('tournaments') && Schema::hasColumn('tournaments', 'sponsors')) {
            Schema::table('tournaments', function (Blueprint $table) {
                $table->dropColumn('sponsors');
            });
        }
    }
};
