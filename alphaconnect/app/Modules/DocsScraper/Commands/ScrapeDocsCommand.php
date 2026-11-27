<?php

namespace App\Modules\DocsScraper\Commands;

use App\Modules\DocsScraper\Services\DocScraperService;
use Illuminate\Console\Command;

class ScrapeDocsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'docs:scrape';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Scrape and sync documentation and naming conventions from https://docs.centipidbilling.com';

    /**
     * Execute the console command.
     */
    public function handle(DocScraperService $scraperService): int
    {
        $this->info('Starting web scrape of Centipid Billing documentation...');

        $result = $scraperService->scrapeAll();

        if ($result['status'] === 'success') {
            $this->info("Successfully scraped {$result['scraped_count']} documentation pages!");
            return Command::SUCCESS;
        }

        $this->error('Scraping documentation failed.');
        return Command::FAILURE;
    }
}
