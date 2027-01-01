<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Search\Tags;

use Illuminate\Support\Facades\View;
use Statamic\Entries\Collection as EntriesCollection;
use Statamic\Facades\Site;
use Statamic\Facades\URL;
use Statamic\Sites\Site as SiteObject;
use Statamic\Support\Html;
use Statamic\Tags\Parameters;
use Statamic\Tags\Tags;
use UAMSWeb\Aether\Search\Contracts\ResponseAllowance;
use UAMSWeb\Aether\Search\External\ExternalResults;
use UAMSWeb\Aether\Search\Support\PageSizes;
use UAMSWeb\Aether\Search\Support\SearchScopes;

/**
 * `{{ aether_search:* }}`: the search page's logic, kept out of its Antlers.
 *
 * It answers how widely the page looks (this site, its tier or every site), which index and type tabs are
 * active, the settings the shell reads, and which card and label a result gets. Values it returns
 * are fixed strings, come from configuration or are configured site handles, and none echoes the
 * request unescaped, so they are safe in an href or an attribute.
 */
class AetherSearch extends Tags
{
    /**
     * The scope that searches only the current site.
     */
    public const string THIS_SITE = 'site';

    /**
     * The scope that searches the sites the current site's tier covers.
     */
    public const string TIER = 'tier';

    /**
     * The scope that searches every site.
     */
    public const string ALL_SITES = 'all';

    /**
     * Resolve the requested `?scope=`, falling back to the current site's default.
     *
     * A sub-site offers "This site" (the default), "All of <tier>" when the bound site tree gives it
     * a tier, and "All of <root site's name>"; the root site offers one scope, labelled "This site",
     * which searches every site. Anything other than a scope this site offers (an unknown string,
     * `tier` on a site with no tier, or an array from `?scope[]=x`) falls back, so a hand-edited URL
     * cannot fail.
     */
    public function active(): string
    {
        return self::resolve($this->currentSite(), request()->query('scope'));
    }

    /**
     * The scope a page on `$site` searches for a requested `?scope=` value.
     *
     * The suggestions controller calls this too, so the page and its type-ahead cannot disagree.
     * The external results scope wins when it is offered and requested; the root site's one scope
     * is every site; a sub-site is limited to the sites it covers unless it asks for its tier, when
     * it has one, or for every site.
     *
     * @param  SiteObject  $site  The site the page belongs to.
     * @param  mixed  $requested  The raw `scope` query value.
     * @return string One of {@see THIS_SITE}, {@see TIER}, {@see ALL_SITES} or the external scope's value.
     */
    public static function resolve(SiteObject $site, mixed $requested): string
    {
        $external = app(ExternalResults::class);

        if ($external->isActive() && $requested === $external->value()) {
            return $external->value();
        }

        // A site is keyed by its handle, so the handle is always a string
        /** @var string $handle */
        $handle = $site->handle();

        if ($handle === self::rootSite()->handle()) {
            return self::ALL_SITES;
        }

        if ($requested === self::TIER && app(SearchScopes::class)->tierOf($handle) !== null) {
            return self::TIER;
        }

        return $requested === self::ALL_SITES ? self::ALL_SITES : self::THIS_SITE;
    }

    /**
     * The sites the `active` scope searches, as the `site` parameter of `{{ search:results }}`
     * takes them: handles joined by `|`, or `*` for every site.
     */
    public function sites(): string
    {
        $active = $this->parameters()->get('active');
        $sites = \is_string($active) ? $this->scopes()->sites($this->siteHandle(), $active) : null;

        return $sites === null ? '*' : implode('|', $sites);
    }

    /**
     * Whether the page shows the external provider's results: the `scope` is the external scope and
     * the `index` is not the scoped-subtree index, which ignores it.
     */
    public function isExternal(): bool
    {
        $external = app(ExternalResults::class);
        $scopedIndex = $this->scoped('index');

        return $external->isActive()
            && $this->parameters()->get('scope') === $external->value()
            && ($scopedIndex === '' || $this->parameters()->get('index') !== $scopedIndex);
    }

    /**
     * The external provider's results view and settings, for a request that renders them.
     *
     * Calling it is what raises the response allowance, through the bound {@see ResponseAllowance},
     * so the hook runs only when the results are about to render: the scope is on, the provider is
     * configured, and the view calls this. It returns an empty array otherwise.
     *
     * @return array{view?: string, settings?: array<array-key, mixed>}
     */
    public function external(): array
    {
        $external = app(ExternalResults::class);
        $provider = $external->provider();

        if ($provider === null) {
            return [];
        }

        app(ResponseAllowance::class)->raise($external->providerName(), $provider->needs());

        return ['view' => $provider->view(), 'settings' => $external->providerSettings()];
    }

    /**
     * The handle of the site the page belongs to, for the type-ahead to send back.
     */
    public function site(): string
    {
        // A site is keyed by its handle, so the handle is always a string
        /** @var string $handle */
        $handle = $this->currentSite()->handle();

        return $handle;
    }

    /**
     * The search query, `?q=`, escaped as Statamic's `get` variable escapes it (so it is safe to
     * echo), or empty when it is absent or an array.
     *
     * An array (`?q[]=x`) is treated as absent: piping one through a modifier throws an uncaught
     * TypeError, a hard 500. Read from the live request, not the view cascade, which a long-lived
     * process (a queue worker, a test host) can hold stale.
     */
    public function query(): string
    {
        $value = request()->query('q');

        return is_string($value) ? Html::sanitize($value) : '';
    }

    /**
     * The `scope` query value for the `active` scope, empty when it is the default.
     */
    public function param(): string
    {
        return $this->paramFor($this->parameters()->get('active'));
    }

    /**
     * The current site's search page path, such as `/search` or `/health/search`, ending in a slash where the
     * host enforces trailing slashes.
     */
    public function path(): string
    {
        $url = $this->currentSite()->url();

        // Statamic's tidy collapses the doubled slash a site URL's own trailing slash leaves, and applies the host's
        // trailing-slash setting, which a hand-joined address would miss
        return URL::tidy(URL::makeRelative(is_string($url) ? $url : '/').'/search');
    }

    /**
     * The root site's name, as configured.
     */
    public function rootName(): string
    {
        $name = self::rootSite()->name();

        return is_string($name) ? $name : '';
    }

    /**
     * The scopes the current site offers, each marked against the `active` scope.
     *
     * Each option carries the `target_index` its link lands on: the page's current index when that scope
     * shows it, else `default`, so a link to "This site" never points at a tab it hides.
     *
     * @return list<array{value: string, label: string, param: string, target_index: string, is_active: bool}>
     */
    public function options(): array
    {
        $active = $this->parameters()->get('active');
        $index = $this->parameters()->get('index');

        // The root site has one scope, every site, and it reads "This site" as on a WordPress
        // network's root; a sub-site offers "This site", "All of <tier>" when it has a tier, and
        // "All of <root site's name>"
        $scopes = [self::ALL_SITES => 'This site'];

        if (! $this->onRootSite()) {
            $scopes = [self::THIS_SITE => 'This site'];
            $tier = $this->scopes()->tierSite($this->siteHandle());

            if ($tier instanceof SiteObject) {
                $name = $tier->name();
                // A site is keyed by its handle, so the handle is always a string
                /** @var string $handle */
                $handle = $tier->handle();
                $scopes[self::TIER] = 'All of '.(is_string($name) ? $name : $handle);
            }

            $scopes[self::ALL_SITES] = 'All of '.$this->rootName();
        }

        $external = app(ExternalResults::class);

        if ($external->isActive()) {
            $scopes[$external->value()] = $external->label();
        }

        $options = [];
        foreach ($scopes as $value => $label) {
            $options[] = [
                'value' => $value,
                'label' => $label,
                'param' => $this->paramFor($value),
                'target_index' => $this->scopes()->index($index, $this->siteHandle(), $value),
                'is_active' => $value === $active,
            ];
        }

        return $options;
    }

    /**
     * The index the page searches: the requested `?index=` when it is a configured tab, the scoped
     * index when it is requested with a scope root, otherwise `default`.
     *
     * A blank or hand-tampered value falls back to `default` rather than reaching `search:results`
     * with an index that is not configured, which throws.
     */
    public function activeIndex(): string
    {
        $requested = request()->query('index');

        $scopedIndex = $this->scoped('index');

        if ($scopedIndex !== '' && $requested === $scopedIndex) {
            return $this->scopeRoot() !== '' ? $scopedIndex : 'default';
        }

        return $this->scopes()->index($requested, $this->siteHandle(), $this->active());
    }

    /**
     * The scope root the scoped mode is rooted at, taken from its configured request parameter and
     * escaped for use in an attribute. Empty when the mode is off, the parameter is absent, or the
     * value is an array.
     */
    public function scopeRoot(): string
    {
        $parameter = $this->scoped('parameter');

        if ($parameter === '') {
            return '';
        }

        $value = request()->query($parameter);

        return is_string($value) ? e($value) : '';
    }

    /**
     * Whether the `index` is the scoped index.
     */
    public function isScoped(): bool
    {
        $scopedIndex = $this->scoped('index');

        return $scopedIndex !== '' && $this->parameters()->get('index') === $scopedIndex;
    }

    /**
     * The type tabs, each marked against the `active` index.
     *
     * @return list<array{handle: string, label: string, is_active: bool}>
     */
    public function tabs(): array
    {
        $active = $this->parameters()->get('active');

        $tabs = [];
        foreach ($this->scopes()->visibleTabs($this->siteHandle(), $this->active()) as $handle => $label) {
            $tabs[] = ['handle' => $handle, 'label' => $label, 'is_active' => $handle === $active];
        }

        return $tabs;
    }

    /**
     * How many results a page holds: the requested `?per_page=` when it is a size on offer,
     * otherwise the configured default.
     */
    public function perPage(): int
    {
        return $this->pageSizeChoices()->resolve(request()->query('per_page'));
    }

    /**
     * The `per_page` query value for the page's size, empty when it is the default.
     */
    public function perPageParam(): string
    {
        return $this->perPageParamFor($this->perPage());
    }

    /**
     * Whether to offer the reader a choice of page size for a listing of `total` results: there is
     * more than one size, and the smallest does not already hold every result.
     */
    public function offersPageSizes(): bool
    {
        $sizes = $this->pageSizeChoices()->all();

        return count($sizes) > 1 && $this->parameters()->int('total') > $sizes[0];
    }

    /**
     * The page sizes on offer, each marked against the page's own.
     *
     * @return list<array{size: int, param: string, is_active: bool}>
     */
    public function pageSizes(): array
    {
        $active = $this->perPage();

        return array_map(fn (int $size): array => [
            'size' => $size,
            'param' => $this->perPageParamFor($size),
            'is_active' => $size === $active,
        ], $this->pageSizeChoices()->all());
    }

    /**
     * The settings the shell reads, with every partial that wraps the page resolved to a view that exists.
     *
     * A hard `{config:...}` read does not work inside a view, so the shell reads its settings here.
     *
     * @return array<string, string>
     */
    public function settings(): array
    {
        $partials = config('aether-search.partials');
        $partials = is_array($partials) ? $partials : [];

        $resolved = [];
        foreach (['article', 'entry_content', 'results_block', 'results_row', 'results_header', 'pagination'] as $key) {
            $name = $partials[$key] ?? null;
            $resolved['partial_'.$key] = is_string($name) && $name !== '' ? $name : $this->defaultPartial($key);
        }

        $always = config('aether-search.always_scope');
        $text = config('aether-search.text');
        $text = is_array($text) ? $text : [];

        // The empty state shows the host's view only when one is named
        $emptyResults = $partials['empty_results'] ?? null;

        return $resolved + [
            'partial_empty_results' => is_string($emptyResults) ? $emptyResults : '',
            'always_scope' => is_string($always) ? $always : '',
            'form_label' => $this->text($text, 'form_label', 'Search'),
            'placeholder' => $this->text($text, 'placeholder', 'Type to search…'),
            'prompt_hint' => $this->text($text, 'prompt_hint', ''),
            'scoped_index' => $this->scoped('index'),
            'scoped_parameter' => $this->scoped('parameter'),
            'scoped_query_scope' => $this->scoped('query_scope'),
            'scoped_form_label' => $this->scoped('form_label'),
            'scoped_note' => $this->scoped('note'),
            'scoped_broaden_label' => $this->scoped('broaden_label'),
            'scoped_broaden_url' => $this->scoped('broaden_url'),
        ];
    }

    /**
     * The label for a result: the configured label for its `result_type`, else for its
     * `collection`, else empty.
     */
    public function label(): string
    {
        return $this->scopes()->resultLabel($this->types());
    }

    /**
     * The card partial for a result.
     *
     * A card named for the result's `result_type` wins, then one named for its `collection`, then
     * the generic card. Each is looked up through the view finder, so a card at
     * `resources/views/vendor/aether-search/cards/` in the host overrides the package's for that
     * type alone, and a type with no card falls to the generic one in the same render.
     */
    public function card(): string
    {
        foreach ($this->types() as $type) {
            if (preg_match('/^[a-z0-9_]+$/', $type) === 1 && View::exists('aether-search::cards._'.$type)) {
                return 'aether-search::cards/'.$type;
            }
        }

        return 'aether-search::cards/default';
    }

    /**
     * The names a hit is labelled and carded by, in order: its `result_type`, then its `collection`.
     *
     * A search hit hands over its collection as a Collection object, a synthetic result as a string;
     * both give the handle. Anything else is skipped.
     *
     * @return list<string>
     */
    private function types(): array
    {
        $types = [];

        foreach (['result_type', 'collection'] as $key) {
            $value = $this->parameters()->get($key);
            $name = $value instanceof EntriesCollection ? $value->handle() : $value;

            if (is_string($name)) {
                $types[] = $name;
            }
        }

        return $types;
    }

    /**
     * The package's own partial standing in for a setting left unset.
     */
    private function defaultPartial(string $key): string
    {
        return match ($key) {
            'results_header' => 'aether-search::frames/header',
            'pagination' => 'aether-search::frames/pagination',
            default => 'aether-search::frames/passthrough',
        };
    }

    /**
     * A string from the `text` setting, falling back to the default.
     *
     * @param  array<array-key, mixed>  $text  The `text` setting.
     */
    private function text(array $text, string $key, string $default): string
    {
        return is_string($text[$key] ?? null) ? $text[$key] : $default;
    }

    /**
     * A string from the `scoped` setting, empty when it is not set.
     */
    private function scoped(string $key): string
    {
        $scoped = config('aether-search.scoped');
        $value = is_array($scoped) ? ($scoped[$key] ?? null) : null;

        return is_string($value) ? $value : '';
    }

    /**
     * The `scope` query value that selects a scope on the current site.
     */
    private function paramFor(mixed $scope): string
    {
        $external = app(ExternalResults::class);

        if ($external->isActive() && $scope === $external->value()) {
            return $external->value();
        }

        if ($this->onRootSite()) {
            return '';
        }

        return $scope === self::ALL_SITES || $scope === self::TIER ? $scope : '';
    }

    /**
     * The `per_page` query value that selects a page size, empty for the default.
     */
    private function perPageParamFor(int $size): string
    {
        return $size === $this->pageSizeChoices()->default() ? '' : (string) $size;
    }

    /**
     * Whether the reader is on the root site.
     */
    private function onRootSite(): bool
    {
        return $this->currentSite()->handle() === self::rootSite()->handle();
    }

    /**
     * The handle of the site the reader is on.
     */
    private function siteHandle(): string
    {
        return $this->site();
    }

    /**
     * The page sizes registry.
     */
    private function pageSizeChoices(): PageSizes
    {
        return app(PageSizes::class);
    }

    /**
     * The search scopes registry.
     */
    private function scopes(): SearchScopes
    {
        return app(SearchScopes::class);
    }

    /**
     * The site the reader is on.
     */
    private function currentSite(): SiteObject
    {
        /** @var SiteObject $site */
        $site = Site::current();

        return $site;
    }

    /**
     * The root site.
     */
    private static function rootSite(): SiteObject
    {
        /** @var SiteObject $site */
        $site = Site::default();

        return $site;
    }

    /**
     * The tag's parameters.
     */
    private function parameters(): Parameters
    {
        /** @var Parameters $parameters */
        $parameters = $this->params;

        return $parameters;
    }
}
