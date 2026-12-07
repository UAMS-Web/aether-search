<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use UAMSWeb\Aether\Search\External\ExternalResults;
use UAMSWeb\Aether\Search\External\ExternalResultsProviders;
use UAMSWeb\Aether\Search\Tests\Support\Arch\KnownViolations;

/**
 * Structural rules the add-on's code keeps, each paired with a control.
 *
 * A rule whose matcher sees nothing (a namespace misspelled, a class moved) passes, so each
 * rule has a control that points the same matcher at a known use and expects to see it.
 *
 * The rules are static: a class named in a string or reached by dynamic dispatch is not seen,
 * and a name is seen only when it resolves to a class or function that exists here. So a rule
 * against the host's `App\` namespace cannot fire in this repository, where no host class
 * exists; `IndependenceTest` guards that by reading the source text instead. Rules naming a
 * whole framework namespace (`Illuminate`, `Statamic`) are left out: each took 23 to 280 s to
 * run, and `External`, the one namespace that passes them, still reaches the framework through
 * `app()` and `config()`, which the allow-list below names instead.
 *
 * @command  vendor/bin/pest tests/Unit/ArchitectureTest.php
 */
arch('the add-on makes no network or filesystem call')
    ->expect('UAMSWeb\Aether\Search')
    ->not->toUse([
        'curl_init',
        'curl_exec',
        'file_get_contents',
        'file_put_contents',
        'fopen',
        'fsockopen',
        'stream_socket_client',
        'unlink',
        'mkdir',
        Http::class,
        Storage::class,
        File::class,
    ]);

arch('the external results classes use only the add-on, the container and configuration')
    ->expect('UAMSWeb\Aether\Search\External')
    ->toOnlyUse(['UAMSWeb\Aether\Search', 'app', 'config']);

arch('the add-on calls no debugging function')->preset()->php();

arch('the add-on calls no insecure function')->preset()->security();

// Controls: the same matchers see each kind of name where one is used
arch('the network and filesystem check sees a function call and a facade where they are used')
    ->expect(KnownViolations::class)
    ->toUse(['file_get_contents', Http::class]);

arch('the allow-list sees a helper function where one is called')
    ->expect(ExternalResults::class)
    ->toUse('config');

arch('the allow-list sees the container helper where it is called')
    ->expect(ExternalResultsProviders::class)
    ->toUse('app');

arch('the presets see a debugging and a process call where they are made')
    ->expect(KnownViolations::class)
    ->toUse(['var_dump', 'exec']);
