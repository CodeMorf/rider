<?php
declare(strict_types=1);

function rider_cfg(string $k, $default = null) {
  global $RIDER_CFG;
  if (!is_array($RIDER_CFG)) $RIDER_CFG = [];
  return array_key_exists($k, $RIDER_CFG) ? $RIDER_CFG[$k] : $default;
}

function rider_now(): string {
  return (new DateTime('now'))->format('Y-m-d H:i:s');
}

function rider_json($data, int $code = 200): void {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data, JSON_UNESCAPED_UNICODE);
  exit;
}



function rider_req_id(): string {
  static $id = null;
  if (is_string($id) && $id !== '') return $id;
  $id = bin2hex(random_bytes(8));
  return $id;
}

function rider_logs_dir(): string {
  $docroot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
  $d = $docroot . '/rider/logs';
  if ($docroot === '') $d = __DIR__ . '/logs';
  if (!is_dir($d)) @mkdir($d, 0775, true);
  return $d;
}

function rider_log(string $level, array $data = []): void {
  $dir = rider_logs_dir();
  $file = rtrim($dir, '/') . '/rider_' . date('Y-m-d') . '.log';
  $row = [
    'ts' => date('c'),
    'level' => $level,
    'rid' => rider_req_id(),
    'ip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
    'uri' => (string)($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . (string)($_SERVER['REQUEST_URI'] ?? ''),
    'ua' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
    'data' => $data,
  ];
  @file_put_contents($file, json_encode($row, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}

function rider_register_error_handlers(): void {
  static $done = false;
  if ($done) return;
  $done = true;

  set_exception_handler(function($e) {
    try {
      rider_log('uncaught', [
        'type' => is_object($e) ? get_class($e) : 'unknown',
        'message' => (string)($e->getMessage() ?? ''),
        'file' => (string)($e->getFile() ?? ''),
        'line' => (int)($e->getLine() ?? 0),
      ]);
    } catch (Throwable $t) {}
    if (!headers_sent()) {
      http_response_code(500);
      header('Content-Type: application/json; charset=utf-8');
    }
    $payload = ['ok' => false, 'error' => 'fatal', 'rid' => rider_req_id()];
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
  });

  register_shutdown_function(function() {
    $err = error_get_last();
    if (!$err) return;
    $type = (int)($err['type'] ?? 0);
    if (!in_array($type, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
    try {
      rider_log('shutdown_fatal', $err);
    } catch (Throwable $t) {}
  });
}

function rider_is_post(): bool {
  return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
}

function rider_csrf_token(): string {
  if (!isset($_SESSION['rider_csrf']) || !is_string($_SESSION['rider_csrf']) || strlen($_SESSION['rider_csrf']) < 16) {
    $_SESSION['rider_csrf'] = bin2hex(random_bytes(32));
  }
  return (string)$_SESSION['rider_csrf'];
}

function rider_require_csrf(): void {
  if (!rider_is_post()) return;
  $t = (string)($_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
  $s = (string)($_SESSION['rider_csrf'] ?? '');
  if ($t === '' || $s === '' || !hash_equals($s, $t)) {
    rider_json(['ok' => false, 'error' => 'csrf_invalid'], 403);
  }
}

function rider_uid(): int {
  return (int)($_SESSION['rider_uid'] ?? 0);
}

function rider_driver_id(): int {
  return (int)($_SESSION['rider_driver_id'] ?? 0);
}

function rider_require_driver(): void {
  if (rider_driver_id() <= 0) {
    rider_json(['ok' => false, 'error' => 'driver_missing'], 401);
  }
}

function rider_norm_phone(string $v): string {
  $d = preg_replace('/[^0-9]/', '', $v);
  return (string)$d;
}
function rider_table_exists(PDO $pdo, string $table): bool {
  try {
    $st = $pdo->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1");
    $st->execute([':t' => $table]);
    return (bool)$st->fetchColumn();
  } catch (Throwable $e) {
    return false;
  }
}

function rider_column_exists(PDO $pdo, string $table, string $column): bool {
  try {
    $st = $pdo->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1");
    $st->execute([':t' => $table, ':c' => $column]);
    return (bool)$st->fetchColumn();
  } catch (Throwable $e) {
    return false;
  }
}

function rider_http_headers(): void {
  header('X-Frame-Options: SAMEORIGIN');
  header('X-Content-Type-Options: nosniff');
  header('Referrer-Policy: same-origin');
  header('Permissions-Policy: camera=(self), microphone=(), geolocation=(self)');
}

function rider_is_logged(): bool {
  return (isset($_SESSION['rider_uid']) && (int)$_SESSION['rider_uid'] > 0 && isset($_SESSION['rider_driver_id']) && (int)$_SESSION['rider_driver_id'] > 0);
}

function rider_require_login(): void {
  if (rider_is_logged()) return;
  $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
  $xhr = (string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
  $wantsJson = (stripos($accept, 'application/json') !== false) || ($xhr !== '');
  if ($wantsJson) rider_json(['ok' => false, 'error' => 'unauthorized'], 401);
  header('Location: /rider/auth/login/');
  exit;
}

function rider_password_verify(string $plain, string $hash): bool {
  $hash = trim($hash);
  if ($hash === '') return false;
  if (str_starts_with($hash, '$2y$') || str_starts_with($hash, '$2a$') || str_starts_with($hash, '$2b$') || str_starts_with($hash, '$argon2')) {
    return password_verify($plain, $hash);
  }
  if (preg_match('/^[a-f0-9]{32}$/i', $hash)) {
    return hash_equals(strtolower($hash), strtolower(md5($plain)));
  }
  if (preg_match('/^[a-f0-9]{40}$/i', $hash)) {
    return hash_equals(strtolower($hash), strtolower(sha1($plain)));
  }
  return hash_equals($hash, $plain);
}

function rider_safe_basename(string $name): string {
  $name = basename($name);
  $name = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $name);
  $name = trim($name, '._-');
  if ($name === '') $name = bin2hex(random_bytes(8));
  return $name;
}

function rider_storage_dir(string $sub): string {
  $base = __DIR__ . '/storage';
  if (!is_dir($base)) @mkdir($base, 0775, true);
  $sub = trim($sub, '/');
  $dir = $base . ($sub !== '' ? '/' . $sub : '');
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
  return $dir;
}

function rider_upload_image(string $field, string $targetDir, int $maxMB = 6): array {
  if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) return ['ok' => false, 'error' => 'file_missing'];
  $f = $_FILES[$field];
  $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
  if ($err !== UPLOAD_ERR_OK) return ['ok' => false, 'error' => 'upload_error_' . $err];
  $size = (int)($f['size'] ?? 0);
  if ($size <= 0) return ['ok' => false, 'error' => 'empty_file'];
  if ($size > ($maxMB * 1024 * 1024)) return ['ok' => false, 'error' => 'file_too_large'];

  $tmp = (string)($f['tmp_name'] ?? '');
  if ($tmp === '' || !is_uploaded_file($tmp)) return ['ok' => false, 'error' => 'invalid_upload'];

  $info = @getimagesize($tmp);
  if (!$info) return ['ok' => false, 'error' => 'not_image'];

  $mime = (string)($info['mime'] ?? '');
  $ext = 'jpg';
  if ($mime === 'image/png') $ext = 'png';
  elseif ($mime === 'image/webp') $ext = 'webp';
  elseif ($mime === 'image/jpeg' || $mime === 'image/jpg') $ext = 'jpg';
  else return ['ok' => false, 'error' => 'mime_not_allowed'];

  if (!is_dir($targetDir)) @mkdir($targetDir, 0775, true);

  $name = 'proof_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
  $name = rider_safe_basename($name);
  $dest = rtrim($targetDir, '/') . '/' . $name;

  if (!@move_uploaded_file($tmp, $dest)) return ['ok' => false, 'error' => 'move_failed'];

  @chmod($dest, 0664);
  return ['ok' => true, 'filename' => $name, 'path' => $dest];
}

function rider_table_columns(PDO $pdo, string $table): array {
  $out = [];
  try {
    $st = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t");
    $st->execute([':t' => $table]);
    while ($c = $st->fetchColumn()) {
      $out[(string)$c] = true;
    }
  } catch (Throwable $e) {}
  return $out;
}

function rider_allsender_send(array $payload): array {
  $base = (string)rider_cfg('ALLSENDER_API_BASE', 'https://auth.allsender.tech');
  $key  = (string)rider_cfg('ALLSENDER_API_KEY', '');
  if ($key === '') return ['ok' => false, 'error' => 'allsender_key_missing'];

  $base = rtrim($base, '/');
  if (preg_match('~\/api\/v1$~', $base)) $url = $base . '/send';
  else $url = $base . '/api/v1/send';
  $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

  $ch = curl_init($url);
  curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
  curl_setopt($ch, CURLOPT_POST, true);
  curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
  curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $key,
    'Content-Type: application/json',
    'Accept: application/json',
  ]);
  curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
  curl_setopt($ch, CURLOPT_TIMEOUT, 20);

  $body = curl_exec($ch);
  $errno = curl_errno($ch);
  $err = curl_error($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  if ($errno) return ['ok' => false, 'error' => 'curl_' . $errno, 'message' => $err];
  if ($code < 200 || $code >= 300) return ['ok' => false, 'error' => 'http_' . $code, 'body' => (string)$body];

  $data = json_decode((string)$body, true);
  return ['ok' => true, 'data' => $data];
}
