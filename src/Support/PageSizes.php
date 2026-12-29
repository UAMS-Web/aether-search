<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Search\Support;

/**
 * How many results a page of the listing holds: the configured default, and the sizes a reader may
 * choose with `?per_page=`.
 *
 * Only an offered size is ever used, so a hand-edited URL cannot ask for a page of thousands.
 */
final class PageSizes
{
    /**
     * The size used when the setting is absent or invalid.
     */
    private const int FALLBACK = 10;

    /**
     * The largest size a setting may name.
     */
    private const int MAXIMUM = 100;

    /**
     * The sizes offered when the setting names none.
     */
    private const array FALLBACK_OPTIONS = [10, 20, 50];

    /**
     * The default size: the configured one when it is a whole number from 1 to 100, else 10.
     */
    public function default(): int
    {
        $default = $this->setting('default');

        return $this->isValid($default) ? $default : self::FALLBACK;
    }

    /**
     * The sizes on offer, smallest first. The default is always one of them.
     *
     * @return list<int>
     */
    public function all(): array
    {
        $options = $this->setting('options');
        $sizes = [$this->default()];

        foreach (is_array($options) ? $options : self::FALLBACK_OPTIONS as $option) {
            if ($this->isValid($option) && ! in_array($option, $sizes, true)) {
                $sizes[] = $option;
            }
        }

        sort($sizes);

        return $sizes;
    }

    /**
     * The size for a requested `?per_page=` value: the value when it is on offer, else the default.
     *
     * @param  mixed  $requested  The raw query value, which may be absent or an array.
     */
    public function resolve(mixed $requested): int
    {
        foreach ($this->all() as $size) {
            if ((string) $size === $requested) {
                return $size;
            }
        }

        return $this->default();
    }

    /**
     * Whether a configured value is a usable size.
     *
     * @phpstan-assert-if-true int $size
     */
    private function isValid(mixed $size): bool
    {
        return is_int($size) && $size >= 1 && $size <= self::MAXIMUM;
    }

    /**
     * One value of the `per_page` setting, null when it is not set.
     */
    private function setting(string $key): mixed
    {
        $setting = config('aether-search.per_page');

        return is_array($setting) ? ($setting[$key] ?? null) : null;
    }
}
