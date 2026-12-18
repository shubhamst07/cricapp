<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add likes_count and is_pinned columns to post_comments.
     */
    public function up(): void
    {
        if (!Schema::hasTable('post_comments')) {
            return;
        }

        Schema::table('post_comments', function (Blueprint $table) {
            if (!Schema::hasColumn('post_comments', 'likes_count')) {
                $table->unsignedInteger('likes_count')->default(0)->after('comment');
            }
            if (!Schema::hasColumn('post_comments', 'is_pinned')) {
                $table->boolean('is_pinned')->default(false)->after('likes_count');
            }
        });

        if (!Schema::hasIndex('post_comments', 'post_comments_post_pin_created_idx')) {
            Schema::table('post_comments', function (Blueprint $table) {
                $table->index(['match_post_id', 'is_pinned', 'created_at'], 'post_comments_post_pin_created_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('post_comments')) {
            return;
        }

        if (Schema::hasIndex('post_comments', 'post_comments_post_pin_created_idx')) {
            Schema::table('post_comments', function (Blueprint $table) {
                $table->dropIndex('post_comments_post_pin_created_idx');
            });
        }

        Schema::table('post_comments', function (Blueprint $table) {
            if (Schema::hasColumn('post_comments', 'is_pinned')) {
                $table->dropColumn('is_pinned');
            }
            if (Schema::hasColumn('post_comments', 'likes_count')) {
                $table->dropColumn('likes_count');
            }
        });
    }
};
