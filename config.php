<?php
declare(strict_types=1);

$cfgPick = function(array $keys, string $default = ''): string {
  if (!function_exists('cfg')) return $default;
  foreach ($keys as $k) {
    $v = (string)cfg($k, '');
    $v = trim($v);
    if ($v !== '') return $v;
  }
  return $default;
};

$RIDER_CFG = [
  'APP_NAME' => 'LogiHub Rider',
  'BASE_URL' => ($cfgPick(['BASE_URL'], '')),
  'ALLSENDER_API_BASE' => (getenv('ALLSENDER_API_BASE') ?: $cfgPick(['ALLSENDER_API_BASE','allsender_base_url'], 'https://auth.allsender.tech')),
  'ALLSENDER_API_KEY' => (getenv('ALLSENDER_API_KEY') ?: $cfgPick(['ALLSENDER_API_KEY','allsender_api_key'], '')),
  'ALLSENDER_INSTANCE' => (getenv('ALLSENDER_INSTANCE') ?: $cfgPick(['ALLSENDER_INSTANCE','allsender_instance_name'], '')),
  'ALLSENDER_WEBHOOK_SECRET' => (getenv('ALLSENDER_WEBHOOK_SECRET') ?: $cfgPick(['ALLSENDER_WEBHOOK_SECRET','allsender_webhook_secret'], '')),
  'GOOGLE_MAPS_KEY' => (getenv('GOOGLE_MAPS_KEY') ?: $cfgPick(['GOOGLE_MAPS_KEY','google_maps_api_key'], '')),
  'GOOGLE_GEOCODE_COUNTRY' => (getenv('GOOGLE_GEOCODE_COUNTRY') ?: $cfgPick(['GOOGLE_GEOCODE_COUNTRY'], 'DO')),
  'UPLOAD_MAX_MB' => 6,
  'DEMO_TASKS' => false,
];
