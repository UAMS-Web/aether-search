<?php

declare(strict_types=1);

use UAMSWeb\Aether\Search\Tests\Support\SearchFixtures;

/**
 * The search page's scoped mode, which settings alone switch on, and its fallback to the default index.
 *
 * @command  vendor/bin/pest tests/Integration/SearchPageScopedTest.php
 */
it('has no scoped mode and no scope name until one is configured', function (): void {
    // Create the default index, then request the page asking for a scoped index nobody configured
    SearchFixtures::indexOnePage();
    $response = $this->get('/search?q=x&index=knowledge_bases&kb_scope=abc');

    // Expect the ordinary page: tabs shown, no hidden scope field, no scope note
    $response->assertOk()
        ->assertSee('aria-label="Filter results by type"', false)
        ->assertDontSee('kb_scope')
        ->assertDontSee('Searches here are limited');
});

it('runs the scoped mode from settings alone', function (): void {
    // Configure the scoped mode over its own index
    SearchFixtures::indexOnePage(['subtree']);
    config(['aether-search.scoped' => [
        'index' => 'subtree',
        'parameter' => 'root',
        'query_scope' => 'subtree_articles',
        'form_label' => 'Search this guide',
        'note' => 'Searches here are limited to this guide.',
        'broaden_label' => 'Search everything',
        'broaden_url' => '/search',
    ], 'aether-search.tabs' => ['default' => 'All results', 'subtree' => 'Subtree']]);

    // Request the scoped index with a scope root
    $response = $this->get('/search?q=x&index=subtree&root=abc');

    // Expect the tabs replaced by hidden scope fields, the configured wording and the broaden link
    $response->assertOk()
        ->assertSee('Search this guide')
        ->assertSee('name="index" value="subtree"', false)
        ->assertSee('name="root" value="abc"', false)
        ->assertSee('Searches here are limited to this guide.')
        ->assertSee('<a href="/search?q=x">Search everything</a>', false)
        ->assertDontSee('aria-label="Filter results by type"', false);
});

it('falls back to the default index when the scoped index has no scope root', function (): void {
    // Configure the scoped mode over its own index
    SearchFixtures::indexOnePage(['subtree']);
    config(['aether-search.scoped' => ['index' => 'subtree', 'parameter' => 'root'], 'aether-search.tabs' => ['default' => 'All results', 'subtree' => 'Subtree']]);

    // Request the scoped index without a root
    $response = $this->get('/search?q=x&index=subtree');

    // Expect the ordinary page on the default index
    $response->assertOk()->assertSee('name="index" value="default"', false)->assertDontSee('name="root"', false);
});
