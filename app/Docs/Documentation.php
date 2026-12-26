<?php

namespace App\Docs;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Reads the documentation checkout (manifest.json + {locale}/{slug}.md),
 * renders pages to HTML and builds navigation, outlines and the search index.
 *
 * Rendered pages are cached in storage/cache/docs, keyed by file and mtime.
 */
final class Documentation
{
    /** Bumped when render() changes, so cached pages are rendered again. */
    private const RENDER_VERSION = 4;

    /** Reading speed for the "N min" estimate (words of prose per minute; code is skimmed). */
    private const WORDS_PER_MINUTE = 200;

    /** @var array<string, mixed>|null */
    private ?array $manifest = null;

    private ?MarkdownConverter $converter = null;

    public function __construct(
        private readonly string $path,
        private readonly string $cachePath,
    ) {}

    // ── Manifest ──────────────────────────────────────────────────────────

    /** @return array<string, string> code => label */
    public function locales(): array
    {
        return $this->manifest()['locales'] ?? ['en' => 'English'];
    }

    public function version(): string
    {
        return (string) ($this->manifest()['version'] ?? '1.x');
    }

    public function hasLocale(string $locale): bool
    {
        return array_key_exists($locale, $this->locales());
    }

    /**
     * Sidebar: sections with their pages, titles in $locale.
     *
     * @return list<array{id: string, title: string, pages: list<array{slug: string, title: string}>}>
     */
    public function navigation(string $locale): array
    {
        $nav = [];
        foreach ($this->manifest()['sections'] ?? [] as $section) {
            $pages = [];
            foreach ($section['pages'] as $page) {
                $pages[] = ['slug' => $page['slug'], 'title' => $this->title($page['title'], $locale)];
            }
            $nav[] = [
                'id'    => (string) ($section['id'] ?? md5(json_encode($section['title']) ?: '')),
                'title' => $this->title($section['title'], $locale),
                'pages' => $pages,
            ];
        }
        return $nav;
    }

    /**
     * Pages in reading order.
     *
     * @return list<array{slug: string, title: string, section: string}>
     */
    public function pages(string $locale): array
    {
        $flat = [];
        foreach ($this->navigation($locale) as $section) {
            foreach ($section['pages'] as $page) {
                $flat[] = $page + ['section' => $section['title']];
            }
        }
        return $flat;
    }

    /**
     * Learning paths (manifest "paths"): ordered steps over existing pages, with reading time.
     * Steps that name a missing page are skipped; a path left without steps is dropped.
     *
     * @return list<array{id: string, title: string, desc: string, minutes: int,
     *                    steps: list<array{slug: string, title: string, minutes: int}>}>
     */
    public function paths(string $locale): array
    {
        $titles = array_column($this->pages($locale), 'title', 'slug');
        $paths  = [];
        foreach ($this->manifest()['paths'] ?? [] as $path) {
            $steps = [];
            foreach ((array) ($path['steps'] ?? []) as $slug) {
                if (is_string($slug) && isset($titles[$slug]) && $this->exists($locale, $slug)) {
                    $steps[] = ['slug' => $slug, 'title' => $titles[$slug], 'minutes' => $this->page($locale, $slug)['minutes']];
                }
            }
            if ($steps === []) {
                continue;
            }
            $paths[] = [
                'id'      => (string) $path['id'],
                'title'   => $this->title((array) ($path['title'] ?? []), $locale),
                'desc'    => $this->title((array) ($path['desc'] ?? []), $locale),
                'minutes' => array_sum(array_column($steps, 'minutes')),
                'steps'   => $steps,
            ];
        }
        return $paths;
    }

    /**
     * The paths a page belongs to, with its position in each.
     *
     * @return list<array{id: string, title: string, step: int, total: int,
     *                    steps: list<array{slug: string, title: string, minutes: int}>,
     *                    next: ?array{slug: string, title: string, minutes: int}}>
     */
    public function pathsFor(string $locale, string $slug): array
    {
        $found = [];
        foreach ($this->paths($locale) as $path) {
            $index = array_search($slug, array_column($path['steps'], 'slug'), true);
            if ($index === false) {
                continue;
            }
            $found[] = [
                'id'    => $path['id'],
                'title' => $path['title'],
                'step'  => $index + 1,
                'total' => count($path['steps']),
                'steps' => $path['steps'],
                'next'  => $path['steps'][$index + 1] ?? null,
            ];
        }
        return $found;
    }

    public function exists(string $locale, string $slug): bool
    {
        return $this->hasLocale($locale)
            && preg_match('/^[a-z0-9-]+$/', $slug) === 1
            && $this->find($locale, $slug) !== null
            && is_file($this->file($locale, $slug));
    }

    // ── Pages ─────────────────────────────────────────────────────────────

    /**
     * Rendered page: title, HTML, outline (h2/h3), section, prev/next.
     *
     * @return array{slug: string, title: string, section: string, html: string,
     *               outline: list<array{level: int, id: string, text: string}>,
     *               prev: ?array{slug: string, title: string}, next: ?array{slug: string, title: string}}
     */
    public function page(string $locale, string $slug): array
    {
        $file   = $this->file($locale, $slug);
        $cached = $this->cachePath . '/' . $locale . '-' . $slug . '-' . filemtime($file) . '-r' . self::RENDER_VERSION . '.php';

        if (is_file($cached)) {
            /** @var array{html: string, outline: list<array{level: int, id: string, text: string}>, title: string, minutes: int, updated: ?string, tabs: bool} $rendered */
            $rendered = require $cached;
        } else {
            $rendered = $this->render((string) file_get_contents($file), $locale);
            $rendered['updated'] = $this->lastChanged($locale . '/' . $slug . '.md');
            $this->store($cached, $rendered);
        }

        $pages = $this->pages($locale);
        $index = array_search($slug, array_column($pages, 'slug'), true);
        $meta  = $pages[$index];

        return [
            'slug'    => $slug,
            'title'   => $meta['title'],
            'section' => $meta['section'],
            'html'    => $rendered['html'],
            'outline' => $rendered['outline'],
            'minutes' => $rendered['minutes'],
            'updated' => $rendered['updated'],
            'tabs'    => $rendered['tabs'],
            'description' => $rendered['description'] ?? '',
            'prev'    => $index > 0 ? array_intersect_key($pages[$index - 1], ['slug' => 1, 'title' => 1]) : null,
            'next'    => $index < count($pages) - 1 ? array_intersect_key($pages[$index + 1], ['slug' => 1, 'title' => 1]) : null,
        ];
    }

    /**
     * Search index for $locale: one entry per page and per h2/h3 section.
     *
     * Cached in storage/cache/docs, keyed by the manifest and page mtimes, so
     * a `git pull` of the docs rebuilds it on the next request.
     *
     * @return list<array{title: string, page: string, section: string, url: string, text: string}>
     */
    public function searchIndex(string $locale): array
    {
        $stamp = (string) filemtime($this->path . '/manifest.json');
        foreach ($this->pages($locale) as $page) {
            $stamp .= '|' . (@filemtime($this->file($locale, $page['slug'])) ?: 0);
        }
        $cached = $this->cachePath . '/search-' . $locale . '-' . md5($stamp) . '.php';

        if (is_file($cached)) {
            /** @var list<array{title: string, page: string, section: string, url: string, text: string}> */
            return require $cached;
        }

        $index = $this->buildSearchIndex($locale);
        $this->store($cached, $index);

        return $index;
    }

    /**
     * @return list<array{title: string, page: string, section: string, url: string, text: string}>
     */
    private function buildSearchIndex(string $locale): array
    {
        $index = [];
        foreach ($this->pages($locale) as $page) {
            if (!is_file($this->file($locale, $page['slug']))) {
                continue;
            }
            $markdown = (string) file_get_contents($this->file($locale, $page['slug']));
            $parts    = preg_split('/^(#{2,3})\s+(.+)$/m', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$markdown];

            $index[] = [
                'title'   => $page['title'],
                'page'    => $page['title'],
                'section' => $page['section'],
                'url'     => "/{$locale}/docs/{$page['slug']}",
                'text'    => $this->plain($parts[0]),
            ];

            for ($i = 1; $i + 2 < count($parts) + 1; $i += 3) {
                $heading = trim($parts[$i + 1] ?? '');
                if ($heading === '') {
                    continue;
                }
                $index[] = [
                    'title'   => $this->plain($heading),
                    'page'    => $page['title'],
                    'section' => $page['section'],
                    'url'     => "/{$locale}/docs/{$page['slug']}#" . self::anchor($this->plain($heading)),
                    'text'    => $this->plain($parts[$i + 2] ?? ''),
                ];
            }
        }
        return $index;
    }

    // ── Rendering ─────────────────────────────────────────────────────────

    /**
     * @return array{html: string, outline: list<array{level: int, id: string, text: string}>, title: string}
     */
    private function render(string $markdown, string $locale): array
    {
        // A fence marked "pt" (```php pt) is the Portuguese version of the
        // block just above it: CommonMark keeps only the first word of the
        // info string, so it becomes language-php-pt and is paired below.
        $source = (string) preg_replace('/^(\s{0,3}(?:`{3,}|~{3,}))\s*([\w-]+)[ \t]+pt[ \t]*$/m', '$1$2-pt', $markdown);

        $html = $this->converter()->convert($source)->getContent();

        // Code blocks without a language stay plain text (no guessing by the highlighter).
        $html = str_replace('<pre><code>', '<pre><code class="language-plaintext">', $html);

        // English block followed by its Portuguese version → one block with tabs.
        $tabs = false;
        $html = (string) preg_replace_callback(
            // (?:(?!</code>).)* never leaves its own block: no pairing across the text between two blocks.
            '#<pre><code class="language-([\w-]+)">((?:(?!</code>).)*)</code></pre>\s*<pre><code class="language-\1-pt">((?:(?!</code>).)*)</code></pre>#s',
            function (array $m) use (&$tabs): string {
                $tabs = true;
                return '<div class="code-tabs" data-code-tabs>'
                    . '<pre data-variant="en"><code class="language-' . $m[1] . '">' . $m[2] . '</code></pre>'
                    . '<pre data-variant="pt"><code class="language-' . $m[1] . '">' . $m[3] . '</code></pre>'
                    . '</div>';
            },
            $html
        );
        // A "pt" block with no English block above it is shown as a normal block.
        $html = (string) preg_replace('#<code class="language-([\w-]+)-pt">#', '<code class="language-$1">', $html);

        // Heading ids + outline (h2/h3), unique per page.
        $outline = [];
        $used    = [];
        $title   = '';
        $html = (string) preg_replace_callback('/<h([1-3])>(.*?)<\/h\1>/s', function (array $m) use (&$outline, &$used, &$title) {
            $text = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8'));
            if ($m[1] === '1') {
                $title = $text;
                return '';   // the layout prints the page title
            }
            $id = self::anchor($text);
            $base = $id;
            for ($n = 2; isset($used[$id]); $n++) {
                $id = "{$base}-{$n}";
            }
            $used[$id] = true;
            $outline[] = ['level' => (int) $m[1], 'id' => $id, 'text' => $text];

            return sprintf('<h%1$d id="%2$s"><a class="anchor" href="#%2$s" aria-hidden="true">#</a>%3$s</h%1$d>', $m[1], $id, $m[2]);
        }, $html);

        // Relative links: routing.md#x → /{locale}/docs/routing#x
        $html = (string) preg_replace_callback('/href="([a-z0-9-]+)\.md(#[^"]*)?"/', fn (array $m) => 'href="/' . $locale . '/docs/' . $m[1] . ($m[2] ?? '') . '"', $html);

        // External links open in a new tab.
        $html = (string) preg_replace('/<a href="(https?:\/\/[^"]+)"/', '<a href="$1" target="_blank" rel="noopener"', $html);

        // > **Note** / **Tip** / **Warning** callouts.
        $html = (string) preg_replace_callback('/<blockquote>\s*<p><strong>(Note|Tip|Warning|Nota|Dica|Aviso)<\/strong>\s*/', function (array $m) {
            $kind = match ($m[1]) {
                'Tip', 'Dica'       => 'tip',
                'Warning', 'Aviso'  => 'warning',
                default             => 'note',
            };
            return '<blockquote class="callout callout-' . $kind . '"><p><strong>' . $m[1] . '</strong> ';
        }, $html);

        // Wrap tables for horizontal scrolling on small screens.
        $html = str_replace(['<table>', '</table>'], ['<div class="table-wrap"><table>', '</table></div>'], $html);

        return ['html' => $html, 'outline' => $outline, 'title' => $title, 'minutes' => $this->minutes($markdown), 'tabs' => $tabs, 'description' => self::summary($html)];
    }

    /** Meta description: the first paragraph as plain text, cut at a word near 160 characters. */
    public static function summary(string $html): string
    {
        if (preg_match('#<p>(.*?)</p>#s', $html, $m) !== 1) {
            return '';
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')));
        if (mb_strlen($text) <= 160) {
            return $text;
        }
        $cut = mb_substr($text, 0, 157);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > 100 ? mb_substr($cut, 0, $space) : $cut, " ,.;:—-") . '…';
    }

    /** Reading time: prose words at WORDS_PER_MINUTE; a code block counts as its lines / 10 minutes' worth of skimming. */
    private function minutes(string $markdown): int
    {
        $codeLines = 0;
        $prose = (string) preg_replace_callback('/^```.*?^```/ms', function (array $m) use (&$codeLines): string {
            $codeLines += substr_count($m[0], "\n");
            return ' ';
        }, $markdown);
        $words = count(preg_split('/\s+/u', trim(strip_tags($prose)), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        return max(1, (int) round($words / self::WORDS_PER_MINUTE + $codeLines / 60));
    }

    /** Date (Y-m-d) of the last commit that changed $relative in the docs checkout, or null without git. */
    private function lastChanged(string $relative): ?string
    {
        if (!is_dir($this->path . '/.git') || !function_exists('exec')) {
            return null;
        }
        $out = [];
        @exec('git -C ' . escapeshellarg($this->path) . ' log -1 --format=%cs -- ' . escapeshellarg($relative) . ' 2>/dev/null', $out);
        $date = trim($out[0] ?? '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null;
    }

    public static function anchor(string $text): string
    {
        // GitHub-style: lowercase, keep letters (any script), digits, _ and -.
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = (string) preg_replace('/[^\p{L}\p{N}_\s-]/u', '', $text);
        $text = (string) preg_replace('/[\s-]+/u', '-', $text);
        return trim($text, '-') ?: 'section';
    }

    private function plain(string $markdown): string
    {
        $text = (string) preg_replace('/```.*?```/s', ' ', $markdown);
        $text = (string) preg_replace('/[`*_>#|\[\]()]/', ' ', $text);
        $text = (string) preg_replace('/\s+/', ' ', $text);
        return mb_substr(trim($text), 0, 300);
    }

    private function converter(): MarkdownConverter
    {
        if ($this->converter === null) {
            $environment = new Environment([
                'html_input'         => 'escape',
                'allow_unsafe_links' => false,
            ]);
            $environment->addExtension(new CommonMarkCoreExtension());
            $environment->addExtension(new GithubFlavoredMarkdownExtension());
            $this->converter = new MarkdownConverter($environment);
        }
        return $this->converter;
    }

    // ── Internals ─────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function manifest(): array
    {
        if ($this->manifest === null) {
            $file = $this->path . '/manifest.json';
            if (!is_file($file)) {
                throw new \RuntimeException("Documentation manifest not found at {$file}. Run: git submodule update --init");
            }
            $this->manifest = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        }
        return $this->manifest;
    }

    /** @return array<string, mixed>|null */
    private function find(string $locale, string $slug): ?array
    {
        foreach ($this->manifest()['sections'] ?? [] as $section) {
            foreach ($section['pages'] as $page) {
                if ($page['slug'] === $slug) {
                    return $page;
                }
            }
        }
        return null;
    }

    private function file(string $locale, string $slug): string
    {
        return $this->path . '/' . $locale . '/' . $slug . '.md';
    }

    /** @param array<string, string> $titles */
    private function title(array $titles, string $locale): string
    {
        return $titles[$locale] ?? $titles['en'] ?? reset($titles) ?: '';
    }

    /** @param array<string, mixed> $data */
    private function store(string $file, array $data): void
    {
        if (!is_dir($this->cachePath)) {
            @mkdir($this->cachePath, 0755, true);
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, '<?php return ' . var_export($data, true) . ';') !== false) {
            @rename($tmp, $file);
        }
    }
}
