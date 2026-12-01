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
        Schema::create('auto_reel_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_id', 64)->unique()->index();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('input')->nullable();
            $table->string('status', 32)->default('queued')->index();
            $table->json('script')->nullable();
            $table->json('scenes')->nullable();
            $table->json('voiceover')->nullable();
            $table->json('social_meta')->nullable();
            $table->string('render_job_id', 64)->nullable()->index();
            $table->string('video_url', 512)->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->text('error_message')->nullable();
            $table->json('publish_results')->nullable();
            $table->string('publish_status', 32)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('auto_reel_jobs');
    }
};
