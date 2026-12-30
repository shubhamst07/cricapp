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
        Schema::create('cricket_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('snapshot_key', 160)->unique();
            $table->string('kind', 32)->index();
            $table->string('match_id', 100)->nullable()->index();
            $table->string('provider', 32)->nullable();
            $table->longText('payload');
            $table->boolean('has_player_data')->default(false)->index();
            $table->string('source_signature', 64)->nullable();
            $table->timestamp('fetched_at')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cricket_snapshots');
    }
};
