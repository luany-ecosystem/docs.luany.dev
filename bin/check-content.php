<?php

/**
 * Checks the documentation checkout: every page in manifest.json renders,
 * and every internal link points to an existing page and heading.
 *
 *   php bin/check-content.php [path] [--luany=path]      (default: DOCS_PATH or content/)
 *
 * With --luany (the luany executable), every `luany <command>` in the pages
 * must exist in that CLI.
 *
 * Missing pages in the default locale are errors; untranslated pages in
 * other locales are reported as warnings. Exit code 1 on any error.
 */

use App\Docs\Documentation;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$args = array_slice($argv, 1);
$cli  = null;
foreach ($args as $i => $arg) {
    if (str_starts_with($arg, '--luany=')) {
        $cli = substr($arg, 8);
        unset($args[$i]);
    }
}
$path = array_values($args)[0] ?? (getenv('DOCS_PATH') ?: 'content');
if ($path[0] !== '/') {
    // Relative to the current directory first, then to the project root.
    $path = is_dir(getcwd() . '/' . $path) ? getcwd() . '/' . $path : $root . '/' . $path;
}

$cache = sys_get_temp_dir() . '/luany-docs-check-' . getmypid();
$docs  = new Documentation(rtrim($path, '/'), $cache);

$errors = $warnings = [];
$rendered = [];

foreach (array_keys($docs->locales()) as $i => $locale) {
    foreach ($docs->pages($locale) as $page) {
        if (!$docs->exists($locale, $page['slug'])) {
            if ($i === 0) {
                $errors[] = "{$locale}/{$page['slug']}.md is missing";
            } else {
                $warnings[] = "{$locale}/{$page['slug']}.md is not translated yet";
            }
            continue;
        }
        $rendered[$locale][$page['slug']] = $docs->page($locale, $page['slug']);
    }
}

foreach ($rendered as $locale => $pages) {
    foreach ($pages as $slug => $page) {
        preg_match_all('#href="/' . $locale . '/docs/([a-z0-9-]+)(?:\#([^"]*))?"#', $page['html'], $links, PREG_SET_ORDER);
        preg_match_all('#href="\#([^"]+)"#', $page['html'], $local);

        foreach ($links as $link) {
            [$target, $anchor] = [$link[1], rawurldecode($link[2] ?? '')];
            if (!isset($pages[$target])) {
                $errors[] = "{$locale}/{$slug}.md links to missing page {$target}.md";
            } elseif ($anchor !== '' && !in_array($anchor, array_column($pages[$target]['outline'], 'id'), true)) {
                $errors[] = "{$locale}/{$slug}.md links to {$target}.md#{$anchor}, heading not found";
            }
        }
        foreach (array_map('rawurldecode', $local[1]) as $anchor) {
            if (!in_array($anchor, array_column($page['outline'], 'id'), true)) {
                $errors[] = "{$locale}/{$slug}.md links to #{$anchor}, heading not found";
            }
        }
        if (preg_match_all('#href="(?!https?:|/|\#|mailto:)([^"]+)"#', $page['html'], $odd)) {
            foreach ($odd[1] as $href) {
                $errors[] = "{$locale}/{$slug}.md has an unresolved link: {$href}";
            }
        }
    }
}

// Learning paths (manifest "paths"): unique ids, a title per locale, steps that are pages.
$manifest = json_decode((string) file_get_contents(rtrim($path, '/') . '/manifest.json'), true);
$known    = array_column($docs->pages(array_key_first($docs->locales())), 'slug');
$pathIds  = [];
foreach ((array) ($manifest['paths'] ?? []) as $n => $learn) {
    $id = (string) ($learn['id'] ?? '');
    if (preg_match('/^[a-z0-9-]+$/', $id) !== 1) {
        $errors[] = "manifest.json: path #{$n} needs an id (a-z, 0-9, -)";
        continue;
    }
    if (isset($pathIds[$id])) {
        $errors[] = "manifest.json: path id \"{$id}\" is used twice";
    }
    $pathIds[$id] = true;
    foreach (array_keys($docs->locales()) as $locale) {
        if (trim((string) ($learn['title'][$locale] ?? '')) === '' || trim((string) ($learn['desc'][$locale] ?? '')) === '') {
            $warnings[] = "manifest.json: path \"{$id}\" has no {$locale} title or description";
        }
    }
    if ((array) ($learn['steps'] ?? []) === []) {
        $errors[] = "manifest.json: path \"{$id}\" has no steps";
    }
    foreach ((array) ($learn['steps'] ?? []) as $step) {
        if (!in_array($step, $known, true)) {
            $errors[] = "manifest.json: path \"{$id}\" names a page that is not in the manifest: {$step}";
        }
    }
}

// Commands: `luany make:model` in a page exists in the CLI (doctr: the example of a typo).
if ($cli !== null) {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cli) . ' list', $list, $status);
    $list = preg_replace('/\e\[[0-9;]*m/', '', implode("\n", $list));
    preg_match_all('/^\s+([a-z]+(?:[:-][a-z]+)*)\b/m', (string) $list, $m);
    $commands = array_merge($m[1], ['list', 'help', 'doctr']);
    if ($status !== 0 || !in_array('migrate', $commands, true)) {
        $errors[] = "{$cli} list did not give the commands";
        $rendered = array_map(fn () => [], $rendered);
    }
    foreach (array_keys($rendered) as $locale) {
        foreach (array_keys($rendered[$locale]) as $slug) {
            $fence = false;
            foreach (file(rtrim($path, '/') . "/{$locale}/{$slug}.md") ?: [] as $n => $line) {
                if (preg_match('/^\s*(?:```|~~~)/', $line) === 1) {
                    $fence = !$fence;
                    continue;
                }
                // A code block: the whole line, without its comment. Text: what is between backticks.
                $code = [preg_replace('/(?:^|\s)(?:#|\/\/).*$/', '', $line)];
                if (!$fence) {
                    preg_match_all('/`([^`]+)`/', $line, $m);
                    $code = $m[1];
                }
                preg_match_all('/(?:^|\s|bin\/)luany ([a-z]+(?:[:-][a-z]+)*)(?![\w*:-])/m', implode("\n", $code), $m);
                foreach (array_diff($m[1], $commands) as $unknown) {
                    $errors[] = "{$locale}/{$slug}.md:" . ($n + 1) . " names a command that does not exist: luany {$unknown}";
                }
            }
        }
    }
}

array_map('unlink', glob($cache . '/*') ?: []);
@rmdir($cache);

foreach ($warnings as $w) {
    echo "  warn   {$w}\n";
}
foreach ($errors as $e) {
    echo "  error  {$e}\n";
}

$count = array_sum(array_map('count', $rendered));
echo "\n  {$count} pages rendered, " . count($errors) . ' error(s), ' . count($warnings) . " warning(s)\n";
exit($errors === [] ? 0 : 1);
