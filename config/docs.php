<?php

return [
    // Checkout of github.com/luany-ecosystem/docs (git submodule at content/).
    'path' => env('DOCS_PATH', base_path('content')),

    'default_locale' => 'en',
    'default_page'   => 'installation',

    'github' => 'https://github.com/luany-ecosystem',
    'edit_url' => 'https://github.com/luany-ecosystem/docs/edit/main/{locale}/{slug}.md',

    // Live versions from Packagist / the VS Code Marketplace (cached 6 h, refreshed
    // after the response). The 'version' values below are the offline fallback.
    'live_versions' => filter_var(env('DOCS_LIVE_VERSIONS', true), FILTER_VALIDATE_BOOLEAN),

    // "What's new": GitHub releases of these repositories (cached 6 h, refreshed after the
    // response; bin/refresh-releases.php fills the cache on deploy). A token is optional:
    // without one GitHub allows 60 requests an hour, one refresh makes one per repository.
    'releases' => [
        'live'  => filter_var(env('DOCS_LIVE_RELEASES', true), FILTER_VALIDATE_BOOLEAN),
        'token' => env('DOCS_GITHUB_TOKEN'),
        'repos' => [
            'luany-framework'  => 'luany/framework',
            'luany-core'       => 'luany/core',
            'luany-database'   => 'luany/database',
            'luany-lte'        => 'luany/lte',
            'luany-cli'        => 'luany/cli',
            'luany'            => 'luany/luany',
            'luany-pt'         => 'luany/pt',
            'luany-starter'    => 'luany/starter',
            'luany-lphp'       => 'luany/lphp',
            'luany-lte-vscode' => 'LTE for VS Code',
        ],
    ],

    // Ecosystem (landing page, menus, footer).
    'packages' => [
        ['name' => 'luany/framework', 'version' => '1.5', 'repo' => 'luany-framework', 'docs' => 'request-lifecycle', 'icon' => 'layers',
         'desc' => ['en' => 'Container, HTTP kernel, validation, sessions, errors and helpers.', 'pt' => 'Container, kernel HTTP, validação, sessões, erros e helpers.']],
        ['name' => 'luany/core', 'version' => '1.4', 'repo' => 'luany-core', 'docs' => 'routing', 'icon' => 'route',
         'desc' => ['en' => 'Router, middleware pipeline, HTTP messages and PSR-7/15/17 bridges.', 'pt' => 'Router, pipeline de middleware, mensagens HTTP e pontes PSR-7/15/17.']],
        ['name' => 'luany/lte', 'version' => '1.3', 'repo' => 'luany-lte', 'docs' => 'lte-syntax', 'icon' => 'braces',
         'desc' => ['en' => 'Template engine with a real syntax tree, checked before it runs.', 'pt' => 'Motor de templates com árvore sintática real, verificado antes de executar.']],
        ['name' => 'luany/database', 'version' => '1.8', 'repo' => 'luany-database', 'docs' => 'models', 'icon' => 'database',
         'desc' => ['en' => 'Query builder, ORM with relationships and events, portable migrations.', 'pt' => 'Query builder, ORM com relações e eventos, migrations portáveis.']],
        ['name' => 'luany/cli', 'version' => '1.7', 'repo' => 'luany-cli', 'docs' => 'cli', 'icon' => 'terminal',
         'desc' => ['en' => 'New projects, generators, migrations, live reload and view checks.', 'pt' => 'Novos projetos, geradores, migrations, live reload e verificação de vistas.']],
        ['name' => 'luany/luany', 'version' => '1.5', 'repo' => 'luany', 'docs' => 'directory-structure', 'icon' => 'package',
         'desc' => ['en' => 'The application skeleton — a clean start, nothing to delete first.', 'pt' => 'O skeleton da aplicação — um início limpo, sem nada para apagar.']],
        ['name' => 'LTE for VS Code', 'version' => '1.2', 'marketplace' => 'luany.luany-lte', 'repo' => 'luany-lte-vscode', 'docs' => 'vscode', 'icon' => 'code',
         'desc' => ['en' => 'Highlighting, snippets, the Luany file icon and errors in the editor.', 'pt' => 'Realce, snippets, o ícone Luany e erros no editor.']],
    ],
];
