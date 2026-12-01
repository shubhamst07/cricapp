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
        Schema::table('auto_reel_jobs', function (Blueprint $table) {
            $table->json('publish_results')->nullable()->after('video_url');
            $table->string('publish_status', 32)->nullable()->after('publish_results');
            $table->timestamp('published_at')->nullable()->after('publish_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('auto_reel_jobs', function (Blueprint $table) {
            $table->dropColumn(['publish_results', 'publish_status', 'published_at']);
        });
    }
};
