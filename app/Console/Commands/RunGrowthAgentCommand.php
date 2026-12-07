<?php

namespace App\Console\Commands;

use App\Services\GrowthAgentService;
use Illuminate\Console\Command;

class RunGrowthAgentCommand extends Command
{
    protected $signature = 'growth:run {--publish : Broadcast generated articles to Telegram and Facebook Page} {--limit=2 : Max matches to process per run}';

    protected $description = 'Scan live/upcoming cricket matches, generate SEO articles, ping IndexNow, and optionally broadcast to official channels';

    public function handle(GrowthAgentService $agent): int
    {
        $broadcast = (bool) $this->option('publish');
        $limit = max(1, min(5, (int) $this->option('limit')));

        $this->info("Running CricApp Growth Agent (broadcast=" . ($broadcast ? 'yes' : 'no') . ", limit={$limit})...");

        $results = $agent->runMatchCycle($broadcast, $limit);
        if (empty($results)) {
            $this->line('No new matches needed articles right now.');
            return self::SUCCESS;
        }

        foreach ($results as $item) {
            $this->info("Generated [{$item['phase']}] {$item['match_name']} -> {$item['url']}");
        }

        return self::SUCCESS;
    }
}
