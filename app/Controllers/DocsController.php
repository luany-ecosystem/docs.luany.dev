<?php

namespace App\Controllers;

use App\Docs\Copy;
use App\Docs\Documentation;
use App\Docs\Glossary;
use App\Docs\Releases;
use Luany\Core\Http\Request;
use Luany\Core\Http\Response;

class DocsController extends Controller
{
    public function __construct(private readonly Documentation $docs) {}

    /** "/" → the visitor's language (Accept-Language), default English. */
    public function home(Request $request): Response
    {
        return redirect('/' . $this->preferredLocale($request));
    }

    public function landing(string $locale): Response|string
    {
        if (!$this->docs->hasLocale($locale)) {
            abort(404);
        }

        return view('pages.landing', $this->shared($locale, path: '') + [
            'first'    => $this->docs->pages($locale)[0] ?? null,
            'packages' => ecosystem(),
        ]);
    }

    public function index(string $locale): Response
    {
        if (!$this->docs->hasLocale($locale)) {
            abort(404);
        }

        return redirect("/{$locale}/docs/" . config('docs.default_page'));
    }

    public function show(string $locale, string $slug): string
    {
        if (!$this->docs->exists($locale, $slug)) {
            abort(404);
        }

        $page = $this->docs->page($locale, $slug);

        return view('pages.doc', $this->shared($locale, path: '/docs/' . $slug) + [
            'page'    => $page,
            'paths'   => $this->docs->pathsFor($locale, $slug),
            'editUrl' => str_replace(['{locale}', '{slug}'], [$locale, $slug], (string) config('docs.edit_url')),
        ]);
    }

    /** Learning paths: guided routes through the documentation. */
    public function learn(string $locale): string
    {
        $this->localeOr404($locale);

        return view('pages.learn', $this->shared($locale, 'learn', '/learn') + ['paths' => $this->docs->paths($locale)]);
    }

    /** English ↔ Portuguese glossary, generated from the installed packages. */
    public function glossary(string $locale, Glossary $glossary): string
    {
        $this->localeOr404($locale);

        return view('pages.glossary', $this->shared($locale, 'glossary', '/glossary') + ['groups' => $glossary->groups()]);
    }

    /** What's new: GitHub releases of the ecosystem, newest first. */
    public function changelog(string $locale, Releases $releases): string
    {
        $this->localeOr404($locale);

        return view('pages.changelog', $this->shared($locale, 'changelog', '/changelog') + [
            'releases'  => $releases->all(),
            'fetchedAt' => $releases->fetchedAt(),
            'repos'     => (array) config('docs.releases.repos', []),
        ]);
    }

    public function search(string $locale): Response
    {
        if (!$this->docs->hasLocale($locale)) {
            abort(404);
        }

        return response(json_encode($this->docs->searchIndex($locale), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]')
            ->header('Content-Type', 'application/json; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=600');
    }

    public function robots(): Response
    {
        return response("User-agent: *\nDisallow: /*/search.json\n\nSitemap: " . url('/sitemap.xml') . "\n")
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /** Every page in every locale it exists in, with its hreflang alternates. */
    public function sitemap(): Response
    {
        $locales = array_keys($this->docs->locales());
        $entries = [['', null], ['/learn', null], ['/glossary', null], ['/changelog', null]];
        foreach ($this->docs->pages($locales[0]) as $page) {
            $entries[] = ['/docs/' . $page['slug'], $page['slug']];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
        foreach ($entries as [$path, $slug]) {
            $in = array_values(array_filter($locales, fn (string $code) => $slug === null || $this->docs->exists($code, $slug)));
            $links = '';
            foreach ($in as $code) {
                $links .= '    <xhtml:link rel="alternate" hreflang="' . $code . '" href="' . e(url('/' . $code . $path)) . '"/>' . "\n";
            }
            if ($in !== []) {
                $links .= '    <xhtml:link rel="alternate" hreflang="x-default" href="' . e(url('/' . $in[0] . $path)) . '"/>' . "\n";
            }
            foreach ($in as $code) {
                $updated = $slug !== null ? $this->docs->page($code, $slug)['updated'] : null;
                $xml .= "  <url>\n    <loc>" . e(url('/' . $code . $path)) . "</loc>\n"
                    . ($updated !== null ? "    <lastmod>{$updated}</lastmod>\n" : '')
                    . $links . "  </url>\n";
            }
        }

        return response($xml . "</urlset>\n")
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->header('Cache-Control', 'public, max-age=3600');
    }

    private function localeOr404(string $locale): void
    {
        if (!$this->docs->hasLocale($locale)) {
            abort(404);
        }
    }

    /**
     * @param ?string $study the study page being shown (learn, glossary, changelog): the language switch keeps it
     * @param ?string $path  the page's path after the locale ("/docs/routing"); gives the canonical URL and the
     *                       hreflang alternates (only the locales the page exists in)
     * @return array<string, mixed>
     */
    private function shared(string $locale, ?string $study = null, ?string $path = null): array
    {
        $alternates = [];
        if ($path !== null) {
            $slug = str_starts_with($path, '/docs/') ? substr($path, 6) : null;
            foreach (array_keys($this->docs->locales()) as $code) {
                if ($slug === null || $this->docs->exists($code, $slug)) {
                    $alternates[$code] = url('/' . $code . $path);
                }
            }
        }

        return [
            'canonical'  => $alternates[$locale] ?? null,
            'alternates' => $alternates,
            'study'      => $study,
            'locale'     => $locale,
            'locales'    => $this->docs->locales(),
            'version'    => $this->docs->version(),
            'navigation' => $this->docs->navigation($locale),
            't'          => Copy::for($locale),
        ];
    }

    private function preferredLocale(Request $request): string
    {
        // Accept-Language: "pt-PT,pt;q=0.9,en;q=0.8" — highest q first, header order breaks ties.
        $ranked = [];
        foreach (explode(',', strtolower((string) $request->header('Accept-Language', ''))) as $i => $part) {
            [$tag, $params] = array_pad(explode(';', trim($part), 2), 2, '');
            $q = preg_match('/q=([0-9.]+)/', $params, $m) === 1 ? (float) $m[1] : 1.0;
            $code = explode('-', trim($tag))[0];
            if ($code !== '' && $q > 0) {
                $ranked[] = [$q, -$i, $code];
            }
        }
        rsort($ranked);

        foreach ($ranked as [, , $code]) {
            if ($this->docs->hasLocale($code)) {
                return $code;
            }
        }

        return (string) config('docs.default_locale');
    }
}
