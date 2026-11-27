<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class DocumentationRetrievalService
{
    /**
     * Stop words ignored during keyword extraction.
     */
    protected array $stopWords = [
        'how', 'does', 'do', 'i', 'a', 'an', 'the', 'is', 'are', 'was', 'were',
        'to', 'in', 'on', 'at', 'for', 'of', 'and', 'or', 'with', 'what', 'can',
        'my', 'me', 'we', 'our', 'it', 'its', 'this', 'that', 'from', 'by', 'work',
        'help', 'please', 'tell', 'about', 'explain', 'could', 'would', 'should',
    ];

    public function search(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $keywords = $this->extractKeywords($query);
        if (empty($keywords)) {
            return [];
        }

        $scoredChunks = [];

        foreach ($this->iterateMarkdownFiles() as $path) {
            $content = File::get($path);
            $docTitle = $this->extractHeading($content)
                ?: Str::of(basename($path))->replace('.md', '')->headline()->toString();
            $relativePath = str_replace('\\', '/', Str::after($path, base_path().DIRECTORY_SEPARATOR));

            $chunks = $this->chunkContent($content, $docTitle);

            foreach ($chunks as $chunk) {
                $score = $this->scoreChunk($chunk, $keywords);
                if ($score > 0) {
                    $scoredChunks[] = [
                        'score' => $score,
                        'title' => $docTitle,
                        'path' => $relativePath,
                        'heading' => $chunk['heading'],
                        'content' => Str::limit($chunk['content'], 700),
                    ];
                }
            }
        }

        usort($scoredChunks, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scoredChunks, 0, 5);
    }

    protected function extractKeywords(string $query): array
    {
        $clean = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', strtolower($query));
        $words = array_filter(explode(' ', (string) $clean), fn ($w) => strlen(trim($w)) >= 2);
        $keywords = array_values(array_filter($words, fn ($w) => ! in_array($w, $this->stopWords)));

        return ! empty($keywords) ? $keywords : array_values($words);
    }

    protected function scoreChunk(array $chunk, array $keywords): int
    {
        $score = 0;
        $heading = strtolower($chunk['heading'] ?? '');
        $content = strtolower($chunk['content'] ?? '');

        foreach ($keywords as $keyword) {
            if (str_contains($heading, $keyword)) {
                $score += 5;
            }

            $countInContent = substr_count($content, $keyword);
            if ($countInContent > 0) {
                $score += min($countInContent, 4);
            }
        }

        return $score;
    }

    protected function chunkContent(string $content, string $defaultTitle): array
    {
        $lines = explode("\n", $content);
        $chunks = [];
        $currentHeading = $defaultTitle;
        $currentBuffer = [];

        foreach ($lines as $line) {
            if (preg_match('/^(#{1,3})\s+(.+)$/', trim($line), $match)) {
                if (! empty($currentBuffer)) {
                    $text = trim(implode("\n", $currentBuffer));
                    if (strlen($text) > 30) {
                        $chunks[] = [
                            'heading' => $currentHeading,
                            'content' => $text,
                        ];
                    }
                    $currentBuffer = [];
                }
                $currentHeading = trim($match[2]);
            } else {
                $currentBuffer[] = $line;
            }
        }

        if (! empty($currentBuffer)) {
            $text = trim(implode("\n", $currentBuffer));
            if (strlen($text) > 30) {
                $chunks[] = [
                    'heading' => $currentHeading,
                    'content' => $text,
                ];
            }
        }

        return $chunks;
    }

    protected function iterateMarkdownFiles(): array
    {
        $files = [];

        foreach (File::files(base_path()) as $file) {
            if ($file->getExtension() === 'md') {
                $files[] = $file->getPathname();
            }
        }

        foreach (['app', 'resources', 'routes', 'config', 'database', 'tests', 'scripts'] as $directory) {
            $root = base_path($directory);

            if (! is_dir($root)) {
                continue;
            }

            foreach (File::allFiles($root) as $file) {
                $path = $file->getPathname();

                if (str_ends_with($path, '.md') && ! $this->shouldSkipPath($path)) {
                    $files[] = $path;
                }
            }
        }

        foreach ([
            'docs/product',
            'docs/technical/01-overview',
            'docs/technical/02-architecture',
            'docs/technical/03-modules',
        ] as $directory) {
            $root = base_path($directory);

            if (! is_dir($root)) {
                continue;
            }

            foreach (File::allFiles($root) as $file) {
                if ($file->getExtension() === 'md' && ! $this->shouldSkipPath($file->getPathname())) {
                    $files[] = $file->getPathname();
                }
            }
        }

        return array_values(array_unique($files));
    }

    protected function shouldSkipPath(string $path): bool
    {
        return Str::contains($path, [
            'vendor/',
            'vendor\\',
            'node_modules/',
            'node_modules\\',
            'storage/',
            'storage\\',
            'bootstrap/cache',
            'public/build',
            'docs/.vitepress',
            'docs\\.vitepress',
            'docs/technical/08-decisions',
            'docs\\technical\\08-decisions',
            'docs/technical/09-working-notes',
            'docs\\technical\\09-working-notes',
            '.git/',
            '.git\\',
        ]);
    }

    protected function extractHeading(string $content): ?string
    {
        if (preg_match('/^#\s+(.+)$/m', $content, $match)) {
            return trim($match[1]);
        }

        return null;
    }
}
