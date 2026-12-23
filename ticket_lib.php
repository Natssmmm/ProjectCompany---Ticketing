<?php
/** ticket_lib.php -- data layer for ticketing / maintenance complaints. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ui.php';

const TICKET_STATUSES   = ['Open', 'In Progress', 'On Hold', 'Resolved', 'Closed'];
const TICKET_PRIORITIES = ['Low', 'Medium', 'High', 'Critical'];
const TICKET_CATEGORIES = ['Hardware', 'Software', 'Network / Internet', 'Printer / Scanner', 'Account / Access', 'Electrical / UPS', 'Other'];
const TICKET_CHANNELS   = ['Walk-in', 'Phone', 'Email', 'Viber', 'WhatsApp', 'Chat / Messenger'];
const TICKET_COMPANIES  = ['CMI', 'HBP', 'BCP', 'SPM', 'JFS', 'JDS', 'PC', 'HPC', 'GC', 'BBAKE', 'JCD', 'LKL'];
const TICKET_DEPARTMENTS = ['IT DEPARTMENT', 'HR DEPARTMENT', 'SALES DEPARTMENT', 'MARKETING DEPARTMENT', 'PURCHASING DEPARTMENT', 'ACCOUNTING DEPARTMENT'];

function tk_db(): PDO {
    $pdo = pdo();
    tk_schema($pdo);
    return $pdo;
}

function tk_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS tickets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_no VARCHAR(20) NOT NULL UNIQUE,
        title VARCHAR(200) NOT NULL,
        description TEXT NULL,
        category VARCHAR(40) NOT NULL DEFAULT 'Other',
        priority VARCHAR(20) NOT NULL DEFAULT 'Medium',
        status VARCHAR(20) NOT NULL DEFAULT 'Open',
        channel VARCHAR(30) NULL,
        requester_name VARCHAR(150) NOT NULL,
        requester_position VARCHAR(150) NULL,
        requester_department VARCHAR(150) NULL,
        requester_company VARCHAR(100) NULL,
        requester_contact VARCHAR(100) NULL,
        asset_row_id INT UNSIGNED NULL,
        asset_label VARCHAR(200) NULL,
        assigned_to VARCHAR(120) NULL,
        created_by VARCHAR(120) NOT NULL,
        resolution TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        resolved_at DATETIME NULL,
        KEY idx_status (status), KEY idx_requester (requester_name), KEY idx_created (created_at), KEY idx_assigned (assigned_to)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ticket_updates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL,
        author VARCHAR(120) NOT NULL,
        kind VARCHAR(20) NOT NULL DEFAULT 'note',
        old_status VARCHAR(20) NULL,
        new_status VARCHAR(20) NULL,
        note TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_ticket (ticket_id),
        CONSTRAINT fk_ticket_updates FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function tk_log(PDO $pdo, int $ticketId, string $author, string $kind, ?string $old, ?string $new, ?string $note): void {
    $pdo->prepare('INSERT INTO ticket_updates (ticket_id, author, kind, old_status, new_status, note) VALUES (?,?,?,?,?,?)')
        ->execute([$ticketId, $author, $kind, $old, $new, $note]);
}

/** username => display name (for IT staff). */
function tk_user_names(): array {
    static $map = null;
    if ($map !== null) return $map;
    $map = [];
    try {
        auth_schema();
        $rows = get_db()->query("SELECT username, full_name FROM users WHERE role IN ('super_it','it_staff')")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $map[$r['username']] = trim((string)$r['full_name']) !== '' ? $r['full_name'] : $r['username'];
        }
    } catch (Throwable $e) {}
    return $map;
}
function tk_name(?string $username): string {
    if ($username === null || $username === '') return '—';
    return tk_user_names()[$username] ?? $username;
}
/** Active IT users who can be assigned. username => name */
function tk_assignable(): array {
    $out = [];
    try {
        auth_schema();
        $rows = get_db()->query("SELECT username, full_name FROM users WHERE active = 1 AND role IN ('super_it','it_staff') ORDER BY COALESCE(NULLIF(full_name,''), username)")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) $out[$r['username']] = trim((string)$r['full_name']) !== '' ? $r['full_name'] : $r['username'];
    } catch (Throwable $e) {}
    return $out;
}

function tk_asset_options(): array {
    try {
        return tk_db()->query("SELECT id, asset_id, asset_tag, assigned_employee, department, category, model, status FROM assets ORDER BY asset_id")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

function tk_notify(string $title, array $fields): void {
    if (function_exists('notifyEvent')) {
        notifyEvent($title, $fields);
    }
}

/**
 * @param array $d  title, description, category, priority, channel, requester_*, asset_row_id, assigned_to, mark_in_repair
 * @return array{id:int,ticket_no:string}
 */
function tk_create(array $d, string $author): array {
    $pdo = tk_db();
    $title = trim((string)($d['title'] ?? ''));
    $requester = trim((string)($d['requester_name'] ?? ''));
    if ($title === '' || $requester === '') {
        throw new InvalidArgumentException('Title and reporter name are required.');
    }
    $category = in_array($d['category'] ?? '', TICKET_CATEGORIES, true) ? $d['category'] : 'Other';
    $priority = in_array($d['priority'] ?? '', TICKET_PRIORITIES, true) ? $d['priority'] : 'Medium';
    $channel  = in_array($d['channel'] ?? '', TICKET_CHANNELS, true) ? $d['channel'] : null;
    $assigned = trim((string)($d['assigned_to'] ?? ''));
    if ($assigned !== '' && !isset(tk_assignable()[$assigned])) $assigned = '';

    $assetId = (int)($d['asset_row_id'] ?? 0);
    $assetLabel = null;
    $assetRow = null;
    if ($assetId > 0) {
        $st = $pdo->prepare('SELECT id, asset_id, asset_tag, status FROM assets WHERE id = ?');
        $st->execute([$assetId]);
        $assetRow = $st->fetch(PDO::FETCH_ASSOC);
        if ($assetRow) {
            $assetLabel = $assetRow['asset_id'] . ($assetRow['asset_tag'] && $assetRow['asset_tag'] !== $assetRow['asset_id'] ? ' / ' . $assetRow['asset_tag'] : '');
        } else {
            $assetId = 0;
        }
    }

    $prefix = 'TKT-' . date('Ym') . '-';
    for ($try = 0; $try < 6; $try++) {
        $st = $pdo->prepare('SELECT ticket_no FROM tickets WHERE ticket_no LIKE ? ORDER BY ticket_no DESC LIMIT 1');
        $st->execute([$prefix . '%']);
        $last = $st->fetchColumn();
        $no = $prefix . sprintf('%04d', $last ? ((int)substr($last, strlen($prefix)) + 1) : 1);
        try {
            $pdo->prepare('INSERT INTO tickets
                (ticket_no, title, description, category, priority, status, channel, requester_name, requester_position,
                 requester_department, requester_company, requester_contact, asset_row_id, asset_label, assigned_to, created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $no, mb_substr($title, 0, 200), trim((string)($d['description'] ?? '')), $category, $priority, 'Open', $channel,
                    mb_substr($requester, 0, 150), trim((string)($d['requester_position'] ?? '')) ?: null,
                    trim((string)($d['requester_department'] ?? '')) ?: null, trim((string)($d['requester_company'] ?? '')) ?: null,
                    trim((string)($d['requester_contact'] ?? '')) ?: null,
                    $assetId ?: null, $assetLabel, $assigned ?: null, $author,
                ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') continue;   // ticket_no already taken, retry
            throw $e;
        }
        $id = (int)$pdo->lastInsertId();
        tk_log($pdo, $id, $author, 'created', null, 'Open', 'Ticket created');
        if ($assigned !== '') tk_log($pdo, $id, $author, 'assign', null, null, 'Assigned to ' . tk_name($assigned));

        if ($assetRow && !empty($d['mark_in_repair']) && !in_array(strtoupper($assetRow['status']), ['IN REPAIR', 'DAMAGED'], true)) {
            $pdo->prepare("UPDATE assets SET status = 'In Repair', last_seen = NOW() WHERE id = ?")->execute([$assetId]);
            tk_log($pdo, $id, $author, 'asset', null, null, "Asset {$assetLabel} marked In Repair (shown in the Maintenance list)");
        }
        tk_notify("New Ticket $no", [
            'Priority' => $priority, 'Category' => $category, 'Title' => $title,
            'Reported by' => $requester, 'Asset' => (string)$assetLabel, 'Assigned' => $assigned ? tk_name($assigned) : 'Unassigned',
        ]);
        return ['id' => $id, 'ticket_no' => $no];
    }
    throw new RuntimeException('Could not generate a ticket number. Please try again.');
}

function tk_get(int $id): ?array {
    $st = tk_db()->prepare('SELECT * FROM tickets WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function tk_timeline(int $id): array {
    $st = tk_db()->prepare('SELECT * FROM ticket_updates WHERE ticket_id = ? ORDER BY created_at DESC, id DESC');
    $st->execute([$id]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Isang update: status / assignment / note / resolution.
 * @throws InvalidArgumentException when something is missing
 */
function tk_apply_update(int $id, string $author, ?string $newStatus, ?string $assignTo, string $note, string $resolution, bool $restoreAsset): void {
    $pdo = tk_db();
    $t = tk_get($id);
    if (!$t) throw new InvalidArgumentException('Ticket not found.');
    $note = trim($note);
    $resolution = trim($resolution);

    $sets = [];
    $params = [];
    $statusChanged = $newStatus !== null && $newStatus !== '' && $newStatus !== $t['status'];
    if ($statusChanged) {
        if (!in_array($newStatus, TICKET_STATUSES, true)) throw new InvalidArgumentException('Invalid status.');
        $closing = in_array($newStatus, ['Resolved', 'Closed'], true);
        if ($closing && $resolution === '' && trim((string)$t['resolution']) === '') {
            throw new InvalidArgumentException('Write the Resolution (the fix applied) before setting Resolved or Closed.');
        }
        $sets[] = 'status = ?';
        $params[] = $newStatus;
        $sets[] = $closing ? 'resolved_at = COALESCE(resolved_at, NOW())' : 'resolved_at = NULL';
    }
    if ($resolution !== '' && $resolution !== (string)$t['resolution']) {
        $sets[] = 'resolution = ?';
        $params[] = $resolution;
    }
    $assignChanged = false;
    if ($assignTo !== null && $assignTo !== (string)($t['assigned_to'] ?? '')) {
        if ($assignTo !== '' && !isset(tk_assignable()[$assignTo])) throw new InvalidArgumentException('Invalid IT staff.');
        $sets[] = 'assigned_to = ?';
        $params[] = $assignTo === '' ? null : $assignTo;
        $assignChanged = true;
    }

    $pdo->beginTransaction();
    try {
        if ($sets) {
            $params[] = $id;
            $pdo->prepare('UPDATE tickets SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
        }
        if ($statusChanged) {
            tk_log($pdo, $id, $author, 'status', $t['status'], $newStatus, $note !== '' ? $note : null);
        }
        if ($assignChanged) {
            tk_log($pdo, $id, $author, 'assign', null, null, $assignTo === '' ? 'Unassigned' : 'Assigned to ' . tk_name($assignTo));
        }
        if (!$statusChanged && $note !== '') {
            tk_log($pdo, $id, $author, 'note', null, null, $note);
        }
        if ($statusChanged && $restoreAsset && !empty($t['asset_row_id']) && in_array($newStatus, ['Resolved', 'Closed'], true)) {
            $n = $pdo->prepare("UPDATE assets SET status = 'Active', last_seen = NOW() WHERE id = ? AND UPPER(status) IN ('IN REPAIR','DAMAGED')");
            $n->execute([(int)$t['asset_row_id']]);
            if ($n->rowCount() > 0) tk_log($pdo, $id, $author, 'asset', null, null, "Asset {$t['asset_label']} restored to Active");
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    if ($statusChanged) {
        tk_notify("Ticket {$t['ticket_no']}: {$t['status']} → $newStatus", [
            'Title' => $t['title'], 'Reported by' => $t['requester_name'], 'By' => tk_name($author), 'Note' => $note,
        ]);
    }
}

function tk_counts(): array {
    $out = array_fill_keys(TICKET_STATUSES, 0);
    foreach (tk_db()->query('SELECT status, COUNT(*) c FROM tickets GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[$r['status']] = (int)$r['c'];
    }
    return $out;
}

function tk_like(string $s): string {
    return '%' . addcslashes($s, '%_\\') . '%';
}

/** @return array{0:array,1:int} [rows, total] */
function tk_search(array $f, int $page = 1, int $per = 15): array {
    $pdo = tk_db();
    $w = [];
    $p = [];
    $q = trim((string)($f['q'] ?? ''));
    if ($q !== '') {
        $w[] = '(ticket_no LIKE ? OR title LIKE ? OR requester_name LIKE ? OR asset_label LIKE ? OR description LIKE ? OR requester_department LIKE ?)';
        $like = tk_like($q);
        array_push($p, $like, $like, $like, $like, $like, $like);
    }
    $status = (string)($f['status'] ?? '');
    if ($status === 'active') {
        $w[] = "status NOT IN ('Resolved','Closed')";
    } elseif (in_array($status, TICKET_STATUSES, true)) {
        $w[] = 'status = ?';
        $p[] = $status;
    }
    if (in_array($f['priority'] ?? '', TICKET_PRIORITIES, true)) { $w[] = 'priority = ?'; $p[] = $f['priority']; }
    if (in_array($f['category'] ?? '', TICKET_CATEGORIES, true)) { $w[] = 'category = ?'; $p[] = $f['category']; }
    $as = (string)($f['assigned'] ?? '');
    if ($as === '__none') { $w[] = 'assigned_to IS NULL'; }
    elseif ($as !== '') { $w[] = 'assigned_to = ?'; $p[] = $as; }
    if (!empty($f['company'])) { $w[] = 'requester_company = ?'; $p[] = $f['company']; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($f['from'] ?? ''))) { $w[] = 'created_at >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($f['to'] ?? ''))) { $w[] = 'created_at <= ?'; $p[] = $f['to'] . ' 23:59:59'; }
    $where = $w ? ('WHERE ' . implode(' AND ', $w)) : '';

    $st = $pdo->prepare("SELECT COUNT(*) FROM tickets $where");
    $st->execute($p);
    $total = (int)$st->fetchColumn();

    $page = max(1, $page);
    $off = ($page - 1) * $per;
    $st = $pdo->prepare("SELECT * FROM tickets $where
        ORDER BY (status IN ('Resolved','Closed')) ASC, created_at DESC, id DESC
        LIMIT " . (int)$per . ' OFFSET ' . (int)$off);
    $st->execute($p);
    return [$st->fetchAll(PDO::FETCH_ASSOC), $total];
}

function tk_age(array $t): string {
    $end = $t['resolved_at'] ?: date('Y-m-d H:i:s');
    $secs = max(0, strtotime($end) - strtotime($t['created_at']));
    if ($secs < 3600) return max(1, (int)floor($secs / 60)) . ' min';
    if ($secs < 86400) return (int)floor($secs / 3600) . ' hr';
    return (int)floor($secs / 86400) . ' day' . ((int)floor($secs / 86400) === 1 ? '' : 's');
}
