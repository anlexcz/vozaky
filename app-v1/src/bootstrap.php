<?php
declare(strict_types=1);
$config = require dirname(__DIR__).'/config/default.php';
$local = dirname(__DIR__).'/config/local.php';
if (is_file($local)) { $config = array_replace($config, require $local); }
date_default_timezone_set($config['timezone']);
return $config;
