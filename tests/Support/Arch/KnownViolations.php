<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Search\Tests\Support\Arch;

use Illuminate\Support\Facades\Http;

/**
 * A class that does what the architecture rules forbid in `src/`.
 *
 * Nothing calls it. It exists so each rule's control can show that the matcher sees a
 * network or filesystem call and a debugging call where one is made; a rule whose matcher
 * sees nothing would otherwise pass and read as proof.
 */
final class KnownViolations
{
    /**
     * Read a file and reach the network.
     *
     * @return array<int, mixed>
     */
    public function io(): array
    {
        // Call a filesystem function and the HTTP facade
        return [file_get_contents(__FILE__), Http::get('https://example.com')];
    }

    /**
     * Call debugging and process functions.
     */
    public function debug(): void
    {
        // Dump the output of a command
        var_dump(exec('true'));
    }
}
