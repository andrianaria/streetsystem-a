<?php
$root = realpath(__DIR__ . '/../../');
$autoload = $root ? $root . '/vendor/autoload.php' : null;
if ($autoload && file_exists($autoload)) {
    require_once $autoload;
    if (class_exists('Dotenv\Dotenv')) {
        Dotenv\Dotenv::createImmutable($root)->safeLoad();
    }
}
require_once __DIR__ . '/app_url.php';
require_once __DIR__ . '/lib/runtime_config.php';

$urlweb = RollRock_resolved_app_url();
?>
