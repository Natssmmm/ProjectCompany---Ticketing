<?php
// check_assets.php -- daily alert for maintenance and warranty.
// Task Scheduler:  C:\xampp\php\php.exe C:\xampp\htdocs\<folder>\check_assets.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/config.php';   // includes notify.php

$pdo = pdo();
$rows = $pdo->query("
    SELECT asset_id, assigned_employee, maintenance_due, warranty_expiration
    FROM assets
    WHERE status = 'Active'
      AND (maintenance_due <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
        OR warranty_expiration <= DATE_ADD(CURDATE(), INTERVAL 30 DAY))
    ORDER BY LEAST(COALESCE(maintenance_due,'9999-12-31'), COALESCE(warranty_expiration,'9999-12-31'))
")->fetchAll();

if (!$rows) { echo "No items due.\n"; exit; }

$today = date('Y-m-d');
$lines = ["⚠️ IT Assets due/overdue (" . count($rows) . ")"];
foreach (array_slice($rows, 0, 12) as $r) {
    $bits = [];
    if ($r['maintenance_due'] && $r['maintenance_due'] <= date('Y-m-d', strtotime('+7 days'))) {
        $bits[] = 'maint ' . $r['maintenance_due'] . ($r['maintenance_due'] < $today ? ' (OVERDUE)' : '');
    }
    if ($r['warranty_expiration'] && $r['warranty_expiration'] <= date('Y-m-d', strtotime('+30 days'))) {
        $bits[] = 'warranty ' . $r['warranty_expiration'];
    }
    $lines[] = '• ' . $r['asset_id'] . ' (' . ($r['assigned_employee'] ?: 'Unassigned') . ') – ' . implode(', ', $bits);
}
if (count($rows) > 12) $lines[] = '…and ' . (count($rows) - 12) . ' more. See the dashboard.';

notifyAll(implode("\n", $lines));
echo "Alert sent for " . count($rows) . " asset(s).\n";
