<?php

namespace App\Modules\DocsScraper\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ScrapedDoc;
use App\Modules\DocsScraper\Services\DocScraperService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DocScraperController extends Controller
{
    public function index(Request $request, DocScraperService $scraperService): Response
    {
        // Auto-seed if database is empty
        if (ScrapedDoc::count() === 0) {
            $scraperService->scrapeAll();
        }

        $category = $request->query('category', 'All');
        $query = $request->query('q');

        $docs = $scraperService->searchDocs($query, $category);

        $categories = [
            'All',
            'Getting Started',
            'Subscribers',
            'Network & Access',
            'Billing & Finance',
            'Communications',
            'Analytics & Operations',
            'Customer Portal',
            'Reference & Glossary',
            'Legal',
        ];

        $lastScrapedDoc = ScrapedDoc::orderBy('scraped_at', 'desc')->first();

        return Inertia::render('Docs/DocsExplorer', [
            'docs' => $docs,
            'categories' => $categories,
            'selectedCategory' => $category,
            'searchQuery' => $query ?? '',
            'lastScrapedAt' => $lastScrapedDoc?->scraped_at?->diffForHumans() ?? 'Never',
            'totalDocs' => ScrapedDoc::count(),
        ]);
    }

    /**
     * Trigger live scrape/sync from https://docs.centipidbilling.com
     */
    public function sync(DocScraperService $scraperService): JsonResponse
    {
        $result = $scraperService->scrapeAll();

        return response()->json([
            'success' => true,
            'message' => "Successfully synced {$result['scraped_count']} Centipid Billing documentation pages!",
            'data' => $result,
        ]);
    }
}
