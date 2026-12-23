<?php

namespace Tests\Unit;

use App\Docs\Glossary;
use PHPUnit\Framework\TestCase;

class GlossaryTest extends TestCase
{
    /** @return array<string, list<array{en: string, pt: string, variants: list<string>}>> */
    private function glossaryGroups(): array
    {
        $groups = [];
        foreach ((new Glossary(dirname(__DIR__, 2) . '/vendor'))->groups() as $group) {
            $groups[$group['id']] = $group['rows'];
        }
        return $groups;
    }

    /** @param list<array{en: string, pt: string, variants: list<string>}> $rows */
    private function pt(array $rows, string $en): ?string
    {
        foreach ($rows as $row) {
            if ($row['en'] === $en) {
                return $row['pt'];
            }
        }
        return null;
    }

    public function test_every_source_is_read(): void
    {
        $g = $this->glossaryGroups();

        $this->assertSame('vista()', $this->pt($g['functions'], 'view()'));
        $this->assertSame('Luany\Pt\Modelo', $this->pt($g['classes'], 'Luany\Database\Model'));
        $this->assertSame('Luany\Pt\Consulta', $this->pt($g['classes'], 'Luany\Database\ModelQuery'), 'the class it extends, not where a method comes from');
        $this->assertSame('$tabela', $this->pt($g['properties'], '$table'));
        $this->assertSame('@se', $this->pt($g['directives'], '@if'));
        $this->assertSame('obrigatorio', $this->pt($g['rules'], 'required'));
    }

    public function test_static_and_instance_methods_are_told_apart(): void
    {
        $g = $this->glossaryGroups();

        $this->assertSame('::encontrar()', $this->pt($g['methods-modelo'], '::find()'));
        $this->assertSame('->guardar()', $this->pt($g['methods-modelo'], '->save()'));
        $this->assertNull($this->pt($g['methods-rota'], '::get()'), 'identical names are left out');
    }

    public function test_variants_and_synonyms(): void
    {
        $g = $this->glossaryGroups();

        $file = array_values(array_filter($g['rules'], fn ($r) => $r['en'] === 'file'))[0];
        $this->assertSame('ficheiro', $file['pt']);
        $this->assertContains('arquivo', $file['variants']);

        $else = array_values(array_filter($g['directives'], fn ($r) => $r['en'] === '@else'))[0];
        $this->assertContains('@senão', $else['variants']);
    }

    public function test_missing_packages_give_an_empty_glossary(): void
    {
        $groups = (new Glossary(sys_get_temp_dir() . '/no-vendor-' . uniqid()))->groups();

        $this->assertNotContains('directives', array_column($groups, 'id'));
        $this->assertNotContains('functions', array_column($groups, 'id'));
    }
}
