<?php

namespace Tests\Unit;

use App\Docs\Documentation;
use PHPUnit\Framework\TestCase;

class DocumentationSummaryTest extends TestCase
{
    public function test_summary_is_the_first_paragraph_as_text(): void
    {
        $this->assertSame('Routes map a URI & a verb.', Documentation::summary('<pre>x</pre><p>Routes map a <code>URI</code> &amp; a verb.</p><p>More.</p>'));
        $this->assertSame('', Documentation::summary('<h2>Only a heading</h2>'));
    }

    public function test_long_summaries_are_cut_at_a_word(): void
    {
        $summary = Documentation::summary('<p>' . str_repeat('word ', 60) . '</p>');

        $this->assertLessThanOrEqual(158, mb_strlen($summary));
        $this->assertStringEndsWith('word…', $summary);
    }
}
