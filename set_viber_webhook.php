<?php
// Run once: php set_viber_webhook.php
// (run again when the ngrok URL changes)
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/notify_config.php';
require_once __DIR__ . '/notify.php';

$res = notify_http_post_json(
    'https://chatapi.viber.com/pa/set_webhook',
    ['X-Viber-Auth-Token: ' . VIBER_TOKEN],
    ['url' => VIBER_WEBHOOK_URL, 'event_types' => ['subscribed', 'unsubscribed', 'conversation_started']]
);
print_r($res);   // status = 0 means OK
