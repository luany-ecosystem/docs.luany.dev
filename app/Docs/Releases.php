<?php

namespace App\Docs;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * "What's new": the GitHub releases of every ecosystem repository, newest first.
 *
 * Same contract as Versions: results are cached (storage/cache/releases.json)
 * and never fetched while a visitor waits — a stale cache is served as is and
 * refreshed after the response is sent. A repository that cannot be reached
 * keeps its cached releases. Release notes are rendered to HTML when fetched,
 * with raw HTML escaped and unsafe links removed.
 */
final class Releases
{
    private const API = 'https://api.github.com/repos/%s/%s/releases?per_page=100';

    private bool $scheduled = false;

    /**
     * @param array<string, string> $repos repository => package label
     */
    public function __construct(
        private readonly string $cacheFile,
        private readonly string $owner,
        private readonly array $repos,
        private readonly bool $live = true,
        private readonly int $ttl = 21600,
        private readonly ?string $token = null,
    ) {}

    /**
     * Every release, newest first.
     *
     * @return list<array{package: string, repo: string, version: string, date: string, url: string, html: string}>
     */
    public function all(): array
    {
        $cache = $this->read();
        if ($this->live && (time() - (int) ($cache['fetched_at'] ?? 0)) >= $this->ttl) {
            $this->scheduleRefresh();
        }

        $all = [];
        foreach ($this->repos as $repo => $package) {
            foreach ((array) ($cache['repos'][$repo] ?? []) as $release) {
                $all[] = ['package' => $package, 'repo' => $repo] + $release;
            }
        }
        usort($all, fn (array $a, array $b) => strcmp($b['date'], $a['date']) ?: strcmp($a['package'], $b['package']));

        return $all;
    }

    /** Unix time of the last successful refresh, null before the first one. */
    public function fetchedAt(): ?int
    {
        $at = (int) ($this->read()['refreshed_at'] ?? 0);

        return $at > 0 ? $at : null;
    }

    /**
     * Fetch every repository now and write the cache (also used by tests and bin/refresh-releases).
     *
     * @param (callable(string): ?string)|null $http url → response body (null on failure)
     */
    public function refresh(?callable $http = null): void
    {
        $cache = $this->read();
        $repos = is_array($cache['repos'] ?? null) ? $cache['repos'] : [];

        $urls = [];
        foreach (array_keys($this->repos) as $repo) {
            $urls[$repo] = sprintf(self::API, $this->owner, $repo);
        }
        $bodies = $http !== null ? array_map($http, $urls) : $this->fetchAll($urls);

        foreach (array_keys($this->repos) as $repo) {
            $parsed = $this->parse($bodies[$repo] ?? null);
            if ($parsed !== null) {
                $repos[$repo] = $parsed;
            }
        }

        $this->write(['fetched_at' => time(), 'refreshed_at' => time(), 'repos' => $repos]);
    }

    /**
     * GitHub's release list → published, non-draft, non-prerelease entries.
     *
     * @return list<array{version: string, date: string, url: string, html: string}>|null null when the body is unusable
     */
    public function parse(?string $json): ?array
    {
        $data = $json !== null ? json_decode($json, true) : null;
        if (!is_array($data) || !array_is_list($data)) {
            return null;
        }

        $releases = [];
        foreach ($data as $r) {
            if (!is_array($r) || !empty($r['draft']) || !empty($r['prerelease']) || empty($r['published_at'])) {
                continue;
            }
            $releases[] = [
                'version' => (string) ($r['tag_name'] ?? ''),
                'date'    => substr((string) $r['published_at'], 0, 10),
                'url'     => (string) ($r['html_url'] ?? ''),
                'html'    => $this->markdown((string) ($r['body'] ?? '')),
            ];
        }

        return $releases;
    }

    private function markdown(string $text): string
    {
        static $converter = null;
        if ($converter === null) {
            $environment = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false]);
            $environment->addExtension(new CommonMarkCoreExtension());
            $environment->addExtension(new GithubFlavoredMarkdownExtension());
            $converter = new MarkdownConverter($environment);
        }
        $html = (string) $converter->convert(trim($text));

        // Release notes use ### for their sections: one level under the release heading on the page.
        return (string) preg_replace(['#<h[1-3]>#', '#</h[1-3]>#'], ['<h4>', '</h4>'], $html);
    }

    private function scheduleRefresh(): void
    {
        if ($this->scheduled) {
            return;
        }
        $this->scheduled = true;

        // Claim the refresh so concurrent requests don't all fetch.
        $cache = $this->read();
        $cache['fetched_at'] = time();
        $this->write($cache);

        register_shutdown_function(function (): void {
            // The visitor already has the page (PHP-FPM, FrankenPHP).
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('frankenphp_finish_request')) {
                frankenphp_finish_request();
            }
            try {
                $this->refresh();
            } catch (\Throwable) {
                // keep the cached releases
            }
        });
    }

    /**
     * @param  array<string, string> $urls
     * @return array<string, ?string>
     */
    private function fetchAll(array $urls): array
    {
        $headers = ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28'];
        if ($this->token !== null && $this->token !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->token;
        }

        if (!function_exists('curl_multi_init')) {
            $context = stream_context_create(['http' => [
                'header' => "User-Agent: docs.luany.dev\r\n" . implode("\r\n", $headers) . "\r\n", 'timeout' => 4, 'ignore_errors' => true,
            ]]);
            return array_map(function (string $url) use ($context): ?string {
                $body = @file_get_contents($url, false, $context);
                return is_string($body) && $body !== '' ? $body : null;
            }, $urls);
        }

        $multi = curl_multi_init();
        $handles = [];
        foreach ($urls as $key => $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_USERAGENT => 'docs.luany.dev', CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => $headers,
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[$key] = $ch;
        }

        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        $bodies = [];
        foreach ($handles as $key => $ch) {
            $body = curl_multi_getcontent($ch);
            $bodies[$key] = is_string($body) && $body !== '' && curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200 ? $body : null;
            curl_multi_remove_handle($multi, $ch);
        }
        curl_multi_close($multi);

        return $bodies;
    }

    /** @return array<string, mixed> */
    private function read(): array
    {
        $data = is_file($this->cacheFile) ? json_decode((string) @file_get_contents($this->cacheFile), true) : null;

        return is_array($data) ? $data : [];
    }

    /** @param array<string, mixed> $data */
    private function write(array $data): void
    {
        if (!is_dir(dirname($this->cacheFile))) {
            @mkdir(dirname($this->cacheFile), 0755, true);
        }
        $tmp = $this->cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false) {
            @rename($tmp, $this->cacheFile);
        }
    }
}
