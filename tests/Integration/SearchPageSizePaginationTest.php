<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use UAMSWeb\Aether\Search\Tests\Support\SearchFixtures;

/**
 * The rendered search page holding the number of results a page size asks for.
 *
 * @command  vendor/bin/pest tests/Integration/SearchPageSizePaginationTest.php
 */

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

it('offers no choice of size when the smallest page holds every result', function (): void {
    // Index exactly one page of results
    indexCardiologyPages(10);

    // Expect the results with no size links
    $this->get('/search?q=cardiology')->assertOk()
        ->assertSee('Cardiology clinic 01')
        ->assertDontSee('aria-label="Results per page"', false);
});
