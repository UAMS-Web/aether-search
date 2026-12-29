<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Search\Tests\Support\SearchFixtures;

/**
 * The links and form fields of the rendered search page that carry a chosen page size.
 *
 * @command  vendor/bin/pest tests/Integration/SearchPageSizeLinksTest.php
 */

/**
 * Put the reader on a sub-site at `/search`, with the root site under a prefix of its own.
 *
 * The add-on registers a site's search route when it boots, before a test can define sites, so
 * only `/search` answers here. The root site is the first one defined, whatever its URL.
 */
function readSearchPageOnSubSite(): void
{
    config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);

    Site::setSites([
        'default' => ['name' => 'Main', 'url' => '/main/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => '/', 'locale' => 'en_US'],
    ]);
}

it('carries the chosen size through the form, the scope and type links, and offers the others', function (): void {
    // Two sites, a second type tab and more matches than the smallest page holds
    readSearchPageOnSubSite();
    config(['aether-search.tabs' => ['default' => 'All results', 'people' => 'People']]);
    $entries = [];
    for ($number = 1; $number <= 12; $number++) {
        $entries[] = ['title' => sprintf('Cardiology clinic %02d', $number), 'slug' => sprintf('cardiology-%02d', $number), 'site' => 'health'];
    }
    SearchFixtures::indexEntries($entries, ['people']);

    // Request twenty to a page on the sub-site, across every site
    $this->get('/search?q=cardiology&scope=all&per_page=20')->assertOk()
        // The form and the type-ahead
        ->assertSee('<input type="hidden" name="per_page" value="20">', false)
        ->assertSee('data-per-page="20"', false)
        // The other scope and the other type
        ->assertSee('href="/search?q=cardiology&amp;index=default&amp;per_page=20"', false)
        ->assertSee('href="/search?q=cardiology&amp;index=people&amp;scope=all&amp;per_page=20"', false)
        // The page-size links, which keep the scope and leave the default size out
        ->assertSee('aria-label="Results per page"', false)
        ->assertSee('href="/search?q=cardiology&amp;index=default&amp;scope=all">10</a>', false)
        ->assertSee('href="/search?q=cardiology&amp;index=default&amp;scope=all&amp;per_page=20" aria-current="true">20</a>', false)
        ->assertSee('href="/search?q=cardiology&amp;index=default&amp;scope=all&amp;per_page=50">50</a>', false);
});

it('carries the chosen size through the links of an empty result', function (): void {
    // Two sites and nothing that matches
    readSearchPageOnSubSite();
    config(['aether-search.tabs' => ['default' => 'All results', 'people' => 'People']]);
    SearchFixtures::indexOnePage(['people']);

    // Expect both ways to widen the search to keep the size, and no choice of size
    $this->get('/search?q=zzz&index=people&per_page=20')->assertOk()
        ->assertSee('<a href="/search?q=zzz&amp;index=default&amp;per_page=20">search all results</a>', false)
        ->assertSee('<a href="/search?q=zzz&amp;index=people&amp;scope=all&amp;per_page=20">', false)
        ->assertDontSee('aria-label="Results per page"', false);
});

it('keeps twenty to a page when the reader chooses it under the results and then switches type and scope', function (): void {
    // Two sites, a second type tab over the same entries and more matches than twenty
    readSearchPageOnSubSite();
    config(['aether-search.tabs' => ['default' => 'All results', 'people' => 'People']]);
    $entries = [];
    for ($number = 1; $number <= 22; $number++) {
        $entries[] = ['title' => sprintf('Cardiology clinic %02d', $number), 'slug' => sprintf('cardiology-%02d', $number), 'site' => 'health'];
    }
    SearchFixtures::indexEntries($entries, ['people']);

    // Follow only links the previous page rendered, by their text
    $follow = function (string $from, string $text): string {
        preg_match_all('~<a\b[^>]*\bhref="([^"]*)"[^>]*>(.*?)</a>~s', $from, $links, PREG_SET_ORDER);
        $hrefs = [];
        foreach ($links as [, $href, $label]) {
            if (trim(strip_tags($label)) === $text) {
                $hrefs[] = html_entity_decode($href);
            }
        }
        expect($hrefs)->toHaveCount(1);

        return (string) $this->get($hrefs[0])->assertOk()->getContent();
    };
    $rows = static fn (string $html): int => substr_count($html, 'class="stretched-link"');

    // Start at the default size
    $page = (string) $this->get('/search?q=cardiology')->assertOk()->getContent();
    expect($rows($page))->toBe(10);

    // Choose twenty, then switch the type, then the scope both ways
    foreach (['20', 'People', 'All of Main', 'All results', 'This site'] as $choice) {
        $page = $follow($page, $choice);
        expect($rows($page))->toBe(20, "after choosing {$choice}")
            ->and($page)->toContain('Page 1 of 2');
    }
});
