<?php

declare(strict_types=1);

use Statamic\Facades\Site;
use UAMSWeb\Aether\Search\Tests\Support\SearchFixtures;

/**
 * The host's own view in the empty state, named by the `partials.empty_results` setting.
 *
 * @command  vendor/bin/pest tests/Integration/SearchPageEmptyResultsTest.php
 */
beforeEach(function (): void {
    // Name the fixture host's view
    config(['aether-search.partials.empty_results' => 'host.empty_results']);
});

it('shows the host view above the empty line, with the search it can repeat', function (): void {
    // Search the news type, at a page size that is not the default, for something no page holds
    config(['aether-search.tabs' => ['default' => 'All results', 'news' => 'News']]);
    SearchFixtures::indexOnePage(['news']);
    $html = $this->get('/search?q=tribbles&index=news&per_page=20')->assertOk()->getContent();

    // Expect the view given the index, every site, and this search with its query left off
    expect($html)->toContain('<p class="host-empty">news * <a href="/search?index=news&amp;per_page=20&amp;q=another">another search</a></p>')
        ->toMatch('/host-empty.*No results found\./s');
});

it('gives the host view the sites and the scope searched', function (string $query, string $expected): void {
    // Put the reader on a sub-site
    SearchFixtures::indexOnePage();
    config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);
    Site::setSites([
        'default' => ['name' => 'Main', 'url' => '/main/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/', 'locale' => 'en_US'],
    ]);

    $this->get('/search?q=tribbles'.$query)->assertOk()->assertSee($expected, false);
})->with([
    'this site' => ['', '<p class="host-empty">default health <a href="/search?index=default&amp;q=another">'],
    'every site' => ['&scope=all', '<p class="host-empty">default * <a href="/search?index=default&amp;scope=all&amp;q=another">'],
]);

it('does not show the host view beside results', function (): void {
    SearchFixtures::indexOnePage();

    $this->get('/search?q=hello')->assertOk()->assertSee('Hello world')->assertDontSee('host-empty');
});

it('does not show the host view in the scoped mode', function (): void {
    // Search one subtree for something it does not hold
    config(['aether-search.scoped' => ['index' => 'subtree', 'parameter' => 'root']]);
    SearchFixtures::indexOnePage(['subtree']);

    $this->get('/search?q=tribbles&index=subtree&root=abc')->assertOk()->assertSee('No results found.')->assertDontSee('host-empty');
});

it('shows the empty line alone when no view is named', function (): void {
    config(['aether-search.partials.empty_results' => null]);
    SearchFixtures::indexOnePage();

    $this->get('/search?q=tribbles')->assertOk()->assertSee('No results found.')->assertDontSee('host-empty');
});
