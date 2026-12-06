<?php
require_once __DIR__ . '/admin/public/php/app_url.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
date_default_timezone_set('Asia/Jakarta');
$urlweb = RollRock_resolved_app_url();
$temp_dir = __DIR__ . '/temp/';
$template_path = 'admin/public/views/';
