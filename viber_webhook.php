<?php
// viber_webhook.php -- receives Viber events and saves subscribers.
// This must be public HTTPS (ngrok / hosting).
require_once __DIR__ . '/config.php';   // includes notify.php

$body = file_get_contents('php://input');

// Verify that the request really came from Viber
$sig = $_SERVER['HTTP_X_VIBER_CONTENT_SIGNATURE'] ?? '';
if (!hash_equals(hash_hmac('sha256', $body, VIBER_TOKEN), $sig)) {
    http_response_code(403);
    exit;
}

$data = json_decode($body, true) ?: [];
$event = $data['event'] ?? '';

if ($event === 'subscribed' || $event === 'conversation_started') {
    $user = $data['user'] ?? [];
    if (!empty($user['id'])) {
        $pdo = pdo();
        notify_ensure_tables($pdo);
        // Only 'subscribed' is an opt-in. conversation_started is not a subscription yet.
        if ($event === 'subscribed') {
            $pdo->prepare('INSERT INTO notification_recipients (name, viber_id) VALUES (?, ?)
                           ON DUPLICATE KEY UPDATE name = VALUES(name), active = 1')
                ->execute([$user['name'] ?? 'Viber user', $user['id']]);
        }
    }
} elseif ($event === 'unsubscribed' && !empty($data['user_id'])) {
    pdo()->prepare('UPDATE notification_recipients SET active = 0 WHERE viber_id = ?')->execute([$data['user_id']]);
}

http_response_code(200);
echo 'ok';
