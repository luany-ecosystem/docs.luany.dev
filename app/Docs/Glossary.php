<?php

namespace App\Docs;

use Luany\Framework\Validation\Validator;

/**
 * English ↔ Portuguese glossary of the Luany API, built from the packages
 * themselves so it follows every release:
 *
 *   - luany/pt   resources/aliases.pt.json  functions, classes and methods
 *   - luany/pt   Luany\Pt\Modelo            model properties ("= $table" in each docblock)
 *   - luany/lte  resources/aliases.pt.json  template directives
 *   - framework  Validator::PORTUGUESE_RULES validation rule names
 *
 * A source that is missing (package not installed) is skipped.
 */
final class Glossary
{
    public function __construct(private readonly string $vendorPath) {}

    /**
     * Groups of rows, in display order. Each row: English term, Portuguese term,
     * accepted variants (other spellings that also work).
     *
     * @return list<array{id: string, title: ?string, en_class: ?string, pt_class: ?string,
     *                    rows: list<array{en: string, pt: string, variants: list<string>}>}>
     */
    public function groups(): array
    {
        $groups = [];
        $api    = $this->json('luany/pt/resources/aliases.pt.json');

        $functions = [];
        $methods   = [];   // pt class => [en class, rows]
        foreach ($api['entries'] ?? [] as $e) {
            $variants = array_values(array_map(fn ($v) => (string) $v, (array) ($e['variants'] ?? [])));
            if (($e['kind'] ?? '') === 'function') {
                $functions[] = ['en' => $e['en'] . '()', 'pt' => $e['pt'] . '()', 'variants' => array_map(fn ($v) => $v . '()', $variants)];
            } elseif (($e['kind'] ?? '') === 'method' && isset($e['class'], $e['en_class'])) {
                // The English class is the one the Portuguese class extends; en_class (where the
                // method itself comes from) only for wrappers such as Rota, which extend nothing.
                $methods[$e['class']] ??= [(class_exists($e['class']) ? get_parent_class($e['class']) : false) ?: $e['en_class'], []];
                if ($e['en'] !== $e['pt']) {   // Rota::get stays get: nothing to learn
                    $call = self::isStatic((string) $e['class'], (string) $e['pt']) ? '::' : '->';
                    $methods[$e['class']][1][] = ['en' => $call . $e['en'] . '()', 'pt' => $call . $e['pt'] . '()', 'variants' => $variants];
                }
            }
        }

        if ($methods !== []) {
            $classes = [];
            foreach ($methods as $pt => [$en]) {
                $classes[] = ['en' => $en, 'pt' => $pt, 'variants' => []];
            }
            $groups[] = ['id' => 'classes', 'title' => null, 'en_class' => null, 'pt_class' => null, 'rows' => $classes];
        }
        if ($functions !== []) {
            $groups[] = ['id' => 'functions', 'title' => null, 'en_class' => null, 'pt_class' => null, 'rows' => $functions];
        }
        $properties = $this->modelProperties();
        if ($properties !== []) {
            $groups[] = ['id' => 'properties', 'title' => null, 'en_class' => 'Luany\Database\Model', 'pt_class' => 'Luany\Pt\Modelo', 'rows' => $properties];
        }
        foreach ($methods as $pt => [$en, $rows]) {
            if ($rows !== []) {
                $groups[] = ['id' => 'methods-' . strtolower(self::short($pt)), 'title' => self::short($pt), 'en_class' => $en, 'pt_class' => $pt, 'rows' => $rows];
            }
        }

        $directives = [];
        foreach ($this->json('luany/lte/resources/aliases.pt.json')['entries'] ?? [] as $e) {
            $variants = array_map(fn ($v) => '@' . $v, (array) ($e['variants'] ?? []));
            $directives[] = ['en' => '@' . $e['en'], 'pt' => '@' . $e['pt'], 'variants' => array_values($variants)];
        }
        if ($directives !== []) {
            $groups[] = ['id' => 'directives', 'title' => null, 'en_class' => null, 'pt_class' => null, 'rows' => $directives];
        }

        $rules = $this->rules();
        if ($rules !== []) {
            $groups[] = ['id' => 'rules', 'title' => null, 'en_class' => null, 'pt_class' => null, 'rows' => $rules];
        }

        return $groups;
    }

    /** Number of terms (rows) in the glossary. */
    public function count(): int
    {
        return array_sum(array_map(fn (array $g) => count($g['rows']), $this->groups()));
    }

    /** @return list<array{en: string, pt: string, variants: list<string>}> */
    private function modelProperties(): array
    {
        if (!class_exists('Luany\Pt\Modelo')) {
            return [];
        }
        $rows = [];
        foreach ((new \ReflectionClass('Luany\Pt\Modelo'))->getProperties() as $property) {
            if ($property->getDeclaringClass()->getName() !== 'Luany\Pt\Modelo') {
                continue;
            }
            if (preg_match('/= \$(\w+)/', (string) $property->getDocComment(), $m) === 1) {
                $rows[] = ['en' => '$' . $m[1], 'pt' => '$' . $property->getName(), 'variants' => []];
            }
        }
        return $rows;
    }

    /** @return list<array{en: string, pt: string, variants: list<string>}> */
    private function rules(): array
    {
        if (!defined(Validator::class . '::PORTUGUESE_RULES')) {
            return [];
        }
        $byEnglish = [];
        foreach (Validator::PORTUGUESE_RULES as $pt => $en) {
            $byEnglish[$en][] = $pt;
        }
        $rows = [];
        foreach ($byEnglish as $en => $pts) {
            $rows[] = ['en' => $en, 'pt' => array_shift($pts), 'variants' => $pts];
        }
        return $rows;
    }

    /** @return array<string, mixed> */
    private function json(string $file): array
    {
        $path = $this->vendorPath . '/' . $file;
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($data) ? $data : [];
    }

    /** Model::find() vs $model->save(): read from the class when it is installed. */
    private static function isStatic(string $class, string $method): bool
    {
        return method_exists($class, $method) && (new \ReflectionMethod($class, $method))->isStatic();
    }

    private static function short(string $class): string
    {
        return substr(strrchr('\\' . $class, '\\') ?: $class, 1);
    }
}
