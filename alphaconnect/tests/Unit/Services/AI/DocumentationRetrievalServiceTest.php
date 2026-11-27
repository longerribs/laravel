<?php

namespace Tests\Unit\Services\AI;

use App\Services\AI\DocumentationRetrievalService;
use Tests\TestCase;

class DocumentationRetrievalServiceTest extends TestCase
{
    public function test_it_retrieves_topics_from_the_vitepress_product_guides(): void
    {
        $documents = app(DocumentationRetrievalService::class)->search('permanently lost the moment an account expires');

        $this->assertNotEmpty($documents);
        $this->assertTrue(collect($documents)->contains(
            fn (array $document): bool => str_starts_with($document['path'], 'docs/product/')
        ));
    }
}