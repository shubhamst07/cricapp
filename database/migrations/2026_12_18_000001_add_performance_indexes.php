<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add missing lookup and composite indexes across hot tables to avoid
     * sequential scans and reduce compute usage on Neon PostgreSQL.
     */
    public function up(): void
    {
        $this->addIndexIfMissing('articles', ['status', 'author_name', 'published_at'], 'articles_status_author_pub_idx');
        $this->addIndexIfMissing('articles', ['status', 'category', 'published_at'], 'articles_status_cat_pub_idx');
        $this->addIndexIfMissing('articles', ['status', 'is_featured', 'published_at'], 'articles_status_feat_pub_idx');

        $this->addIndexIfMissing('match_posts', ['created_at'], 'match_posts_created_at_idx');
        $this->addIndexIfMissing('match_posts', ['match_id', 'created_at'], 'match_posts_match_created_idx');
        $this->addIndexIfMissing('match_posts', ['match_id', 'is_approved', 'created_at'], 'match_posts_match_app_created_idx');
        $this->addIndexIfMissing('match_posts', ['user_name', 'created_at'], 'match_posts_user_created_idx');

        $this->addIndexIfMissing('post_comments', ['match_post_id', 'created_at'], 'post_comments_post_created_idx');

        $this->addIndexIfMissing('matches', ['status', 'match_date'], 'matches_status_date_idx');
        $this->addIndexIfMissing('matches', ['created_at'], 'matches_created_at_idx');
        $this->addIndexIfMissing('matches', ['ground_id'], 'matches_ground_id_idx');
        $this->addIndexIfMissing('matches', ['umpire_id'], 'matches_umpire_id_idx');

        $this->addIndexIfMissing('scores', ['match_id'], 'scores_match_id_idx');

        $this->addIndexIfMissing('match_players', ['match_id', 'team_number'], 'match_players_match_team_idx');
        $this->addIndexIfMissing('match_players', ['user_id'], 'match_players_user_id_idx');
        $this->addIndexIfMissing('match_players', ['player_name'], 'match_players_name_idx');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->dropIndexIfPresent('articles', 'articles_status_author_pub_idx');
        $this->dropIndexIfPresent('articles', 'articles_status_cat_pub_idx');
        $this->dropIndexIfPresent('articles', 'articles_status_feat_pub_idx');

        $this->dropIndexIfPresent('match_posts', 'match_posts_created_at_idx');
        $this->dropIndexIfPresent('match_posts', 'match_posts_match_created_idx');
        $this->dropIndexIfPresent('match_posts', 'match_posts_match_app_created_idx');
        $this->dropIndexIfPresent('match_posts', 'match_posts_user_created_idx');

        $this->dropIndexIfPresent('post_comments', 'post_comments_post_created_idx');

        $this->dropIndexIfPresent('matches', 'matches_status_date_idx');
        $this->dropIndexIfPresent('matches', 'matches_created_at_idx');
        $this->dropIndexIfPresent('matches', 'matches_ground_id_idx');
        $this->dropIndexIfPresent('matches', 'matches_umpire_id_idx');

        $this->dropIndexIfPresent('scores', 'scores_match_id_idx');

        $this->dropIndexIfPresent('match_players', 'match_players_match_team_idx');
        $this->dropIndexIfPresent('match_players', 'match_players_user_id_idx');
        $this->dropIndexIfPresent('match_players', 'match_players_name_idx');
    }

    /**
     * Safely create an index only when the table, all columns exist, and the index does not yet exist.
     */
    protected function addIndexIfMissing(string $table, array $columns, string $indexName): void
    {
        if (!Schema::hasTable($table) || !Schema::hasColumns($table, $columns)) {
            return;
        }
        if (Schema::hasIndex($table, $indexName)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName) {
            $blueprint->index($columns, $indexName);
        });
    }

    /**
     * Safely drop an index when present.
     */
    protected function dropIndexIfPresent(string $table, string $indexName): void
    {
        if (!Schema::hasTable($table) || !Schema::hasIndex($table, $indexName)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
            $blueprint->dropIndex($indexName);
        });
    }
};
