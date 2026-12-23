<?php
/**
 * notify.php -- WhatsApp + Viber notifications for IT Asset Monitoring.
 * Included by config.php. Never throws: if sending fails, it only logs the error and the form save continues.
 */
require_once __DIR__ . '/notify_config.php';

function notify_http_post_json(string $url, array $headers, array $payload): array {
    if (!function_exists('curl_init')) {
        return ['error' => 'PHP cURL extension is not enabled'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $res = curl_exec($ch);
    if ($res === false) {
        $err = curl_error($ch);
        curl_close($ch);
        return ['error' => $err];
    }
    curl_close($ch);
    return json_decode($res, true) ?: ['error' => 'invalid response', 'raw' => $res];
}

/** Data in the DB was passed through htmlspecialchars (sanitize), so decode it to avoid showing &amp; */
function notify_clean(string $text): string {
    return trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function sendWhatsApp(string $to, string $text): array {
    $to  = preg_replace('/\D/', '', $to);               // digits only, no + or spaces
    $url = 'https://graph.facebook.com/' . WA_API_VERSION . '/' . WA_PHONE_ID . '/messages';
    $auth = ['Authorization: Bearer ' . WA_TOKEN];

    if (WA_TEMPLATE !== '') {
        // Newlines are not allowed in template variables, so replace them with " | "
        $flat = trim(preg_replace('/\s*\R\s*/u', ' | ', $text));
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => WA_TEMPLATE,
                'language' => ['code' => WA_TEMPLATE_LANG],
                'components' => [[
                    'type' => 'body',
                    'parameters' => [['type' => 'text', 'text' => mb_substr($flat, 0, 900)]],
                ]],
            ],
        ];
    } else {
        // Plain text only works within 24h after the person messaged the number
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'text',
            'text' => ['body' => mb_substr($text, 0, 3500)],
        ];
    }
    return notify_http_post_json($url, $auth, $payload);
}

function sendViber(string $receiverId, string $text): array {
    return notify_http_post_json(
        'https://chatapi.viber.com/pa/send_message',
        ['X-Viber-Auth-Token: ' . VIBER_TOKEN],
        [
            'receiver'        => $receiverId,
            'min_api_version' => 1,
            'sender'          => ['name' => VIBER_SENDER],
            'type'            => 'text',
            'text'            => mb_substr($text, 0, 7000),
        ]
    );
}

function notify_ensure_tables(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS notification_recipients (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        whatsapp_number VARCHAR(20) DEFAULT NULL,
        viber_id VARCHAR(100) DEFAULT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_viber (viber_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS notification_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        channel VARCHAR(20),
        recipient VARCHAR(120),
        ok TINYINT(1),
        response TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function notify_log(PDO $pdo, string $channel, string $recipient, bool $ok, array $response): void {
    try {
        $pdo->prepare('INSERT INTO notification_log (channel, recipient, ok, response) VALUES (?,?,?,?)')
            ->execute([$channel, $recipient, $ok ? 1 : 0, mb_substr(json_encode($response, JSON_UNESCAPED_UNICODE), 0, 2000)]);
    } catch (Throwable $e) { /* ignore */ }
}

/** Send the message to all active recipients (WhatsApp and/or Viber). */
function notifyAll(string $text): void {
    if (!WA_ENABLED && !VIBER_ENABLED) return;
    try {
        $pdo = pdo();
        notify_ensure_tables($pdo);
        $rows = $pdo->query('SELECT name, whatsapp_number, viber_id FROM notification_recipients WHERE active = 1')->fetchAll();
        foreach ($rows as $r) {
            if (WA_ENABLED && !empty($r['whatsapp_number'])) {
                $res = sendWhatsApp($r['whatsapp_number'], $text);
                notify_log($pdo, 'whatsapp', $r['name'], isset($res['messages']), $res);
            }
            if (VIBER_ENABLED && !empty($r['viber_id'])) {
                $res = sendViber($r['viber_id'], $text);
                notify_log($pdo, 'viber', $r['name'], ($res['status'] ?? -1) === 0, $res);
            }
        }
    } catch (Throwable $e) {
        error_log('notifyAll failed: ' . $e->getMessage());
    }
}

/** Helper for form events (accountability / transmittal / asset return). */
function notifyEvent(string $title, array $fields): void {
    $lines = ["📌 " . $title];
    foreach ($fields as $label => $value) {
        $value = notify_clean((string)$value);
        if ($value !== '') $lines[] = "$label: $value";
    }
    $lines[] = date('Y-m-d H:i');
    notifyAll(implode("\n", $lines));
}
