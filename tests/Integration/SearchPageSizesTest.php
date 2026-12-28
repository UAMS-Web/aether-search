<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Search\Support\PageSizes;
use UAMSWeb\Aether\Search\Tags\AetherSearch;
use UAMSWeb\Aether\Search\Tests\Support\SearchFixtures;

/**
 * How many results a page holds: the setting, the reader's `?per_page=` choice, and the links that
 * carry it.
 *
 * @command  vendor/bin/pest tests/Integration/SearchPageSizesTest.php
 */

/**
 * The tag bound to a request, with the parameters a template passes.
 *
 * @param  string  $uri  The request URI, query string included.
 * @param  array<string, mixed>  $params  The tag's parameters.
 */
function pageSizeTag(string $uri, array $params = []): AetherSearch
{
    app()->instance('request', Request::create($uri));

    $tag = new AetherSearch;
    $tag->setProperties(['parser' => null, 'content' => '', 'context' => [], 'params' => $params, 'tag' => 'aether_search']);

    return $tag;
}

/**
 * Index a number of pages that all match `cardiology`.
 */
function indexCardiologyPages(int $count): void
{
    $entries = [];
    for ($number = 1; $number <= $count; $number++) {
        $entries[] = ['title' => sprintf('Cardiology clinic %02d', $number), 'slug' => sprintf('cardiology-%02d', $number)];
    }

    SearchFixtures::indexEntries($entries);
}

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

it('reads the default and the offered sizes from the setting', function (mixed $setting, int $default, array $all): void {
    // Apply the setting
    config(['aether-search.per_page' => $setting]);

    // Expect the default and the sorted sizes, the default among them
    $sizes = new PageSizes;
    expect($sizes->default())->toBe($default)->and($sizes->all())->toBe($all);
})->with([
    'no setting' => [null, 10, [10, 20, 50]],
    'a default alone' => [['default' => 20], 20, [10, 20, 50]],
    'a default that is not an option' => [['default' => 25, 'options' => [50, 10]], 25, [10, 25, 50]],
    'no options' => [['default' => 10, 'options' => []], 10, [10]],
    'the smallest and largest sizes' => [['default' => 1, 'options' => [100]], 1, [1, 100]],
    'the largest default' => [['default' => 100, 'options' => [1]], 100, [1, 100]],
    'a default of zero' => [['default' => 0, 'options' => [20]], 10, [10, 20]],
    'a default over the limit' => [['default' => 101, 'options' => [20]], 10, [10, 20]],
    'a default that is text' => [['default' => '20', 'options' => [50]], 10, [10, 50]],
    'invalid and repeated options' => [['default' => 10, 'options' => [0, 101, '20', null, 50, 50]], 10, [10, 50]],
    'options that are not a list' => [['default' => 10, 'options' => 'all'], 10, [10, 20, 50]],
]);

it('uses a requested size only when it is on offer', function (mixed $requested, int $expected): void {
    expect((new PageSizes)->resolve($requested))->toBe($expected);
})->with([
    'an offered size' => ['20', 20],
    'the default' => ['10', 10],
    'absent' => [null, 10],
    'a size not on offer' => ['30', 10],
    'over the limit' => ['5000', 10],
    'zero' => ['0', 10],
    'negative' => ['-20', 10],
    'text' => ['many', 10],
    'a number followed by text' => ['20abc', 10],
    'a decimal' => ['20.0', 10],
    'an array' => [['20'], 10],
]);

it('gives the template the size, its query value and the marked choices', function (): void {
    // Request a size other than the default
    $chosen = pageSizeTag('/search?per_page=20');

    // Expect it reported, marked, and the default choice to need no query value
    expect($chosen->perPage())->toBe(20)
        ->and($chosen->perPageParam())->toBe('20')
        ->and($chosen->pageSizes())->toBe([
            ['size' => 10, 'param' => '', 'is_active' => false],
            ['size' => 20, 'param' => '20', 'is_active' => true],
            ['size' => 50, 'param' => '50', 'is_active' => false],
        ]);

    // Expect no query value at the default size
    expect(pageSizeTag('/search?per_page=10')->perPageParam())->toBe('');
});

it('offers a choice only when the smallest page leaves results over', function (array $options, int $total, bool $expected): void {
    // Set the sizes and count the results
    config(['aether-search.per_page' => ['default' => 10, 'options' => $options]]);

    // Expect the choice only when it changes something
    expect(pageSizeTag('/search', ['total' => $total])->offersPageSizes())->toBe($expected);
})->with([
    'more results than the smallest page' => [[10, 20], 11, true],
    'exactly the smallest page' => [[10, 20], 10, false],
    'one size only' => [[], 11, false],
]);

it('holds the chosen number of results and follows it through the pagination', function (): void {
    // Index more pages than one page of twenty holds
    indexCardiologyPages(22);

    // Request the default size, then twenty to a page
    $this->get('/search?q=cardiology')->assertOk()->assertSee('Page 1 of 3');
    $first = $this->get('/search?q=cardiology&per_page=20')->assertOk()->assertSee('Page 1 of 2');
    $second = $this->get('/search?q=cardiology&per_page=20&page=2')->assertOk()->assertSee('Page 2 of 2');

    // Expect twenty rows, then two, and a next link that keeps the size
    expect(substr_count((string) $first->getContent(), 'class="stretched-link"'))->toBe(20)
        ->and(substr_count((string) $second->getContent(), 'class="stretched-link"'))->toBe(2);
    $first->assertSee('href="http://localhost/search?q=cardiology&per_page=20&page=2" rel="next"', false);
});

it('applies the configured default and falls back to it for a size not on offer', function (string $query): void {
    // Index twelve pages and hold five to a page
    indexCardiologyPages(12);
    config(['aether-search.per_page' => ['default' => 5, 'options' => [5, 10]]]);

    // Expect the configured size, with nothing about the size reflected into the page
    $this->get('/search?q=cardiology'.$query)->assertOk()
        ->assertSee('Page 1 of 3')
        ->assertDontSee('name="per_page"', false);
})->with([
    'no size' => [''],
    'over the limit' => ['&per_page=5000'],
    'text' => ['&per_page=many'],
    'an array' => ['&per_page[]=10'],
]);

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

it('offers no choice of size when the smallest page holds every result', function (): void {
    // Index exactly one page of results
    indexCardiologyPages(10);

    // Expect the results with no size links
    $this->get('/search?q=cardiology')->assertOk()
        ->assertSee('Cardiology clinic 01')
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
