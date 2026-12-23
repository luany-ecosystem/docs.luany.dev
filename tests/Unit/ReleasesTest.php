<?php

namespace Tests\Unit;

use App\Docs\Releases;
use PHPUnit\Framework\TestCase;

class ReleasesTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/luany-releases-' . uniqid() . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    private function releases(): Releases
    {
        return new Releases($this->file, 'luany-ecosystem', ['luany-core' => 'luany/core', 'luany-pt' => 'luany/pt'], live: false);
    }

    /** @param list<array<string, mixed>> $list */
    private static function json(array $list): string
    {
        return (string) json_encode($list);
    }

    public function test_refresh_keeps_published_releases_newest_first(): void
    {
        $releases = $this->releases();
        $releases->refresh(fn (string $url) => str_contains($url, '/luany-core/')
            ? self::json([
                ['tag_name' => 'v1.4.0', 'published_at' => '2026-11-02T10:00:00Z', 'html_url' => 'https://x/1.4.0', 'body' => "### Added\n- **Thing**"],
                ['tag_name' => 'v1.5.0-rc1', 'published_at' => '2026-12-01T10:00:00Z', 'prerelease' => true, 'body' => ''],
                ['tag_name' => 'v1.5.0', 'published_at' => null, 'draft' => true, 'body' => ''],
            ])
            : self::json([['tag_name' => 'v1.0.0', 'published_at' => '2026-11-20T10:00:00Z', 'html_url' => 'https://x/pt', 'body' => 'First.']]));

        $all = $releases->all();

        $this->assertSame(['v1.0.0', 'v1.4.0'], array_column($all, 'version'));
        $this->assertSame(['luany/pt', 'luany/core'], array_column($all, 'package'));
        $this->assertSame('2026-11-02', $all[1]['date']);
        $this->assertStringContainsString('<h4>Added</h4>', $all[1]['html'], 'release headings sit under the release');
        $this->assertStringContainsString('<strong>Thing</strong>', $all[1]['html']);
        $this->assertNotNull($releases->fetchedAt());
    }

    public function test_release_notes_are_escaped(): void
    {
        $html = $this->releases()->parse(self::json([[
            'tag_name' => 'v1', 'published_at' => '2026-01-01T00:00:00Z',
            'body' => "<script>alert(1)</script>\n\n[x](javascript:alert(1))",
        ]]))[0]['html'];

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_an_unreachable_repository_keeps_its_cached_releases(): void
    {
        $releases = $this->releases();
        $releases->refresh(fn () => self::json([['tag_name' => 'v1.0.0', 'published_at' => '2026-11-20T10:00:00Z', 'body' => '']]));
        $releases->refresh(fn (string $url) => str_contains($url, '/luany-pt/') ? null : '{"message":"API rate limit exceeded"}');

        $this->assertSame(['luany/core', 'luany/pt'], array_column($releases->all(), 'package'));
    }

    public function test_no_cache_means_no_releases(): void
    {
        $this->assertSame([], $this->releases()->all());
        $this->assertNull($this->releases()->fetchedAt());
    }
}
