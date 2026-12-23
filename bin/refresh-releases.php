<?php

/**
 * Fill or refresh the "What's new" cache now (on deploy, or from cron):
 *   php bin/refresh-releases.php
 * The site also refreshes it on its own every 6 hours, after a response is sent.
 */

use App\Docs\Releases;
use Luany\Framework\Http\Kernel;

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->make(Kernel::class)->boot();   // config, providers

$releases = $app->make(Releases::class);
$releases->refresh();
printf("%d releases cached\n", count($releases->all()));
