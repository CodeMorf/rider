<?php
declare(strict_types=1);

$root = __DIR__;
$docroot = dirname($root);

$cfgDb = $docroot . '/config/db.php';
if (is_readable($cfgDb)) {
  require_once $cfgDb;
}

if (is_readable($docroot . '/config/session_boot.php')) {
  require_once $docroot . '/config/session_boot.php';
} else {
  if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('rider_sess');
    session_start();
  }
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/_helpers.php';
rider_register_error_handlers();

rider_http_headers();

if (!function_exists('db')) {
  rider_json(['ok' => false, 'error' => 'db_helper_missing'], 500);
}
