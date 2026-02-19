<?php
declare(strict_types=1);

function asj_cfg(): array {
  static $cfg = null;
  if (is_array($cfg)) return $cfg;
  $path = __DIR__ . '/config/allsender_json.php';
  $cfg = is_file($path) ? (require $path) : [];
  if (!is_array($cfg)) $cfg = [];

  try {
    $docroot = rtrim((string)(dirname(__DIR__) ?: ''), '/');
    $dbPath = $docroot . '/config/db.php';
    if (is_file($dbPath)) {
      require_once $dbPath;
      if (function_exists('db')) {
        $pdo = db();
        if ($pdo instanceof PDO) {
          $tableExists = function(PDO $pdo, string $table): bool {
            try {
              $st = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=? LIMIT 1");
              $st->execute([$table]);
              return ((int)$st->fetchColumn() === 1);
            } catch (Throwable $e) {
              return false;
            }
          };

          $colExists = function(PDO $pdo, string $table, string $col): bool {
            try {
              $st = $pdo->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=? LIMIT 1");
              $st->execute([$table, $col]);
              return ((int)$st->fetchColumn() === 1);
            } catch (Throwable $e) {
              return false;
            }
          };

          $getSetting = function(PDO $pdo, string $k) use ($tableExists, $colExists): string {
            $k = trim($k);
            if ($k === '') return '';

            // 1) LogiHub: config_global (key/value/group_name/updated_at)
            if ($tableExists($pdo, 'config_global') && $colExists($pdo, 'config_global', 'key') && $colExists($pdo, 'config_global', 'value')) {
              try {
                $order = $colExists($pdo, 'config_global', 'updated_at') ? 'ORDER BY updated_at DESC' : '';
                $st = $pdo->prepare("SELECT value FROM config_global WHERE `key`=? {$order} LIMIT 1");
                $st->execute([$k]);
                $v = $st->fetchColumn();
                if ($v !== false && $v !== null && trim((string)$v) !== '') return trim((string)$v);
              } catch (Throwable $e) {}
            }

            // 2) Legacy: integrations_settings (setting_key/setting_value/is_active)
            if ($tableExists($pdo, 'integrations_settings') && $colExists($pdo, 'integrations_settings', 'setting_key') && $colExists($pdo, 'integrations_settings', 'setting_value')) {
              try {
                $order = '';
                if ($colExists($pdo, 'integrations_settings', 'updated_at')) $order = 'ORDER BY updated_at DESC';
                elseif ($colExists($pdo, 'integrations_settings', 'id')) $order = 'ORDER BY id DESC';
                $st = $pdo->prepare("SELECT setting_value FROM integrations_settings WHERE setting_key=? AND is_active=1 {$order} LIMIT 1");
                $st->execute([$k]);
                $v = $st->fetchColumn();
                if ($v !== false && $v !== null && trim((string)$v) !== '') return trim((string)$v);
              } catch (Throwable $e) {}
            }

            // 3) Fallback: system_settings
            if ($tableExists($pdo, 'system_settings') && $colExists($pdo, 'system_settings', 'value')) {
              try {
                if ($colExists($pdo, 'system_settings', 'key_name')) {
                  $order = $colExists($pdo, 'system_settings', 'updated_at') ? 'ORDER BY updated_at DESC' : '';
                  $st = $pdo->prepare("SELECT value FROM system_settings WHERE key_name=? {$order} LIMIT 1");
                  $st->execute([$k]);
                  $v = $st->fetchColumn();
                  if ($v !== false && $v !== null && trim((string)$v) !== '') return trim((string)$v);
                }
              } catch (Throwable $e) {}
              try {
                if ($colExists($pdo, 'system_settings', 'key')) {
                  $order = $colExists($pdo, 'system_settings', 'updated_at') ? 'ORDER BY updated_at DESC' : '';
                  $st = $pdo->prepare("SELECT value FROM system_settings WHERE `key`=? {$order} LIMIT 1");
                  $st->execute([$k]);
                  $v = $st->fetchColumn();
                  if ($v !== false && $v !== null && trim((string)$v) !== '') return trim((string)$v);
                }
              } catch (Throwable $e) {}
            }

            return '';
          };

          $api = $getSetting($pdo, 'allsender_api_key');
          $base = $getSetting($pdo, 'allsender_base_url');
          $inst = $getSetting($pdo, 'allsender_instance_name');
          $whs = $getSetting($pdo, 'allsender_webhook_secret');

          if ($api !== '' && ((string)($cfg['api_key'] ?? '')) === '') $cfg['api_key'] = $api;
          if ($base !== '' && ((string)($cfg['allsender_base_url'] ?? '')) === '') {
            $b = rtrim($base, '/');
            // normalize: if saved as https://auth.allsender.tech, expand to /api/v1
            if (!str_contains($b, '/api/')) $b .= '/api/v1';
            $cfg['allsender_base_url'] = $b;
          }
          if ($inst !== '' && ((string)($cfg['default_instance_name'] ?? '')) === '') $cfg['default_instance_name'] = $inst;
          if ($whs !== '' && ((string)($cfg['webhook_secret'] ?? '')) === '') $cfg['webhook_secret'] = $whs;
        }
      }
    }
  } catch (Throwable $e) {}

  return $cfg;
}

function asj_cfg_get(string $key, mixed $default=null): mixed {
  $cfg = asj_cfg();
  return array_key_exists($key, $cfg) ? $cfg[$key] : $default;
}

function asj_log(string $msg): void {
  $debug = (bool)asj_cfg_get('debug', false);
  if (!$debug) return;
  $file = (string)asj_cfg_get('log_file', __DIR__ . '/storage/allsender/debug.log');
  $dir = dirname($file);
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $date = date('Y-m-d H:i:s');
  @file_put_contents($file, "[$date] $msg\n", FILE_APPEND);
}

function asj_json_out(array $data, int $code=200): void {
  http_response_code($code);
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

function asj_read_raw_body(): string {
  $raw = file_get_contents('php://input');
  return is_string($raw) ? $raw : '';
}

function asj_digits_only(string $s): string {
  return preg_replace('~\D+~', '', $s) ?? '';
}

function asj_norm_e164_from_digits(string $d): string {
  $d = asj_digits_only($d);
  if ($d === '') return '';
  if (strlen($d) === 10 && (str_starts_with($d, '809') || str_starts_with($d, '829') || str_starts_with($d, '849'))) return '1' . $d;
  if (strlen($d) === 11 && str_starts_with($d, '1')) return $d;
  return $d;
}

function asj_remotejid_phone_digits(string $remoteJid): string {
  $x = trim($remoteJid);
  if ($x === '') return '';
  $x = explode('@', $x)[0] ?? $x;
  return asj_digits_only($x);
}

function asj_thread_key(string $instanceName, string $remoteJid): string {
  return sha1(strtolower(trim($instanceName)) . '|' . strtolower(trim($remoteJid)));
}

function asj_ensure_dir(string $path): bool {
  if (is_dir($path)) return true;
  return @mkdir($path, 0775, true);
}

function asj_json_read(string $path, array $default=[]): array {
  if (!is_file($path)) return $default;
  $raw = @file_get_contents($path);
  if (!is_string($raw) || $raw === '') return $default;
  $j = json_decode($raw, true);
  return is_array($j) ? $j : $default;
}

function asj_json_write_atomic(string $path, array $data): bool {
  $dir = dirname($path);
  if (!asj_ensure_dir($dir)) return false;
  $tmp = $path . '.tmp_' . bin2hex(random_bytes(6));
  $raw = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  if ($raw === false) return false;
  if (@file_put_contents($tmp, $raw) === false) return false;
  return @rename($tmp, $path);
}

function asj_ndjson_append(string $path, array $row): void {
  $dir = dirname($path);
  if (!asj_ensure_dir($dir)) return;
  $line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  if ($line === false) return;
  $fh = @fopen($path, 'ab');
  if (!$fh) return;
  @flock($fh, LOCK_EX);
  @fwrite($fh, $line . "\n");
  @flock($fh, LOCK_UN);
  @fclose($fh);
}

function asj_hmac_verify(string $secret, string $ts, string $sig, string $raw, int $toleranceSeconds=300): bool {
  if ($secret === '' || $ts === '' || $sig === '' || $raw === '') return false;
  if (!ctype_digit($ts)) return false;
  $now = time();
  if (abs($now - (int)$ts) > $toleranceSeconds) return false;
  $expected = 'sha256=' . hash_hmac('sha256', $ts . '.' . $raw, $secret);
  return hash_equals($expected, $sig);
}

function asj_is_status_event(string $eventType): bool {
  $t = strtolower(trim($eventType));
  if ($t === '') return false;
  if ($t === 'message.status') return true;
  if (str_starts_with($t, 'message.') && (str_contains($t, 'status') || str_contains($t, 'delivered') || str_contains($t, 'read') || str_contains($t, 'ack'))) return true;
  return false;
}

function asj_is_message_event(string $eventType): bool {
  $t = strtolower(trim($eventType));
  if ($t === '') return false;
  if (asj_is_status_event($t)) return false;
  return (str_starts_with($t, 'message.') || $t === 'message' || $t === 'message.received');
}

function asj_deep_find_first_numeric(array $arr, array $keys): ?float {
  $stack = [$arr];
  while ($stack) {
    $cur = array_pop($stack);
    foreach ($keys as $k) {
      if (array_key_exists($k, $cur)) {
        $v = $cur[$k];
        if (is_float($v) || is_int($v)) return (float)$v;
        if (is_string($v)) {
          $v2 = trim($v);
          if ($v2 !== '' && is_numeric($v2)) return (float)$v2;
        }
      }
    }
    foreach ($cur as $v) {
      if (is_array($v)) $stack[] = $v;
    }
  }
  return null;
}

function asj_deep_find_first_string(array $arr, array $keys): ?string {
  $stack = [$arr];
  while ($stack) {
    $cur = array_pop($stack);
    foreach ($keys as $k) {
      if (array_key_exists($k, $cur)) {
        $v = $cur[$k];
        if (is_string($v)) {
          $v2 = trim($v);
          if ($v2 !== '') return $v2;
        }
      }
    }
    foreach ($cur as $v) {
      if (is_array($v)) $stack[] = $v;
    }
  }
  return null;
}

function asj_parse_happened_at(array $msgData): string {
  $candidates = [
    $msgData['timestamp'] ?? null,
    $msgData['messageTimestamp'] ?? null,
    $msgData['t'] ?? null,
    $msgData['time'] ?? null,
    $msgData['ts'] ?? null,
    $msgData['createdAt'] ?? null,
  ];
  foreach ($candidates as $ts) {
    if (is_string($ts)) {
      $ts = trim($ts);
      if ($ts !== '') {
        $t = strtotime($ts);
        if ($t !== false) return date('Y-m-d H:i:s', $t);
      }
      if (ctype_digit($ts)) {
        $n = (int)$ts;
        if ($n > 9999999999) $n = (int)floor($n / 1000);
        if ($n > 0) return date('Y-m-d H:i:s', $n);
      }
    } elseif (is_int($ts)) {
      $n = (int)$ts;
      if ($n > 9999999999) $n = (int)floor($n / 1000);
      if ($n > 0) return date('Y-m-d H:i:s', $n);
    }
  }
  return date('Y-m-d H:i:s');
}

function asj_normalize_message_type(array $msgData, array $data): string {
  $t = '';
  if (isset($msgData['type']) && is_string($msgData['type'])) $t = $msgData['type'];
  if ($t === '' && isset($msgData['messageType']) && is_string($msgData['messageType'])) $t = $msgData['messageType'];
  if ($t === '' && isset($msgData['msgType']) && is_string($msgData['msgType'])) $t = $msgData['msgType'];
  if ($t === '' && isset($data['type']) && is_string($data['type'])) $t = $data['type'];
  $t = trim($t);

  return match ($t) {
    'imageMessage', 'image' => 'image',
    'audioMessage', 'audio', 'ptt' => 'audio',
    'videoMessage', 'video' => 'video',
    'documentMessage', 'document' => 'document',
    'locationMessage', 'location' => 'location',
    'conversation', 'text', '' => 'text',
    default => strtolower($t),
  };
}

function asj_extract_media(array $msgData, array $data): array {
  $url = '';
  $mime = '';
  if (isset($msgData['mediaUrl']) && is_string($msgData['mediaUrl'])) $url = $msgData['mediaUrl'];
  if ($url === '' && isset($data['mediaUrl']) && is_string($data['mediaUrl'])) $url = $data['mediaUrl'];

  if (isset($msgData['mediaMimetype']) && is_string($msgData['mediaMimetype'])) $mime = $msgData['mediaMimetype'];
  if ($mime === '' && isset($msgData['mimetype']) && is_string($msgData['mimetype'])) $mime = $msgData['mimetype'];
  if ($mime === '' && isset($data['mediaMimetype']) && is_string($data['mediaMimetype'])) $mime = $data['mediaMimetype'];
  if ($mime === '' && isset($data['mimetype']) && is_string($data['mimetype'])) $mime = $data['mimetype'];

  $candidates = ['imageMessage','audioMessage','documentMessage','videoMessage'];
  foreach ($candidates as $k) {
    if ($url !== '' && $mime !== '') break;
    $node = null;
    if (isset($msgData[$k]) && is_array($msgData[$k])) $node = $msgData[$k];
    elseif (isset($data[$k]) && is_array($data[$k])) $node = $data[$k];
    elseif (isset($data['message'][$k]) && is_array($data['message'][$k])) $node = $data['message'][$k];
    if (is_array($node)) {
      if ($url === '' && isset($node['mediaUrl']) && is_string($node['mediaUrl'])) $url = $node['mediaUrl'];
      if ($url === '' && isset($node['url']) && is_string($node['url'])) $url = $node['url'];
      if ($url === '' && isset($node['directPath']) && is_string($node['directPath'])) $url = $node['directPath'];
      if ($mime === '' && isset($node['mimetype']) && is_string($node['mimetype'])) $mime = $node['mimetype'];
      if ($mime === '' && isset($node['mediaMimetype']) && is_string($node['mediaMimetype'])) $mime = $node['mediaMimetype'];
    }
  }

  return [trim($url), trim($mime)];
}

function asj_extract_location(array $data, array $msgData): array {
  $lat = null;
  $lng = null;

  if (isset($data['locationLatitude']) || isset($data['locationLongitude'])) {
    $lat = $data['locationLatitude'] ?? $lat;
    $lng = $data['locationLongitude'] ?? $lng;
  }

  if (($lat === null || $lng === null) && isset($data['location']) && is_array($data['location'])) {
    $loc = $data['location'];
    $lat = $loc['latitude'] ?? ($loc['lat'] ?? $lat);
    $lng = $loc['longitude'] ?? ($loc['lng'] ?? ($loc['lon'] ?? $lng));
  }

  if (isset($data['degreesLatitude']) || isset($data['degreesLongitude'])) {
    $lat = $data['degreesLatitude'] ?? $lat;
    $lng = $data['degreesLongitude'] ?? $lng;
  }

  if (($lat === null || $lng === null) && isset($data['message']) && is_array($data['message'])) {
    $m = $data['message'];
    if (($lat === null || $lng === null) && (isset($m['locationLatitude']) || isset($m['locationLongitude']))) {
      $lat = $m['locationLatitude'] ?? $lat;
      $lng = $m['locationLongitude'] ?? $lng;
    }
    if (($lat === null || $lng === null) && isset($m['location']) && is_array($m['location'])) {
      $loc = $m['location'];
      $lat = $loc['latitude'] ?? ($loc['lat'] ?? $lat);
      $lng = $loc['longitude'] ?? ($loc['lng'] ?? ($loc['lon'] ?? $lng));
    }
    if (($lat === null || $lng === null) && (isset($m['degreesLatitude']) || isset($m['degreesLongitude']))) {
      $lat = $m['degreesLatitude'] ?? $lat;
      $lng = $m['degreesLongitude'] ?? $lng;
    }
  }

  if (($lat === null || $lng === null) && isset($data['message']['locationMessage']) && is_array($data['message']['locationMessage'])) {
    $lm = $data['message']['locationMessage'];
    $lat = $lm['degreesLatitude'] ?? $lat;
    $lng = $lm['degreesLongitude'] ?? $lng;
  }

  if ($lat === null) $lat = asj_deep_find_first_numeric($data, ['locationLatitude','degreesLatitude','latitude','lat']);
  if ($lng === null) $lng = asj_deep_find_first_numeric($data, ['locationLongitude','degreesLongitude','longitude','lng','lon']);

  $latF = null;
  $lngF = null;
  if ($lat !== null && is_numeric($lat)) $latF = (float)$lat;
  if ($lng !== null && is_numeric($lng)) $lngF = (float)$lng;
  if ($latF !== null && (abs($latF) > 90)) $latF = null;
  if ($lngF !== null && (abs($lngF) > 180)) $lngF = null;
  if ($latF !== null && $lngF !== null && (abs($latF) < 0.000001) && (abs($lngF) < 0.000001)) {
    $latF = null;
    $lngF = null;
  }

  $name = '';
  $addr = '';

  if (isset($msgData['locationName']) && is_string($msgData['locationName'])) $name = $msgData['locationName'];
  if ($name === '' && isset($data['locationName']) && is_string($data['locationName'])) $name = $data['locationName'];

  if (isset($msgData['locationAddress']) && is_string($msgData['locationAddress'])) $addr = $msgData['locationAddress'];
  if ($addr === '' && isset($data['locationAddress']) && is_string($data['locationAddress'])) $addr = $data['locationAddress'];

  if ($name === '') $name = (string)(asj_deep_find_first_string($data, ['locationName','name','title','placeName']) ?? '');
  if ($addr === '') $addr = (string)(asj_deep_find_first_string($data, ['locationAddress','address','formattedAddress','addr']) ?? '');

  $name = trim($name);
  $addr = trim($addr);

  return [
    'lat' => $latF,
    'lng' => $lngF,
    'name' => ($name !== '' ? $name : null),
    'address' => ($addr !== '' ? $addr : null),
  ];
}

function asj_preview(string $msgType, string $text): string {
  return match ($msgType) {
    'location' => '📍 Ubicación',
    'image' => '📷 Imagen',
    'audio' => '🎤 Audio',
    'video' => '🎬 Video',
    'document' => '📄 Documento',
    default => ($text !== '' ? mb_substr($text, 0, 120) : '—'),
  };
}

function asj_storage_root(): string {
  return __DIR__ . '/storage/allsender';
}

function asj_inbox_path(): string {
  return asj_storage_root() . '/inbox/' . date('Y-m-d') . '.ndjson';
}

function asj_thread_paths(string $instanceName, string $remoteJid): array {
  $k = asj_thread_key($instanceName, $remoteJid);
  $base = asj_storage_root() . '/threads/' . rawurlencode($instanceName);
  return [
    'ndjson' => $base . '/' . $k . '.ndjson',
    'meta' => $base . '/' . $k . '.meta.json',
    'key' => $k,
  ];
}

function asj_idemp_path(string $deliveryId): string {
  $k = sha1('d|' . strtolower(trim($deliveryId)));
  return asj_storage_root() . '/idemp/' . $k . '.json';
}

function asj_assignment_path(string $instanceName, string $remoteJid): string {
  $k = asj_thread_key($instanceName, $remoteJid);
  $base = asj_storage_root() . '/assignments/' . rawurlencode($instanceName);
  return $base . '/' . $k . '.json';
}

function asj_idempotent_check_and_mark(string $deliveryId, array $markData): bool {
  $path = asj_idemp_path($deliveryId);
  if (is_file($path)) return false;
  $markData['marked_at'] = date('Y-m-d H:i:s');
  $ok = asj_json_write_atomic($path, $markData);
  return $ok;
}

function asj_store_event_raw(string $deliveryId, string $eventType, string $instanceName, string $remoteJid, string $ts, string $sig, string $raw, array $event): void {
  asj_ndjson_append(asj_inbox_path(), [
    'received_at' => date('Y-m-d H:i:s'),
    'delivery_id' => $deliveryId,
    'event_type' => $eventType,
    'instance_name' => $instanceName,
    'remote_jid' => $remoteJid,
    'hdr_ts' => $ts,
    'hdr_sig' => $sig,
    'event' => $event,
  ]);
}

function asj_store_message(string $instanceName, string $remoteJid, array $row): void {
  $paths = asj_thread_paths($instanceName, $remoteJid);
  asj_ndjson_append($paths['ndjson'], $row);

  $meta = asj_json_read($paths['meta'], []);
  $meta['instance_name'] = $instanceName;
  $meta['remote_jid'] = $remoteJid;
  $meta['thread_key'] = $paths['key'];
  $meta['updated_at'] = date('Y-m-d H:i:s');
  $meta['last_message_at'] = $row['happened_at'] ?? $row['received_at'] ?? $meta['updated_at'];
  $meta['last_preview'] = $row['preview'] ?? null;
  $meta['last_direction'] = $row['direction'] ?? null;
  $meta['display_name'] = $row['push_name'] ?? ($meta['display_name'] ?? null);
  $meta['phone_digits'] = $row['phone_digits'] ?? ($meta['phone_digits'] ?? null);
  $meta['msg_count'] = (int)($meta['msg_count'] ?? 0) + 1;
  asj_json_write_atomic($paths['meta'], $meta);
}

function asj_http_post_json(string $url, array $headers, array $payload, int $timeout=15): array {
  $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  if ($body === false) return ['ok'=>false,'code'=>0,'res'=>'json_encode_fail'];
  if (!function_exists('curl_init')) return ['ok'=>false,'code'=>0,'res'=>'curl_missing'];

  $h = array_merge(['Content-Type: application/json'], $headers);

  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => $h,
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => $timeout,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
  ]);
  $res = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err = curl_error($ch);
  curl_close($ch);

  if ($res === false) return ['ok'=>false,'code'=>$code,'res'=>($err !== '' ? $err : 'curl_fail')];
  if ($code < 200 || $code >= 300) return ['ok'=>false,'code'=>$code,'res'=>is_string($res)?$res:'http_fail'];

  return ['ok'=>true,'code'=>$code,'res'=>is_string($res)?$res:'ok'];
}

function asj_allsender_send(string $instanceName, string $numberDigitsOrE164, string $type, string $message): array {
  $apiKey = (string)asj_cfg_get('api_key', '');
  $base = rtrim((string)asj_cfg_get('allsender_base_url', 'https://auth.allsender.tech/api/v1'), '/');
  if ($apiKey === '' || $instanceName === '') return ['ok'=>false,'code'=>0,'res'=>'missing_key_or_instance'];

  $payload = [
    'instanceName' => $instanceName,
    'number' => asj_norm_e164_from_digits($numberDigitsOrE164),
    'type' => $type,
    'message' => $message,
  ];

  $url = $base . '/send';
  return asj_http_post_json($url, ['Authorization: Bearer ' . $apiKey], $payload);
}

function asj_api_auth_or_401(): void {
  $expected = (string)asj_cfg_get('internal_token', '');
  if ($expected === '') return;
  $token = (string)($_SERVER['HTTP_X_LOGIHUB_TOKEN'] ?? ($_SERVER['HTTP_X_INTERNAL_TOKEN'] ?? ''));
  if ($token === '') {
    $q = $_GET['token'] ?? ($_POST['token'] ?? null);
    if (is_string($q)) $token = $q;
  }
  if ($token === '' || !hash_equals($expected, $token)) asj_json_out(['ok'=>false,'error'=>'unauthorized'], 401);
}

function asj_assignment_upsert(array $assignment): array {
  $instanceName = trim((string)($assignment['instanceName'] ?? $assignment['instance_name'] ?? ''));
  if ($instanceName === '') $instanceName = trim((string)asj_cfg_get('default_instance_name', ''));
  $clientRemoteJid = trim((string)($assignment['clientRemoteJid'] ?? $assignment['remoteJid'] ?? $assignment['remote_jid'] ?? ''));
  if ($instanceName === '' || $clientRemoteJid === '') return ['ok'=>false,'error'=>'missing_instance_or_remotejid'];

  $path = asj_assignment_path($instanceName, $clientRemoteJid);
  $cur = asj_json_read($path, []);

  $now = date('Y-m-d H:i:s');
  $clientName = trim((string)($assignment['clientName'] ?? $assignment['client_name'] ?? ($cur['client_name'] ?? '')));
  $driverName = trim((string)($assignment['driverName'] ?? $assignment['driver_name'] ?? ($cur['driver_name'] ?? '')));
  $driverPhone = trim((string)($assignment['driverPhone'] ?? $assignment['driver_phone'] ?? ($cur['driver_phone'] ?? '')));
  $jobType = trim((string)($assignment['jobType'] ?? $assignment['job_type'] ?? ($cur['job_type'] ?? '')));
  $item = trim((string)($assignment['item'] ?? ($cur['item'] ?? '')));
  $etaMinutes = (int)($assignment['etaMinutes'] ?? $assignment['eta_minutes'] ?? ($cur['eta_minutes'] ?? 0));

  $data = [
    'status' => (string)($cur['status'] ?? 'pending'),
    'instance_name' => $instanceName,
    'client_remote_jid' => $clientRemoteJid,
    'client_phone_digits' => asj_remotejid_phone_digits($clientRemoteJid),
    'client_name' => ($clientName !== '' ? $clientName : null),
    'driver_phone' => ($driverPhone !== '' ? asj_norm_e164_from_digits($driverPhone) : null),
    'driver_name' => ($driverName !== '' ? $driverName : null),
    'job_type' => ($jobType !== '' ? $jobType : null),
    'item' => ($item !== '' ? $item : null),
    'eta_minutes' => ($etaMinutes > 0 ? $etaMinutes : null),
    'created_at' => (string)($cur['created_at'] ?? $now),
    'updated_at' => $now,
  ];

  if (isset($assignment['status']) && is_string($assignment['status']) && $assignment['status'] !== '') {
    $data['status'] = $assignment['status'];
  }

  asj_json_write_atomic($path, $data);
  return ['ok'=>true,'path'=>$path,'assignment'=>$data];
}

function asj_assignment_get(string $instanceName, string $clientRemoteJid): array {
  $instanceName = trim($instanceName);
  if ($instanceName === '') $instanceName = trim((string)asj_cfg_get('default_instance_name', ''));
  $clientRemoteJid = trim($clientRemoteJid);
  if ($instanceName === '' || $clientRemoteJid === '') return [];
  return asj_json_read(asj_assignment_path($instanceName, $clientRemoteJid), []);
}

function asj_history_read(string $instanceName, string $remoteJid, int $limit=50): array {
  $instanceName = trim($instanceName);
  if ($instanceName === '') $instanceName = trim((string)asj_cfg_get('default_instance_name', ''));
  $remoteJid = trim($remoteJid);
  if ($instanceName === '' || $remoteJid === '') return [];
  $limit = max(1, min(200, $limit));
  $paths = asj_thread_paths($instanceName, $remoteJid);
  if (!is_file($paths['ndjson'])) return [];
  $lines = @file($paths['ndjson'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
  if (!is_array($lines)) return [];
  $slice = array_slice($lines, -$limit);
  $out = [];
  foreach ($slice as $ln) {
    $j = json_decode($ln, true);
    if (is_array($j)) $out[] = $j;
  }
  return $out;
}

function asj_build_driver_intro(array $assign): string {
  $company = (string)asj_cfg_get('company_name', 'Logihub');
  $driver = trim((string)($assign['driver_name'] ?? ''));
  $client = trim((string)($assign['client_name'] ?? ''));
  $job = trim((string)($assign['job_type'] ?? ''));
  $item = trim((string)($assign['item'] ?? ''));
  $eta = (int)($assign['eta_minutes'] ?? 0);

  $parts = [];
  $p1 = 'Hola';
  if ($client !== '') $p1 .= ' ' . $client;
  $p1 .= ', soy ' . ($driver !== '' ? $driver : 'tu mensajero') . ' de ' . $company . '.';
  $parts[] = $p1;

  $p2 = '';
  if ($job !== '') $p2 .= 'Estoy asignado para ' . $job;
  if ($item !== '') $p2 .= ($p2 !== '' ? ' de ' : '') . $item;
  if ($p2 !== '') $parts[] = $p2 . '.';

  if ($eta > 0) $parts[] = 'Tiempo estimado: ' . $eta . ' min.';
  $parts[] = 'Puedes enviarme tu ubicación por aquí.';

  return implode(' ', $parts);
}

function asj_build_driver_notify_new(array $assign, string $preview): string {
  $company = (string)asj_cfg_get('company_name', 'Logihub');
  $client = trim((string)($assign['client_name'] ?? ''));
  $job = trim((string)($assign['job_type'] ?? ''));
  $item = trim((string)($assign['item'] ?? ''));
  $eta = (int)($assign['eta_minutes'] ?? 0);
  $clientPhone = trim((string)($assign['client_phone_digits'] ?? ''));

  $txt = 'Cliente';
  if ($client !== '') $txt .= ' ' . $client;
  if ($clientPhone !== '') $txt .= ' (' . $clientPhone . ')';
  $txt .= ' escribió.';

  $more = [];
  if ($job !== '') $more[] = 'Servicio: ' . $job;
  if ($item !== '') $more[] = 'Artículo: ' . $item;
  if ($eta > 0) $more[] = 'ETA: ' . $eta . ' min';
  if ($preview !== '') $more[] = 'Mensaje: ' . $preview;

  return '[' . $company . '] ' . $txt . (count($more) ? ' ' . implode(' | ', $more) : '');
}
