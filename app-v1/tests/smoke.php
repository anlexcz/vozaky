<?php
declare(strict_types=1);
$c = require dirname(__DIR__).'/src/bootstrap.php';
$s = json_decode(file_get_contents(dirname(__DIR__).'/schema/vozaky-1.0.schema.json'), true, 512, JSON_THROW_ON_ERROR);
if ($s['properties']['version']['const'] !== '1.0' || date_default_timezone_get() !== 'Europe/Prague' || str_starts_with($c['storage'], dirname(__DIR__).'/public')) { exit(1); }
echo "Smoke OK\n";
