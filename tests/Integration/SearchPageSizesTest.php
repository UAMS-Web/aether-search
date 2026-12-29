<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use UAMSWeb\Aether\Search\Support\PageSizes;
use UAMSWeb\Aether\Search\Tags\AetherSearch;

/**
 * How many results a page holds: the setting, the reader's `?per_page=` choice, and what the tag
 * gives a template.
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
