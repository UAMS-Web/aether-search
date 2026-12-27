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

it('keeps the chosen page size and the scope root in the scoped mode', function (): void {
    // Configure the scoped mode over an index with more matches than the smallest page holds
    config(['aether-search.scoped' => ['index' => 'subtree', 'parameter' => 'root', 'broaden_label' => 'Search everything', 'broaden_url' => '/search'], 'aether-search.per_page' => ['default' => 1, 'options' => [1, 2]]]);
    SearchFixtures::indexEntries([
        ['title' => 'Cardiology clinic', 'slug' => 'cardiology-clinic'],
        ['title' => 'Cardiology lab', 'slug' => 'cardiology-lab'],
        ['title' => 'Cardiology ward', 'slug' => 'cardiology-ward'],
    ], ['subtree']);

    // Request the scoped index at a size that is not the default, with a root that needs encoding
    $response = $this->get('/search?q=cardiology&index=subtree&root=a%26b&per_page=2');

    // Expect the size in the form and the broaden link, and the root in the page-size links
    $response->assertOk()
        ->assertSee('<input type="hidden" name="per_page" value="2">', false)
        ->assertSee('<a href="/search?q=cardiology&amp;per_page=2">Search everything</a>', false)
        ->assertSee('href="/search?q=cardiology&amp;index=subtree&amp;root=a%26b"', false)
        ->assertSee('href="/search?q=cardiology&amp;index=subtree&amp;root=a%26b&amp;per_page=2"', false);
});
