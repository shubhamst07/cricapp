<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutoReelJob extends Model
{
    use HasFactory;

    protected $table = 'auto_reel_jobs';

    protected $fillable = [
        'job_id',
        'user_id',
        'input',
        'status',
        'script',
        'scenes',
        'voiceover',
        'social_meta',
        'render_job_id',
        'video_url',
        'progress',
        'error_message',
        'publish_results',
        'publish_status',
        'completed_at',
        'published_at',
    ];

    protected $casts = [
        'input' => 'array',
        'script' => 'array',
        'scenes' => 'array',
        'voiceover' => 'array',
        'social_meta' => 'array',
        'publish_results' => 'array',
        'progress' => 'integer',
        'completed_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', ['queued', 'processing']);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    public function markProcessing(): void
    {
        $this->update(['status' => 'processing', 'progress' => 10]);
    }

    public function markRendering(int $progress = 30): void
    {
        $this->update(['status' => 'rendering', 'progress' => $progress]);
    }

    public function markCompleted(string $videoUrl): void
    {
        $this->update([
            'status' => 'completed',
            'progress' => 100,
            'video_url' => $videoUrl,
            'completed_at' => now(),
        ]);
    }

    public function markFailed(string $error): void
    {
        $this->update([
            'status' => 'failed',
            'error_message' => $error,
        ]);
    }

    public function isPending(): bool
    {
        return in_array($this->status, ['queued', 'processing', 'rendering']);
    }

    public function getStatusLabel(): string
    {
        return match ($this->status) {
            'queued' => '⏳ Queued',
            'processing' => '⚙️ Generating Script',
            'rendering' => '🎬 Rendering Video',
            'completed' => '✅ Ready',
            'failed' => '❌ Failed',
            default => ucfirst($this->status),
        };
    }

    public function getProgressBarColor(): string
    {
        return match ($this->status) {
            'completed' => 'emerald',
            'failed' => 'rose',
            'rendering' => 'amber',
            default => 'indigo',
        };
    }
}
