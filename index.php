<?php
require_once __DIR__ . '/company_list.php';
require_once 'config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/i18n.php';

if (empty($_SESSION['portal_user']) || $_SESSION['portal_user'] !== 'IT') {
    header('Location: landing_page.php');
    exit;
}

/**
 * After a POST, return the user to the section they were on (sent as the hidden
 * field return_section). Without this, every save sent them back to the dashboard.
 */
function portal_return_url(): string {
    $sec = (string)($_POST['return_section'] ?? '');
    return preg_match('/^[a-z0-9-]{1,40}$/', $sec) ? 'index.php?section=' . $sec : 'index.php';
}

function getStatusSlug(string $status): string {
    $normalized = strtolower(trim($status));
    $map = [
        'waiting for request letter' => 'waiting',
        'for approval' => 'approval',
        'for approval (boss)' => 'approval',
        'purchasing' => 'purchasing',
        'waiting for cheque' => 'cheque_waiting',
        'cheque (for release)' => 'cheque_release',
        'cheque' => 'cheque_release',
        'for pick up' => 'pickup',
        'processed' => 'processed',
        'done' => 'done',
        'returned' => 'inactive',
        'turned over' => 'active',
    ];
    return $map[$normalized] ?? 'default';
}

function status_badge(string $status): string {
    $slug = getStatusSlug($status);
    $label = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
    return "<span class=\"status-pill status-{$slug}\">{$label}</span>";
}

function status_rank(string $status): int {
  $slug = getStatusSlug($status);
  $order = [
    'waiting' => 0,
    'approval' => 1,
    'purchasing' => 2,
    'cheque_waiting' => 3,
    'cheque_release' => 4,
    'pickup' => 5,
    'processed' => 6,
    'done' => 7,
    'active' => 8,
    'inactive' => 8,
    'default' => 0
  ];
  return $order[$slug] ?? 0;
}

if (empty($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
    $_SESSION['username'] = 'IT';
}

$pdo = get_db();
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS asset_turnovers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        request_id INT NOT NULL,
        scope VARCHAR(64),
        recipient_name VARCHAR(255),
        recipient_company VARCHAR(255),
        remarks TEXT,
        document_path TEXT,
        created_by INT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Exception $e) {
    // ignore if table creation fails under restricted DB privileges
}

// Handle POST requests for creating/updating
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'create_request') {
        $employee_name = trim($_POST['employee_name'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $company = trim($_POST['company'] ?? '');
        $asset_type = trim($_POST['asset_type'] ?? '');
        $request_date = trim($_POST['request_date'] ?? '');

        if ($employee_name && $department && $company && $asset_type && $request_date) {
          $request_image = save_upload('request_image');

          // If the request image was provided at creation, promote immediately to For Approval
          $initial_status = !empty($request_image) ? 'For Approval' : 'Waiting for request letter';

          $pdo = get_db();
          $request_code = generate_request_code($pdo, $request_date);
          $stmt = $pdo->prepare("
            INSERT INTO requests (
              request_code, employee_name, department, company, asset_type, request_date,
              request_image, status, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
          ");
          $stmt->execute([
            $request_code,
            $employee_name,
            $department,
            $company,
            $asset_type,
            $request_date,
            $request_image,
            $initial_status,
            $_SESSION['user_id']
          ]);
            flash('success', 'Asset request saved successfully.');
        } else {
            flash('error', 'Please fill in all required fields.');
        }
        header('Location: ' . portal_return_url());
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] === 'upload_request_image') {
        $request_id = intval($_POST['request_id'] ?? 0);

        if ($request_id > 0) {
            $pdo = get_db();
            $stmt = $pdo->prepare("SELECT status, request_image FROM requests WHERE id = ? AND created_by = ?");
            $stmt->execute([$request_id, $_SESSION['user_id']]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                flash('error', 'Request not found.');
            } elseif (in_array($existing['status'], ['Processed', 'Done'], true)) {
                flash('error', 'Cannot upload request image for a processed request.');
            } elseif (!empty($existing['request_image'])) {
                flash('error', 'Request image already exists and cannot be changed.');
            } else {
                $request_image = save_upload('request_image');

                if ($request_image) {
                    $stmt = $pdo->prepare("UPDATE requests SET request_image = ? WHERE id = ? AND created_by = ? AND (request_image IS NULL OR request_image = '')");
                    $stmt->execute([$request_image, $request_id, $_SESSION['user_id']]);

                    if ($stmt->rowCount() > 0) {
                    // promote status to For Approval when request letter is attached
                    $updateStatus = $pdo->prepare("UPDATE requests SET status = ? WHERE id = ? AND created_by = ?");
                    $updateStatus->execute(['For Approval', $request_id, $_SESSION['user_id']]);

                    flash('success', 'Request image uploaded successfully and status set to For Approval.');
                    } else {
                        flash('error', 'Request image could not be saved.');
                    }
                } else {
                    flash('error', 'Upload failed. Please select a valid image.');
                }
            }
        } else {
            flash('error', 'No request selected for request image upload.');
        }

        header('Location: ' . portal_return_url());
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] === 'upload_approval_image') {
        $request_id = intval($_POST['request_id'] ?? 0);

        if ($request_id > 0) {
            $pdo = get_db();
            $stmt = $pdo->prepare("SELECT status, boss_approval_image FROM requests WHERE id = ? AND created_by = ?");
            $stmt->execute([$request_id, $_SESSION['user_id']]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                flash('error', 'Request not found.');
            } elseif (in_array($existing['status'], ['Processed', 'Done'], true)) {
                flash('error', 'Cannot upload approval image for a processed request.');
            } elseif (!empty($existing['boss_approval_image'])) {
                flash('error', 'Approval image already exists and cannot be changed.');
            } else {
                $boss_approval_image = save_upload('boss_approval_image');

                if ($boss_approval_image) {
                    $stmt = $pdo->prepare("UPDATE requests SET boss_approval_image = ? WHERE id = ? AND created_by = ? AND (boss_approval_image IS NULL OR boss_approval_image = '')");
                    $stmt->execute([$boss_approval_image, $request_id, $_SESSION['user_id']]);

                    if ($stmt->rowCount() > 0) {
                    // promote status to Purchasing when boss approval image is attached
                    $updateStatus = $pdo->prepare("UPDATE requests SET status = ? WHERE id = ? AND created_by = ?");
                    $updateStatus->execute(['Purchasing', $request_id, $_SESSION['user_id']]);

                    flash('success', 'Approval image uploaded successfully and status set to Purchasing (For PO).');
                    } else {
                        flash('error', 'Approval image could not be saved.');
                    }
                } else {
                    flash('error', 'Upload failed. Please select a valid image.');
                }
            }
        } else {
            flash('error', 'No request selected for approval image upload.');
        }

        header('Location: ' . portal_return_url());
        exit;
    } elseif (isset($_POST['action']) && $_POST['action'] === 'update_status') {
      $request_id = intval($_POST['request_id'] ?? 0);
      $new_status = trim($_POST['status'] ?? 'Waiting for request letter');
      $processed_date = null;

      if ($request_id) {
        $pdo = get_db();
        // fetch existing status and approval image for validation
        $check = $pdo->prepare("SELECT status, boss_approval_image FROM requests WHERE id = ? AND created_by = ? LIMIT 1");
        $check->execute([$request_id, $_SESSION['user_id']]);
        $existing = $check->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
          flash('error', 'Request not found.');
          header('Location: ' . portal_return_url());
          exit;
        }

        $current_status = $existing['status'] ?? 'Waiting for request letter';
        $current_rank = status_rank($current_status);
        $new_rank = status_rank($new_status);
        $hasApprovalImage = !empty($existing['boss_approval_image']);
        $hasRequestImage = !empty($existing['request_image']);

        // Prevent manual status updates from the main portal while Purchasing or Waiting for cheque
        if (in_array($current_status, ['Purchasing', 'Purchasing (For PO)', 'Waiting for cheque'], true)) {
          flash('error', 'Status updates for Purchasing and Waiting for cheque must be handled through the Purchasing or Accounting pages.');
          header('Location: ' . portal_return_url());
          exit;
        }

        // Do not allow advancing beyond Waiting for request letter without a request letter image,
        // but only if the request has not already passed that stage.
        if ($current_rank <= status_rank('Waiting for request letter') && $new_rank > status_rank('Waiting for request letter') && !$hasRequestImage) {
          flash('error', 'Request letter is required before advancing the request status.');
          header('Location: ' . portal_return_url());
          exit;
        }

        // Do not allow advancing to Purchasing or beyond without approval image,
        // but only if the request has not already reached Purchasing.
        if ($current_rank < status_rank('Purchasing') && $new_rank >= status_rank('Purchasing') && !$hasApprovalImage) {
          flash('error', 'Approval image is required before advancing to Purchasing or any later stage.');
          header('Location: ' . portal_return_url());
          exit;
        }

        // Prevent downgrading status (no backwards transitions)
        if ($new_rank < $current_rank) {
          flash('error', 'Cannot change status to an earlier workflow state.');
          header('Location: ' . portal_return_url());
          exit;
        }

        if (in_array($new_status, ['Processed', 'Done'], true)) {
          $processed_date = date('Y-m-d');
        }

        $stmt = $pdo->prepare("UPDATE requests SET status = ?, processed_date = ? WHERE id = ? AND created_by = ?");
        $stmt->execute([$new_status, $processed_date, $request_id, $_SESSION['user_id']]);

        $refreshStmt = $pdo->prepare('SELECT * FROM requests WHERE id = ? AND created_by = ? LIMIT 1');
        $refreshStmt->execute([$request_id, $_SESSION['user_id']]);
        $updatedRequest = $refreshStmt->fetch(PDO::FETCH_ASSOC);
        if ($updatedRequest) {
            sync_processed_request_to_monitoring($pdo, $updatedRequest);
        }

        flash('success', 'Status updated successfully.');
      }
      header('Location: ' . portal_return_url());
      exit;
        } elseif (isset($_POST['action']) && $_POST['action'] === 'fetch_request') {
          $request_id = intval($_POST['request_id'] ?? 0);
          $response = ['success' => false, 'row' => null];
          if ($request_id) {
            $pdo = get_db();
            $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND created_by = ?");
            $stmt->execute([$request_id, $_SESSION['user_id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
              if (strtolower(trim($row['status'])) === 'turned over') {
                $turnoverStmt = $pdo->prepare("SELECT * FROM asset_turnovers WHERE request_id = ? AND created_by = ? ORDER BY id DESC LIMIT 1");
                $turnoverStmt->execute([$request_id, $_SESSION['user_id']]);
                $turnoverRow = $turnoverStmt->fetch(PDO::FETCH_ASSOC);
                if ($turnoverRow) {
                  $row['recipient_name'] = $turnoverRow['recipient_name'] ?? '';
                  $row['recipient_company'] = $turnoverRow['recipient_company'] ?? '';
                  $row['transfer_remarks'] = $turnoverRow['remarks'] ?? '';
                }
              }
              $response['success'] = true;
              $response['row'] = $row;
            }
          }
          header('Content-Type: application/json');
          echo json_encode($response);
          exit;
        } elseif (isset($_POST['action']) && $_POST['action'] === 'fetch_accountability') {
          $request_id = intval($_POST['request_id'] ?? 0);
          $response = ['success' => false, 'row' => null];
          if ($request_id) {
            $pdo = get_db();
            $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND created_by = ?");
            $stmt->execute([$request_id, $_SESSION['user_id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
              // only allow accountability for processed requests
              if (!in_array(($row['status'] ?? ''), ['Processed', 'Done'], true)) {
                // not processed: return no accountability
                $response['success'] = false;
                $response['row'] = $row;
              } else {
                // attempt to fetch separate accountability record
                $acctStmt = $pdo->prepare("SELECT * FROM accountability WHERE request_id = ? AND created_by = ? LIMIT 1");
                $acctStmt->execute([$request_id, $_SESSION['user_id']]);
                $acctRow = $acctStmt->fetch(PDO::FETCH_ASSOC);
                if ($acctRow) {
                  $acct = [
                    'specs' => $acctRow['specs'],
                    'serial_number' => $acctRow['serial_number'],
                    'brand' => $acctRow['brand'],
                    'model' => $acctRow['model'],
                    'monitor' => $acctRow['monitor'],
                    'mouse' => $acctRow['mouse'],
                    'keyboard' => $acctRow['keyboard'],
                    'others' => json_decode($acctRow['others'] ?? '[]', true) ?: []
                  ];
                  // Merge any richer JSON stored on the request row (if present)
                  if (!empty($row['accountability'])) {
                    $decoded = json_decode($row['accountability'], true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                      $acct = array_merge($acct, $decoded);
                    }
                  }
                  $row['accountability'] = json_encode($acct);
                } elseif (!empty($row['accountability'])) {
                  $decoded = json_decode($row['accountability'], true);
                  if (json_last_error() === JSON_ERROR_NONE) {
                    $row['accountability'] = json_encode($decoded);
                  }
                }
                $response['success'] = true;
                $response['row'] = $row;
              }
            }
          }
          header('Content-Type: application/json');
          echo json_encode($response);
          exit;
        } elseif (isset($_POST['action']) && $_POST['action'] === 'save_accountability') {
          $request_id = intval($_POST['request_id'] ?? 0);
          $required_fields = ['specs', 'serial_number', 'brand', 'model', 'monitor', 'mouse', 'keyboard', 'remarks'];
          foreach ($required_fields as $field_name) {
            if (trim($_POST[$field_name] ?? '') === '') {
              flash('error', 'Please complete all accountability fields before saving.');
              header('Location: ' . portal_return_url());
              exit;
            }
          }
          $others_list = array_values((array)($_POST['others'] ?? []));
          $accountability = [
            'specs' => trim($_POST['specs'] ?? ''),
            'serial_number' => trim($_POST['serial_number'] ?? ''),
            'brand' => trim($_POST['brand'] ?? ''),
            'model' => trim($_POST['model'] ?? ''),
            'monitor' => trim($_POST['monitor'] ?? ''),
            'mouse' => trim($_POST['mouse'] ?? ''),
            'keyboard' => trim($_POST['keyboard'] ?? ''),
            'others' => $others_list,
            'remarks' => trim($_POST['remarks'] ?? '')
          ];
          if ($request_id) {
            $pdo = get_db();
            // fetch request and ensure it belongs to user and is Processed
            $reqStmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND created_by = ? LIMIT 1");
            $reqStmt->execute([$request_id, $_SESSION['user_id']]);
            $reqRow = $reqStmt->fetch(PDO::FETCH_ASSOC);
            if (!$reqRow) {
              flash('error', 'Request not found or access denied.');
              header('Location: ' . portal_return_url());
              exit;
            }
            if (!in_array(($reqRow['status'] ?? ''), ['Processed', 'Done'], true)) {
              flash('error', 'Accountability can only be saved for requests with status "Processed" or "Done".');
              header('Location: ' . portal_return_url());
              exit;
            }

            // insert or update into accountability table including request snapshot fields
            try {
              $stmt = $pdo->prepare("SELECT id FROM accountability WHERE request_id = ? AND created_by = ? LIMIT 1");
              $stmt->execute([$request_id, $_SESSION['user_id']]);
              $existingId = $stmt->fetchColumn();

              $others_json = json_encode($accountability['others']);

              if ($existingId) {
                $up = $pdo->prepare("UPDATE accountability SET
                  employee_name = ?, department = ?, company = ?, asset_type = ?, request_date = ?, processed_date = ?,
                  specs = ?, serial_number = ?, brand = ?, model = ?, monitor = ?, mouse = ?, keyboard = ?, others = ?, created_at = CURRENT_TIMESTAMP
                  WHERE id = ?");
                $up->execute([
                  $reqRow['employee_name'],
                  $reqRow['department'],
                  $reqRow['company'],
                  $reqRow['asset_type'],
                  $reqRow['request_date'],
                  $reqRow['processed_date'],
                  $accountability['specs'],
                  $accountability['serial_number'],
                  $accountability['brand'],
                  $accountability['model'],
                  $accountability['monitor'],
                  $accountability['mouse'],
                  $accountability['keyboard'],
                  $others_json,
                  $existingId
                ]);
              } else {
                $ins = $pdo->prepare("INSERT INTO accountability
                  (request_id, employee_name, department, company, asset_type, request_date, processed_date, specs, serial_number, brand, model, monitor, mouse, keyboard, others, created_by)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->execute([
                  $request_id,
                  $reqRow['employee_name'],
                  $reqRow['department'],
                  $reqRow['company'],
                  $reqRow['asset_type'],
                  $reqRow['request_date'],
                  $reqRow['processed_date'],
                  $accountability['specs'],
                  $accountability['serial_number'],
                  $accountability['brand'],
                  $accountability['model'],
                  $accountability['monitor'],
                  $accountability['mouse'],
                  $accountability['keyboard'],
                  $others_json,
                  $_SESSION['user_id']
                ]);
              }

              $jsonAccountability = json_encode($accountability);
              $updateReq = $pdo->prepare("UPDATE requests SET accountability = ? WHERE id = ? AND created_by = ?");
              $updateReq->execute([$jsonAccountability, $request_id, $_SESSION['user_id']]);

              $reqRow = $pdo->prepare('SELECT * FROM requests WHERE id = ? AND created_by = ? LIMIT 1');
              $reqRow->execute([$request_id, $_SESSION['user_id']]);
              $refreshedRequest = $reqRow->fetch(PDO::FETCH_ASSOC);
              if ($refreshedRequest) {
                  sync_processed_request_to_monitoring($pdo, $refreshedRequest, $accountability);
              }

              flash('success', 'Accountability information saved.');
              header('Location: index.php?section=accountability-list');
              exit;
            } catch (Exception $e) {
              flash('error', 'Failed to save accountability: ' . $e->getMessage());
              header('Location: ' . portal_return_url());
              exit;
            }
          } else {
            flash('error', 'Invalid request selected.');
            header('Location: ' . portal_return_url());
            exit;
          }
        } elseif (isset($_POST['action']) && $_POST['action'] === 'save_transfer') {
          $request_id = intval($_POST['request_id'] ?? 0);
          $transfer_action = trim($_POST['transfer_action'] ?? '');
          $transfer_scope = trim($_POST['transfer_scope'] ?? 'asset_only');
          $recipient_name = trim($_POST['recipient_name'] ?? '');
          $recipient_company = trim($_POST['recipient_company'] ?? '');
          $return_destination = trim($_POST['return_destination'] ?? 'Storage');
          $return_type = trim($_POST['return_type'] ?? '');
          $asset_condition = trim($_POST['asset_condition'] ?? '');
          $return_reasons = isset($_POST['return_reasons']) && is_array($_POST['return_reasons']) ? array_filter(array_map('trim', $_POST['return_reasons'])) : [];
          $return_reason_other = trim($_POST['return_reason_other'] ?? '');
          $notes = trim($_POST['notes'] ?? '');

          // handle uploaded documents (if any)
          $return_doc = '';
          $turnover_doc = '';
          try {
            $return_doc = save_upload('return_document');
          } catch (Exception $e) {
            // ignore upload errors here; validation below will handle
            $return_doc = '';
          }
          try {
            $turnover_doc = save_upload('turnover_document');
          } catch (Exception $e) {
            $turnover_doc = '';
          }

          if ($request_id && in_array($transfer_action, ['return', 'turnover'], true)) {
            $pdo = get_db();
            $reqStmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND created_by = ? LIMIT 1");
            $reqStmt->execute([$request_id, $_SESSION['user_id']]);
            $reqRow = $reqStmt->fetch(PDO::FETCH_ASSOC);
            if (!$reqRow) {
              flash('error', 'Request not found or access denied.');
              header('Location: ' . portal_return_url());
              exit;
            }

            $currentAccountability = [];
            if (!empty($reqRow['accountability'])) {
              $decoded = json_decode($reqRow['accountability'], true);
              if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $currentAccountability = $decoded;
              }
            }

            if (!isset($currentAccountability['transfers']) || !is_array($currentAccountability['transfers'])) {
              $currentAccountability['transfers'] = [];
            }

            if ($transfer_action === 'return') {
              if (!$return_type) {
                flash('error', 'Return type is required for asset returns.');
                header('Location: ' . portal_return_url());
                exit;
              }
              if (empty($return_reasons)) {
                flash('error', 'Please select at least one return reason.');
                header('Location: ' . portal_return_url());
                exit;
              }
            }

            $transferRecord = [
              'action' => $transfer_action,
              'scope' => $transfer_scope,
              'recipient_name' => $recipient_name,
              'recipient_company' => $recipient_company,
              'return_destination' => $return_destination,
              'return_type' => $return_type,
              'asset_condition' => $asset_condition,
              'return_reasons' => array_values($return_reasons),
              'return_reason_other' => $return_reason_other,
              'remarks' => $notes,
              'document' => $transfer_action === 'return' ? $return_doc : $turnover_doc,
              'note' => $notes,
              'created_at' => date('Y-m-d H:i:s')
            ];
            $currentAccountability['transfers'][] = $transferRecord;

            // ensure separate tables exist for returns and turnovers
            try {
              $pdo->exec("CREATE TABLE IF NOT EXISTS asset_returns (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_id INT NOT NULL,
                scope VARCHAR(64),
                return_type VARCHAR(64),
                asset_condition VARCHAR(64),
                return_reasons TEXT,
                return_reason_other TEXT,
                return_destination VARCHAR(255),
                remarks TEXT,
                document_path TEXT,
                created_by INT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

              $pdo->exec("ALTER TABLE asset_returns 
                ADD COLUMN IF NOT EXISTS return_type VARCHAR(64),
                ADD COLUMN IF NOT EXISTS asset_condition VARCHAR(64),
                ADD COLUMN IF NOT EXISTS return_reasons TEXT,
                ADD COLUMN IF NOT EXISTS return_reason_other TEXT;");

              $pdo->exec("CREATE TABLE IF NOT EXISTS asset_turnovers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_id INT NOT NULL,
                scope VARCHAR(64),
                recipient_name VARCHAR(255),
                recipient_company VARCHAR(255),
                remarks TEXT,
                document_path TEXT,
                created_by INT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
              ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
            } catch (Exception $e) {
              // table creation failed; continue but warn
            }

            // persist to separated tables as well
            try {
              if ($transfer_action === 'return') {
                $ins = $pdo->prepare("INSERT INTO asset_returns (request_id, scope, return_type, asset_condition, return_reasons, return_reason_other, return_destination, remarks, document_path, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->execute([
                  $request_id,
                  $transfer_scope,
                  $return_type,
                  $asset_condition,
                  json_encode(array_values($return_reasons)),
                  $return_reason_other,
                  $return_destination,
                  $notes,
                  $return_doc,
                  $_SESSION['user_id']
                ]);
              } elseif ($transfer_action === 'turnover') {
                $ins = $pdo->prepare("INSERT INTO asset_turnovers (request_id, scope, recipient_name, recipient_company, remarks, document_path, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $ins->execute([$request_id, $transfer_scope, $recipient_name, $recipient_company, $notes, $turnover_doc, $_SESSION['user_id']]);
              }
            } catch (Exception $e) {
              // ignore insert errors but keep going to update accountability JSON
            }

            $accountabilityJson = json_encode($currentAccountability);
            $updateStmt = $pdo->prepare("UPDATE requests SET accountability = ?, status = ? WHERE id = ? AND created_by = ?");
            $newStatus = $transfer_action === 'return' ? 'Returned' : 'Turned Over';
            $updateStmt->execute([$accountabilityJson, $newStatus, $request_id, $_SESSION['user_id']]);

            flash('success', 'Transfer activity recorded successfully.');
            header('Location: ' . portal_return_url());
            exit;
          }

          flash('error', 'Invalid transfer action.');
          header('Location: ' . portal_return_url());
          exit;
        } elseif (isset($_POST['action']) && $_POST['action'] === 'logout') {
          session_destroy();
          header('Location: landing_page.php');
          exit;
        }
}

// Fetch requests and metrics
$pdo = get_db();

// Normalize older status labels to new workflow categories.
$pdo->exec("UPDATE requests SET status = 'For Approval' WHERE status IN ('For approval', 'For approval (boss)')");
$pdo->exec("UPDATE requests SET status = 'Processed' WHERE status IN ('Done')");
$pdo->exec("UPDATE requests SET status = 'Cheque (For Release)' WHERE status IN ('Cheque', 'Accounting')");

$processed_company = trim($_GET['processed_company'] ?? 'all');
$processed_department = trim($_GET['processed_department'] ?? 'all');
$processed_asset_type = trim($_GET['processed_asset_type'] ?? 'all');

$companies_stmt = $pdo->query("SELECT DISTINCT company FROM requests ORDER BY company ASC");
$companies = $companies_stmt->fetchAll(PDO::FETCH_COLUMN);

$departments_stmt = $pdo->query("SELECT DISTINCT department FROM requests ORDER BY department ASC");
$departments = $departments_stmt->fetchAll(PDO::FETCH_COLUMN);

$asset_types_stmt = $pdo->query("SELECT DISTINCT asset_type FROM requests ORDER BY asset_type ASC");
$asset_types = $asset_types_stmt->fetchAll(PDO::FETCH_COLUMN);

$stmt = $pdo->prepare("SELECT * FROM requests WHERE created_by = ? AND status NOT IN ('Processed', 'Done', 'Returned', 'Turned Over') ORDER BY id DESC");
$stmt->execute([$_SESSION['user_id']]);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

$processed_query = "SELECT * FROM requests WHERE created_by = ? AND status IN ('Processed', 'Done', 'Returned', 'Turned Over')";
$processed_params = [$_SESSION['user_id']];

if ($processed_company !== '' && $processed_company !== 'all') {
    $processed_query .= " AND company = ?";
    $processed_params[] = $processed_company;
}
if ($processed_department !== '' && $processed_department !== 'all') {
    $processed_query .= " AND department = ?";
    $processed_params[] = $processed_department;
}
if ($processed_asset_type !== '' && $processed_asset_type !== 'all') {
    $processed_query .= " AND asset_type = ?";
    $processed_params[] = $processed_asset_type;
}
$processed_query .= " ORDER BY id DESC";
$stmt = $pdo->prepare($processed_query);
$stmt->execute($processed_params);
$processed_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Split accountabilities into active (not returned/turned over) and returned sets
$active_stmt = $pdo->prepare("SELECT a.*, r.status AS request_status, r.accountability AS request_accountability FROM accountability a JOIN requests r ON a.request_id = r.id WHERE a.created_by = ? AND r.status NOT IN ('Returned','Turned Over') ORDER BY a.id DESC");
$active_stmt->execute([$_SESSION['user_id']]);
$active_accountabilities = $active_stmt->fetchAll(PDO::FETCH_ASSOC);

$returned_stmt = $pdo->prepare("SELECT a.*, r.status AS request_status, r.accountability AS request_accountability FROM accountability a JOIN requests r ON a.request_id = r.id WHERE a.created_by = ? AND r.status = 'Returned' ORDER BY a.id DESC");
$returned_stmt->execute([$_SESSION['user_id']]);
$returned_accountabilities = $returned_stmt->fetchAll(PDO::FETCH_ASSOC);

$turnover_stmt = $pdo->prepare("SELECT t.*, r.status AS request_status, r.asset_type, r.company AS request_company, r.department AS request_department, r.employee_name AS employee_name, r.employee_name AS previous_owner, r.accountability AS request_accountability, a.specs, a.serial_number, a.brand, a.model, a.monitor, a.mouse, a.keyboard
    FROM asset_turnovers t
    JOIN requests r ON t.request_id = r.id
    LEFT JOIN accountability a ON a.request_id = r.id
    WHERE t.created_by = ? AND r.status = 'Turned Over'
    ORDER BY t.id DESC");
$turnover_stmt->execute([$_SESSION['user_id']]);
$turnover_records = $turnover_stmt->fetchAll(PDO::FETCH_ASSOC);

$today = date('Y-m-d');
$week_start = date('Y-m-d', strtotime('monday this week'));
$month_start = date('Y-01-d', strtotime('first day of this month'));
$year_start = date('Y-01-01');

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND request_date = ?");
$stmt->execute([$_SESSION['user_id'], $today]);
$today_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND request_date >= ?");
$stmt->execute([$_SESSION['user_id'], $week_start]);
$week_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND request_date >= ?");
$stmt->execute([$_SESSION['user_id'], $month_start]);
$month_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND request_date >= ?");
$stmt->execute([$_SESSION['user_id'], $year_start]);
$year_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND status IN ('Waiting for request letter')");
$stmt->execute([$_SESSION['user_id']]);
$waiting_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND status IN ('For approval', 'For Approval', 'For approval (boss)')");
$stmt->execute([$_SESSION['user_id']]);
$approval_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND status IN ('Purchasing')");
$stmt->execute([$_SESSION['user_id']]);
$purchasing_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND status IN ('Waiting for cheque')");
$stmt->execute([$_SESSION['user_id']]);
$waiting_cheque_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND status IN ('Cheque (For Release)', 'Cheque')");
$stmt->execute([$_SESSION['user_id']]);
$cheque_release_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND status IN ('For pick up')");
$stmt->execute([$_SESSION['user_id']]);
$pickup_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS count FROM requests WHERE created_by = ? AND status IN ('Processed', 'Done', 'Returned', 'Turned Over')");
$stmt->execute([$_SESSION['user_id']]);
$processed_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

$success_message = get_flash('success');
$error_message = get_flash('error');
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>IT Asset Request Portal</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
    
    <style>
      :root {
        --bg-main: #0b0f19;
        --bg-sidebar: #030712;
        --panel-card: rgba(17, 24, 39, 0.7);
        --text-main: #f9fafb;
        --text-muted: #9ca3af;
        --accent: #34b35a;
        --accent-gradient: linear-gradient(135deg, #34b35a 0%, #218838 100%);
        --border: rgba(255, 255, 255, 0.08);
      }

      body {
        font-family: 'Inter', sans-serif;
        background-color: var(--bg-main);
        color: var(--text-main);
        min-height: 100vh;
        margin: 0;
        overflow-x: hidden;
      }

      body::-webkit-scrollbar {
        width: 10px;
        height: 10px;
      }

      body::-webkit-scrollbar-track {
        background: rgba(255, 255, 255, 0.03);
      }

      body::-webkit-scrollbar-thumb {
        background: rgba(33, 136, 56, 0.28);
        border-radius: 999px;
        border: 2px solid rgba(15, 23, 42, 0.96);
      }

      body::-webkit-scrollbar-thumb:hover {
        background: rgba(33, 136, 56, 0.55);
      }

      .workspace-card.visible::-webkit-scrollbar,
      .modal-content::-webkit-scrollbar,
      .table-responsive::-webkit-scrollbar {
        width: 18px;
      }

      .workspace-card.visible::-webkit-scrollbar-track,
      .modal-content::-webkit-scrollbar-track,
      .table-responsive::-webkit-scrollbar-track {
        background: rgba(33, 136, 56, 0.1);
      }

      .workspace-card.visible::-webkit-scrollbar-thumb,
      .modal-content::-webkit-scrollbar-thumb,
      .table-responsive::-webkit-scrollbar-thumb {
        background: rgba(33, 136, 56, 1);
        border-radius: 8px;
        border: none;
      }

      .workspace-card.visible::-webkit-scrollbar-thumb:hover,
      .modal-content::-webkit-scrollbar-thumb:hover,
      .table-responsive::-webkit-scrollbar-thumb:hover {
        background: rgba(33, 136, 56, 0.85);
      }

      * {
        scrollbar-width: thin;
        scrollbar-color: rgba(33, 136, 56, 0.35) rgba(15, 23, 42, 0.4);
      }

      .app-container {
        display: flex;
        min-height: 100vh;
        width: 100vw;
      }

       .sidebar-navigation {
        width: 280px;
        min-width: 280px;
        background-color: var(--bg-sidebar);
        border-right: 1px solid var(--border);
        display: flex;
        flex-direction: column;
        padding: 30px 20px;
        position: fixed;
        height: 100vh;
        top: 0;
        left: 0;
        z-index: 1000;
        transition: width 0.24s ease, padding 0.24s ease;
      }

      .main-workspace {
        flex: 1;
        margin-left: 280px;
        padding: 40px 50px;
        min-width: 0;
      }

      .brand-box {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 16px;
        border: 1px solid var(--border);
        border-radius: 18px;
        background: rgba(255,255,255,0.08);
        margin-bottom: 26px;
      }

      .header-user { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; font-weight: 700; }
      .header-user-sep { color: var(--text-muted); }
      .header-theme { padding: 8px 14px; border-radius: 999px; border: 1px solid var(--border); background: rgba(15, 33, 68, 0.6); color: inherit; font: inherit; font-weight: 700; font-size: 0.85rem; cursor: pointer; }
      .sidebar-logout { margin-top: 18px; }
      .sidebar-logout button { width: 100%; padding: 12px; border-radius: 12px; border: 1px solid rgba(248, 113, 113, 0.4); background: none; color: #f87171; font-weight: 700; cursor: pointer; font-family: inherit; }
      .sidebar-burger { background: rgba(255,255,255,0.10); border: 1px solid rgba(33,136,56,0.28); border-radius: 10px; padding: 8px 12px; color: #176b2c; cursor: pointer; font-size: 1.1rem; display:flex; align-items:center; justify-content:center; width:44px; height:44px; margin:0; flex:0 0 auto; }
      [data-theme="dark"] .sidebar-burger { color:#f4fff7; border-color: rgba(255,255,255,0.24); }
      .header-logout { background: none; border: 0; padding: 0; color: #f87171; font-weight: 700; cursor: pointer; font-family: inherit; font-size: inherit; }
      .header-logout:hover { text-decoration: underline; }

      .brand-avatar {
        width: 40px;
        height: 40px;
        background: linear-gradient(135deg, #2ea44f 0%, #218838 100%);
        border-radius: 12px;
        display: grid;
        place-items: center;
        font-weight: 800;
        color: #fff;
        box-shadow: 0 4px 12px rgba(33, 136, 56, 0.28);
        cursor: pointer;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
      }


      .sidebar-navigation.collapsed {
        width: 80px;
        min-width: 80px;
        padding: 30px 12px;
        background-color: var(--bg-main);
        border-right: none;
        box-shadow: none;
      }

      .sidebar-navigation.collapsed .brand-box {
        flex-direction: column;
        align-items: center;
        border-bottom: none;
        margin-bottom: 20px;
      }

      .sidebar-navigation.collapsed .brand-title,
      .sidebar-navigation.collapsed .nav-menu,
      .sidebar-navigation.collapsed .user-profile-footer {
        display: none;
      }

      .sidebar-navigation.collapsed + .main-workspace,
      .app-container.sidebar-collapsed .main-workspace {
        margin-left: 80px;
      }


      .brand-title h4 { font-size: 1.15rem; margin: 0; font-weight: 700; color: #fff; }
      .brand-title p { font-size: 0.75rem; margin: 0; color: var(--text-muted); }

      .nav-menu {
        display: flex;
        flex-direction: column;
        gap: 8px;
        margin-bottom: 40px;
      }

      .nav-item-btn {
        background: transparent;
        border: none;
        color: #9ca3af;
        text-align: left;
        padding: 14px 16px;
        border-radius: 10px;
        cursor: pointer;
        font-size: 0.95rem;
        transition: all 0.2s;
        font-weight: 500;
      }

      .nav-item-btn:hover {
        background: linear-gradient(135deg, #e0f2fe 0%, #ede9fe 100%);
        color: #0f172a;
      }

      .nav-item-btn.active-tab {
        background: rgba(33, 136, 56, 0.15);
        color: var(--accent);
        border-left: 3px solid var(--accent);
      }

      .nav-item-btn.active-tab:hover {
        background: linear-gradient(135deg, #e0f2fe 0%, #ede9fe 100%);
        color: #0f172a;
        border-left: 3px solid transparent;
      }

      .user-profile-footer {
        margin-top: auto;
        padding-top: 20px;
        border-top: 1px solid var(--border);
      }

      .top-hero-banner {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 40px;
        gap: 20px;
      }

      .top-hero-banner h1 {
        font-size: 2rem;
        font-weight: 800;
        margin-bottom: 8px;
        color: #f8fafc;
        text-shadow: 0 0 12px rgba(33, 136, 56, 0.25);
        letter-spacing: 0.02em;
      }

      .top-hero-banner p {
        color: #cbd5e1;
        margin: 0;
        font-size: 0.98rem;
        line-height: 1.6;
        text-shadow: 0 0 6px rgba(33, 136, 56, 0.12);
      }

      .status-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
        padding: 0.55rem 1rem;
        border-radius: 999px;
        font-size: 0.78rem;
        font-weight: 800;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.22);
        border: 1px solid transparent;
        transition: transform 180ms ease, box-shadow 180ms ease;
        white-space: nowrap;
      }
      .status-pill.waiting {
        background: linear-gradient(135deg, rgba(251, 191, 36, 0.16), rgba(251, 113, 133, 0.18));
        border-color: rgba(251, 191, 36, 0.34);
        color: #111827;
      }
      .status-pill.approval {
        background: linear-gradient(135deg, rgba(33, 136, 56, 0.18), rgba(129, 140, 248, 0.18));
        border-color: rgba(33, 136, 56, 0.32);
        color: #f3fbf5;
      }
      .status-pill.purchasing {
        background: linear-gradient(135deg, rgba(249, 115, 22, 0.18), rgba(245, 158, 11, 0.18));
        border-color: rgba(249, 115, 22, 0.32);
        color: #111827;
      }
      .status-pill.cheque {
        background: linear-gradient(135deg, rgba(16, 185, 129, 0.18), rgba(20, 184, 166, 0.18));
        border-color: rgba(16, 185, 129, 0.32);
        color: #111827;
      }
      .status-pill.pickup {
        background: linear-gradient(135deg, rgba(168, 85, 247, 0.18), rgba(244, 114, 182, 0.18));
        border-color: rgba(168, 85, 247, 0.32);
        color: #f8f8ff;
      }
      .status-pill.processed,
      .status-pill.done {
        background: linear-gradient(135deg, rgba(52, 211, 153, 0.22), rgba(16, 185, 129, 0.22));
        border-color: rgba(52, 211, 153, 0.32);
        color: #111827;
      }
      .status-pill.active {
        background: linear-gradient(135deg, rgba(33, 136, 56, 0.22), rgba(59, 130, 246, 0.22));
        border-color: rgba(59, 130, 246, 0.32);
        color: #f3fbf5;
      }
      .status-pill.inactive {
        background: linear-gradient(135deg, rgba(107, 114, 128, 0.18), rgba(55, 65, 81, 0.18));
        border-color: rgba(148, 163, 184, 0.32);
        color: #e2e8f0;
      }
      .status-pill.default {
        background: rgba(148, 163, 184, 0.16);
        border-color: rgba(148, 163, 184, 0.28);
        color: #cbd5e1;
      }
      .info-value.status-pill {
        text-transform: none;
        letter-spacing: 0;
        padding: 0.45rem 0.8rem;
      }

      .alert-banner {
        background: #218838;
        color: #fff;
        padding: 12px 16px;
        border-radius: 8px;
        margin-bottom: 20px;
        font-size: 0.9rem;
      }

      .alert-banner.error {
        background: rgba(239, 68, 68, 0.15);
        border: 1px solid rgba(239, 68, 68, 0.3);
        color: #fca5a5;
      }

      .alert-banner.success {
        background: rgba(16, 185, 129, 0.15);
        border: 1px solid rgba(16, 185, 129, 0.3);
        color: #a7f3d0;
      }

      .workspace-card {
        background: rgba(12, 18, 34, 1);
        border: 1px solid rgba(33, 136, 56, 0.16);
        border-radius: 22px;
        padding: 34px;
        margin-bottom: 30px;
        display: none;
        box-shadow: 0 28px 90px rgba(0, 0, 0, 0.32);
        backdrop-filter: blur(14px);
        position: relative;
        overflow: hidden;
      }

      .workspace-card.visible {
        display: block;
      }

      .workspace-card h3 {
        position: relative;
        z-index: 1;
        font-weight: 700;
        font-size: 1.6rem;
        color: #dff1e4;
        letter-spacing: 0.02em;
        text-shadow: 0 0 18px rgba(33, 136, 56, 0.22);
      }

      .workspace-card .text-muted,
      .workspace-card p.text-muted {
        color: #cbd5e1 !important;
      }

      .metrics-row {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
        gap: 18px;
        margin-bottom: 30px;
      }

      .metric-box {
        position: relative;
        background: rgba(7, 12, 23, 0.85);
        border: 1px solid rgba(33, 136, 56, 0.18);
        border-radius: 20px;
        padding: 26px 24px;
        text-align: center;
        transition: transform 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
        box-shadow: inset 0 0 0 1px rgba(33, 136, 56, 0.04);
        overflow: hidden;
        z-index: 0;
      }

      .metric-box span {
        position: relative;
        z-index: 1;
        display: block;
        color: #9ca3af;
        font-size: 0.79rem;
        margin-bottom: 12px;
        letter-spacing: 0.12em;
        text-transform: uppercase;
      }

      .metric-box strong {
        position: relative;
        z-index: 1;
        display: block;
        font-size: 2.3rem;
        color: #f2d57a;
        text-shadow: 0 0 18px rgba(33, 136, 56, 0.28);
        letter-spacing: 0.05em;
      }

      .visual-spike-container {
        background: rgba(7, 12, 23, 0.78);
        border: 1px solid rgba(33, 136, 56, 0.18);
        border-radius: 20px;
        padding: 30px;
        box-shadow: inset 0 0 0 1px rgba(33, 136, 56, 0.03);
      }

      .spike-graph-frame {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        height: 170px;
        gap: 18px;
      }

      .spike-bar-column {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 10px;
      }

      .spike-bar {
        width: 42px;
        background: linear-gradient(180deg, #f2d57a 0%, #218838 100%);
        border-radius: 12px 12px 0 0;
        min-height: 10px;
        transition: height 0.5s ease;
        box-shadow: 0 0 16px rgba(33, 136, 56, 0.35);
      }

      .spike-label {
        font-size: 0.8rem;
        color: var(--text-muted);
      }

      .form-label {
        font-weight: 600;
        font-size: 0.88rem;
        color: #cbd5e1;
      }

      .form-control, .form-select {
        background-color: #111827 !important;
        border: 1px solid var(--border) !important;
        color: #fff !important;
        border-radius: 8px !important;
        padding: 10px 14px !important;
      }

      .form-control:focus, .form-select:focus {
        background-color: #1a1f2e !important;
        border-color: var(--accent) !important;
        outline: none;
        box-shadow: 0 0 0 3px rgba(33, 136, 56, 0.1) !important;
        color: #fff !important;
      }

      .btn-primary {
        background: var(--accent-gradient);
        border: none;
      }

      .btn-primary:hover {
        background: linear-gradient(135deg, #218838 0%, #818cf8 100%);
      }

      .upload-card {
        position: relative;
        background: rgba(15, 23, 42, 0.95);
        border: 1px dashed rgba(33, 136, 56, 0.45);
        border-radius: 14px;
        padding: 8px 12px;
        transition: all 0.18s ease;
        cursor: pointer;
        min-height: auto;
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: stretch;
      }

      .upload-card.selected {
        border-style: solid;
      }

      .upload-card.selected .upload-card-content {
        display: none;
      }

      .upload-card-preview {
        margin-top: 12px;
      }

      .upload-card-content {
        display: flex;
        align-items: center;
        gap: 10px;
      }

      .upload-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        background: rgba(33, 136, 56, 0.10);
        display: grid;
        place-items: center;
        color: #f2d57a;
        font-size: 1.05rem;
      }

      .upload-card strong {
        display: block;
        font-size: 0.98rem;
        color: #f8fafc;
      }

      .upload-hint {
        color: var(--text-muted);
        font-size: 0.88rem;
        margin-top: 4px;
      }

      .upload-input {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        opacity: 0;
        cursor: pointer;
      }

      .upload-preview {
        margin-top: 12px;
        padding: 0;
        border-radius: 16px;
        background: transparent;
        color: var(--text-muted);
        font-size: 0.85rem;
      }

      .upload-card-preview {
        position: relative;
      }

      .upload-preview-placeholder {
        padding: 12px 8px;
        border-radius: 12px;
        background: rgba(255, 255, 255, 0.03);
        color: var(--text-muted);
        text-align: center;
        font-size: 0.85rem;
      }

      .upload-preview-image {
        position: relative;
        width: auto;
        max-width: 160px; /* slimmer inline preview */
        height: auto;
        border-radius: 10px;
        overflow: hidden;
        background: #0f172a;
        display: block;
        box-shadow: 0 6px 12px rgba(0, 0, 0, 0.14);
        padding: 4px;
        margin: 0 auto; /* center inside the upload card */
      }

      .upload-preview-image img {
        width: auto;
        height: auto;
        max-width: 100%;
        max-height: 200px; /* reduce inline preview height */
        object-fit: contain;
        object-position: center;
        display: block;
      }

      /* Image modal styles for full preview */
      .image-modal-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0,0,0,0.75);
        z-index: 3000;
        justify-content: center;
        align-items: center;
        padding: 20px;
      }

      .image-modal-overlay.visible {
        display: flex;
      }

      .image-modal-content {
        position: relative;
        max-width: 90vw;
        max-height: 90vh;
        display: flex;
        align-items: center;
        justify-content: center;
      }

      .image-modal-content img {
        max-width: 100%;
        max-height: 100%;
        object-fit: contain;
        border-radius: 8px;
        box-shadow: 0 20px 60px rgba(0,0,0,0.6);
      }

      .image-modal-close {
        position: absolute;
        top: -10px;
        right: -10px;
        z-index: 10;
        background: rgba(0,0,0,0.6);
        color: #fff;
        border: none;
        width: 40px;
        height: 40px;
        border-radius: 50%;
        font-size: 1.25rem;
        cursor: pointer;
      }

      .upload-preview-close {
        position: absolute;
        top: 14px;
        right: 14px;
        width: 36px;
        height: 36px;
        border-radius: 50%;
        border: 1px solid rgba(255, 255, 255, 0.15);
        background: rgba(15, 23, 42, 0.9);
        color: #fff;
        display: grid;
        place-items: center;
        font-size: 1.05rem;
        cursor: pointer;
        transition: transform 0.2s ease, background 0.2s ease;
      }

      .upload-preview-close:hover {
        transform: scale(1.05);
        background: rgba(33, 136, 56, 0.95);
      }

      .upload-preview-meta {
        margin-top: 12px;
        color: var(--text-muted);
        font-size: 0.9rem;
        text-align: center;
      }

      .others-dropdown { position: relative; width: 100%; }
      .others-panel {
        position: absolute;
        left: 0;
        right: 0;
        top: calc(100% + 4px);
        z-index: 30;
        max-height: 260px;
        overflow: auto;
        border: 1px solid var(--border);
        border-radius: 8px;
      }
      @media (max-width: 680px) {
        .others-panel { position: static; max-height: 220px; }
      }

      .table-responsive {
        border-radius: 28px;
        overflow-y: auto;
        overflow-x: hidden;
        background: rgba(10, 14, 25, 1);
        border: 1px solid rgba(33, 136, 56, 0.18);
        box-shadow: inset 0 0 0 1px rgba(33, 136, 56, 0.12), 0 18px 50px rgba(0, 0, 0, 0.18);
        height: 600px;
        max-height: 600px;
        scrollbar-width: none;
        -ms-overflow-style: none;
      }

      .table-responsive::-webkit-scrollbar {
        display: none;
      }

      .dashboard-table-card {
        border-radius: 28px;
        background: rgba(7, 12, 23, 1);
        border: 1px solid rgba(33, 136, 56, 0.22);
        box-shadow: inset 0 0 0 1px rgba(33, 136, 56, 0.08), 0 24px 70px rgba(33, 136, 56, 0.12);
        padding: 0;
        position: relative;
        z-index: 1;
      }

      .dashboard-table-card table {
        margin: 0;
      }

      .dashboard-table-card .table-dark thead {
        background: rgba(7, 12, 23, 1) !important;
        display: table-header-group;
      }

      .dashboard-table-card .table-dark thead th {
        background: rgba(7, 12, 23, 1) !important;
        color: #dff1e4;
        border-bottom: 1px solid rgba(96, 165, 250, 0.28);
        letter-spacing: 0.08em;
        text-transform: uppercase;
        position: sticky;
        top: 0;
        z-index: 100;
        padding: 18px 16px;
      }

      .dashboard-table-card .table-dark thead th:first-child {
        background: rgba(7, 12, 23, 1) !important;
        padding-left: 36px;
      }

      .dashboard-table-card .table-dark thead th:last-child {
        background: rgba(7, 12, 23, 1) !important;
        padding-right: 36px;
      }

      .dashboard-table-card .table-dark tbody tr {
        background: rgba(10, 14, 25, 0.88);
        transition: transform 0.22s ease, box-shadow 0.22s ease, background 0.22s ease;
      }

      .dashboard-table-card .table-dark tbody tr:first-child td {
        padding-top: 20px;
      }

      .dashboard-table-card .table-dark tbody tr:last-child td {
        padding-bottom: 20px;
      }

      .dashboard-table-card .table-dark td {
        padding: 18px 16px;
      }

      .dashboard-table-card .table-dark tbody td:first-child {
        padding-left: 36px;
      }

      .dashboard-table-card .table-dark tbody td:last-child {
        padding-right: 36px;
      }

      .dashboard-table-card .table-dark td.compact-details {
        min-width: 260px;
        max-width: 360px;
      }

      .dashboard-table-card .table-dark td.compact-details .text-muted {
        color: rgba(209, 213, 219, 0.85);
      }

      .table-dark {
        --bs-table-color: var(--text-main);
        --bs-table-border-color: rgba(33, 136, 56, 0.18);
        --bs-table-hover-bg: rgba(33, 136, 56, 0.14);
      }

      .table-dark th {
        background: rgba(7, 12, 23, 1) !important;
        color: #dff1e4;
        border-bottom: 1px solid rgba(96, 165, 250, 0.25);
        text-transform: uppercase;
        letter-spacing: 0.08em;
        font-weight: 700;
        position: sticky;
        top: 0;
        z-index: 100;
      }

      .table-dark td,
      .table-dark th {
        border-color: rgba(33, 136, 56, 0.12);
      }

      .table-dark tbody tr {
        background: rgba(10, 14, 25, 0.88);
        transition: background 0.22s ease, transform 0.22s ease;
      }

      .table-dark thead th {
        vertical-align: middle;
        text-align: center;
      }

      .table-dark tbody td {
        vertical-align: middle;
      }

      .table-dark tbody td:nth-child(3) {
        text-align: center;
      }

      .table-dark tbody td:nth-child(3) form {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 0.8rem;
      }

      .table-dark .btn {
        min-width: 110px;
      }

      .table-dark .btn-outline-light {
        color: #e2e8f0;
        background: rgba(255, 255, 255, 0.06);
        border-color: rgba(33, 136, 56, 0.24);
        box-shadow: inset 0 0 0 1px rgba(33, 136, 56, 0.08);
        transition: all 0.2s ease;
      }

      .view-btn {
        background: var(--accent);
        border: none;
        box-shadow: 0 12px 30px rgba(33, 136, 56, 0.16);
      }

      /* Modal Styles */
      .modal-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.8);
        z-index: 2000;
        justify-content: center;
        align-items: center;
        padding: 20px;
      }

      .modal-overlay.visible {
        display: flex;
      }

      .modal-content {
        background: linear-gradient(180deg, rgba(12, 16, 28, 0.98), rgba(9, 13, 22, 0.99));
        border: 1px solid rgba(33, 136, 56, 0.2);
        border-radius: 20px;
        max-width: 720px;
        max-height: 90vh;
        overflow-y: auto;
        width: 100%;
        box-shadow: 0 28px 80px rgba(0, 0, 0, 0.4);
      }

      .modal-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 25px;
        border-bottom: 1px solid var(--border);
        background: rgba(17, 24, 39, 0.5);
      }

      .modal-header h3 {
        font-size: 1.4rem;
        font-weight: 700;
        color: var(--text-main);
      }

      .modal-close-btn {
        background: none;
        border: none;
        color: var(--text-muted);
        font-size: 2rem;
        cursor: pointer;
        line-height: 1;
        padding: 0;
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: color 0.2s;
      }

      .modal-close-btn:hover {
        color: var(--accent);
      }

      .modal-body {
        padding: 25px;
      }


      .profile-section {
        margin-bottom: 30px;
      }

      .profile-section:last-child {
        margin-bottom: 0;
      }

      .section-title {
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--accent);
        margin-bottom: 15px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
      }

      .info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 15px;
      }

      .info-item {
        background: rgba(17, 24, 39, 0.5);
        padding: 12px 15px;
        border-radius: 8px;
        border: 1px solid var(--border);
      }

      .info-label {
        display: block;
        font-size: 0.8rem;
        color: var(--text-muted);
        font-weight: 600;
        margin-bottom: 5px;
        text-transform: uppercase;
        letter-spacing: 0.3px;
      }

      .info-value {
        display: block;
        font-size: 0.95rem;
        color: var(--text-main);
        font-weight: 500;
      }

      .documents-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 15px;
      }

      .doc-item {
        background: rgba(17, 24, 39, 0.5);
        padding: 15px;
        border-radius: 8px;
        border: 1px solid var(--border);
      }

      .doc-label {
        display: block;
        font-size: 0.8rem;
        color: var(--text-muted);
        font-weight: 600;
        margin-bottom: 10px;
        text-transform: uppercase;
        letter-spacing: 0.3px;
      }

      .doc-item a {
        color: var(--accent);
        text-decoration: none;
        display: flex;
        align-items: center;
        gap: 8px;
        font-weight: 500;
      }

      .doc-item a:hover {
        text-decoration: underline;
      }

      .image-preview-btn {
        background: none;
        border: none;
        padding: 0;
        cursor: pointer;
        color: var(--accent);
        text-decoration: none;
        font-weight: 500;
      }

      .image-preview-btn:hover {
        text-decoration: underline;
      }

      .image-modal-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.9);
        z-index: 3000;
        justify-content: center;
        align-items: center;
        padding: 20px;
      }

      .image-modal-overlay.visible {
        display: flex;
      }

      .image-modal-content {
        position: relative;
        max-width: 95vw;
        max-height: 95vh;
        display: flex;
        justify-content: center;
        align-items: center;
      }

      .image-modal-content img {
        max-width: 100%;
        max-height: 95vh;
        object-fit: contain;
        border-radius: 12px;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
      }

      .image-modal-close {
        position: absolute;
        top: 12px;
        right: 12px;
        background: rgba(0, 0, 0, 0.7);
        color: white;
        border: none;
        border-radius: 50%;
        width: 40px;
        height: 40px;
        font-size: 1.3rem;
        cursor: pointer;
      }

      @media (max-width: 768px) {
        .main-workspace {
          margin-left: 0;
          padding: 20px;
        }

        .sidebar-navigation {
          width: 100%;
          height: auto;
          position: static;
          flex-direction: row;
          flex-wrap: wrap;
        }

        .app-container {
          flex-direction: column;
        }

        .top-hero-banner {
          flex-direction: column;
        }
      }

      @media print {
        html, body {
          background: #fff !important;
          color: #111827 !important;
        }

        .app-container,
        .main-workspace,
        .workspace-card,
        .table-responsive {
          margin: 0 !important;
          padding: 0 !important;
          width: 100% !important;
          background: transparent !important;
          box-shadow: none !important;
        }

        .sidebar-navigation,
        .top-hero-banner,
        .alert-banner,
        .modal-overlay,
        .nav-menu,
        .brand-box,
        .user-profile-footer,
        button,
        form,
        .metric-box:hover,
        .metric-box::before,
        .workspace-card::before,
        .visual-spike-container {
          display: none !important;
        }

        .main-workspace {
          margin-left: 0 !important;
        }

        .workspace-card {
          display: block !important;
          border-radius: 0 !important;
          border: none !important;
          padding: 0 !important;
        }

        .workspace-card h3 {
          color: #111827 !important;
          text-shadow: none !important;
          font-size: 1.5rem !important;
          margin-bottom: 0.25rem !important;
        }

        .workspace-card p.text-muted {
          color: #475569 !important;
          margin-bottom: 1rem !important;
        }

        .metrics-row,
        .metric-box,
        .visual-spike-container {
          display: none !important;
        }

        .print-audit-only {
          display: block !important;
        }

        .metric-box span {
          color: #475569 !important;
          font-size: 0.75rem !important;
          margin-bottom: 6px !important;
          letter-spacing: 0.1em !important;
          text-transform: uppercase !important;
        }

        .metric-box strong {
          color: #111827 !important;
          text-shadow: none !important;
          font-size: 1.75rem !important;
        }

        .table-responsive {
          border: none !important;
          background: transparent !important;
        }

        .table,
        .table th,
        .table td {
          background: #fff !important;
          color: #111827 !important;
          border: 1px solid #cbd5e1 !important;
        }

        .table {
          width: 100% !important;
          border-collapse: collapse !important;
        }

        .table th {
          background: #e5e7eb !important;
          color: #111827 !important;
          font-weight: 700 !important;
          text-transform: uppercase !important;
          letter-spacing: 0.05em !important;
        }

        .table td,
        .table th {
          padding: 10px !important;
        }

        .table td {
          vertical-align: top !important;
        }

        .page-break {
          page-break-after: always !important;
        }

          color: #000 !important;
          font-size: 1rem !important;
          line-height: 1.5 !important;
          text-align: center !important;
          width: 90% !important;
          margin: 0 auto 16px auto !important;
        }

        .print-preview-table,
        .print-preview-table th,
        .print-preview-table td {
          background: #fff !important;
          color: #000 !important;
          border-color: #000 !important;
        }

        .print-preview-table th {
          background: #f3f4f6 !important;
          color: #000 !important;
        }

        .print-preview-table {
          width: 90% !important;
          margin: 0 auto 0 auto !important;
        }

        .print-preview-actions,
        .modal-close-btn {
          display: none !important;
        }

        .modal-header {
          border: none !important;
          background: transparent !important;
          padding: 0 0 8px 0 !important;
        }

        .modal-header h3 {
          color: #000 !important;
          margin: 0 0 8px 0 !important;
          font-size: 1.4rem !important;
        }

        @page {
          margin: 12mm !important;
        }
      }

      .print-audit-only {
        display: none;
      }

      .print-audit-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
      }

      .print-audit-table th,
      .print-audit-table td {
        border: 1px solid #d1d5db;
        padding: 10px 12px;
        text-align: left;
        font-size: 0.92rem;
      }

      .print-audit-table th {
        background: #f8fafc;
        color: #111827;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
      }
      /* ===== Light theme (toggle at the bottom-right corner) ===== */
      [data-theme="light"] {
        color-scheme: light;
        --bg-main: #f4f8fc;
        --bg-sidebar: #ffffff;
        --panel-card: #ffffff;
        --text-main: #1f3326;
        --text-muted: #4a6785;
        --accent: #218838;
        --border: rgba(16, 35, 60, 0.12);
      }
      [data-theme="light"] body { background: #f4f8fc !important; color: #1f3326; }
      [data-theme="light"] .sidebar-navigation { background: #ffffff !important; border-right: 1px solid rgba(16, 35, 60, 0.1); }
      [data-theme="light"] .sidebar-burger { color: #1f3326; border-color: rgba(16, 35, 60, 0.25); background: #ffffff; }
      [data-theme="light"] .nav-item-btn { color: #334e68 !important; }
      [data-theme="light"] .nav-item-btn:hover { background: rgba(33, 136, 56, 0.08) !important; }
      [data-theme="light"] .nav-item-btn.active-tab { background: rgba(33, 136, 56, 0.14) !important; color: #0b5394 !important; }
      [data-theme="light"] .top-hero-banner { background: #ffffff !important; border-color: rgba(16, 35, 60, 0.1) !important; }
      [data-theme="light"] .top-hero-banner h1, [data-theme="light"] .top-hero-banner h2, [data-theme="light"] .top-hero-banner p { color: #1f3326; }
      [data-theme="light"] .workspace-card { background: #ffffff !important; border-color: rgba(16, 35, 60, 0.1) !important; box-shadow: 0 10px 30px rgba(16, 35, 60, 0.08) !important; color: #1f3326; }
      [data-theme="light"] .metric-box,
      [data-theme="light"] .dashboard-table-card,
      [data-theme="light"] .table-responsive,
      [data-theme="light"] .upload-card,
      [data-theme="light"] .info-item,
      [data-theme="light"] .doc-item,
      [data-theme="light"] .visual-spike-container,
      [data-theme="light"] .alert-banner,
      [data-theme="light"] .brand-box,
      [data-theme="light"] .user-profile-footer { background: #f7fbff !important; border-color: rgba(16, 35, 60, 0.1) !important; color: #1f3326 !important; }
      [data-theme="light"] .modal-content { background: #ffffff !important; color: #1f3326 !important; }
      [data-theme="light"] .table,
      [data-theme="light"] .table td,
      [data-theme="light"] .table th,
      [data-theme="light"] .table-dark,
      [data-theme="light"] .table-dark td,
      [data-theme="light"] .table-dark th { background-color: #ffffff !important; color: #1f3326 !important; border-color: rgba(16, 35, 60, 0.1) !important; }
      [data-theme="light"] .table thead th,
      [data-theme="light"] .table-dark thead th { background: #eef5fc !important; color: #334e68 !important; }
      [data-theme="light"] .dashboard-table-card .table-dark thead,
      [data-theme="light"] .dashboard-table-card .table-dark thead th,
      [data-theme="light"] .dashboard-table-card .table-dark thead th:first-child,
      [data-theme="light"] .dashboard-table-card .table-dark thead th:last-child { background: #eef5fc !important; color: #334e68 !important; }
      [data-theme="light"] .form-control,
      [data-theme="light"] .form-select,
      [data-theme="light"] input,
      [data-theme="light"] select,
      [data-theme="light"] textarea { background: #ffffff !important; color: #1f3326 !important; border-color: rgba(16, 35, 60, 0.18) !important; }
      [data-theme="light"] h1, [data-theme="light"] h2, [data-theme="light"] h3, [data-theme="light"] h4, [data-theme="light"] h5 { color: #1f3326; }
      [data-theme="light"] .metric-box h2, [data-theme="light"] .metric-box h3, [data-theme="light"] .metric-box .value { color: #0b5394 !important; }
      [data-theme="light"] .spike-label { color: #334e68; }
      .theme-toggle-fixed {
        position: fixed; bottom: 16px; right: 16px; z-index: 3000;
        padding: 10px 16px; border-radius: 999px; cursor: pointer;
        border: 1px solid rgba(33, 136, 56, 0.5); background: rgba(3, 7, 18, 0.9); color: #e6f7ff;
        font-weight: 700; font-size: 0.9rem; font-family: inherit;
      }
      [data-theme="light"] .theme-toggle-fixed { background: #ffffff; color: #1f3326; border-color: rgba(33, 136, 56, 0.4); }

      /* Compact table styles for accountability views */
      .compact-details { font-size: 0.95rem; line-height: 1.35; max-width: 360px; }
      .table.table-dark td.compact-details { vertical-align: middle; min-width: 260px; max-width: 360px; }
      .table.table-dark td.remarks-cell { vertical-align: middle; max-width: 260px; overflow-wrap: break-word; }
      .table.table-dark td.action-cell {
        width: 220px;
        min-width: 220px;
        padding: 0.9rem 0.8rem;
      }
      .table.table-dark td.action-cell .btn {
        min-width: 0;
        width: auto;
        display: inline-block;
        white-space: nowrap;
        max-width: 140px;
        box-sizing: border-box;
        margin: 0 8px;
        vertical-align: middle;
      }
      .table.table-dark td.action-cell .view-btn {
        display: inline-block;
        width: auto;
        max-width: 140px;
        background: #34b35a;
        color: #0f172a;
        border-color: transparent;
        margin: 0 8px;
      }
      .table.table-dark td.action-cell .view-btn:hover,
      .table.table-dark td.action-cell .view-btn:focus {
        background: #f4c542;
        color: #0f172a;
      }
      .table.table-dark td {
        white-space: normal;
        word-break: break-word;
        overflow-wrap: anywhere;
      }
      .table.table-dark th {
        white-space: nowrap;
      }
      .table.table-dark th {
        vertical-align: middle;
        white-space: nowrap;
      }
      .table.table-dark .small { color: rgba(255,255,255,0.72); }
      .status-pill { padding: 0.45rem 0.85rem; font-size: 0.82rem; }
      .table .btn { font-size: 0.82rem; padding: 6px 10px; }
      /* Permanent compact desktop navigation with a separate mobile drawer. */
      .sidebar-navigation{width:250px!important;min-width:250px!important;padding:22px 14px!important}
      .main-workspace{margin-left:250px!important}
      .sidebar-navigation.collapsed{width:250px!important;min-width:250px!important}
      .sidebar-navigation.collapsed .brand-box{flex-direction:row;align-items:center}
      .sidebar-navigation.collapsed .brand-title,.sidebar-navigation.collapsed .nav-menu,.sidebar-navigation.collapsed .user-profile-footer{display:initial}
      .sidebar-burger{display:none}
      @media(max-width:768px){.sidebar-navigation{position:fixed!important;left:0;top:0;width:min(290px,86vw)!important;min-width:0!important;height:100dvh!important;z-index:1002;transform:translateX(-105%);transition:transform .24s ease;overflow-y:auto}.app-container.mobile-nav-open .sidebar-navigation{transform:translateX(0)}.app-container::before{content:"";position:fixed;inset:0;background:rgba(5,18,10,.56);opacity:0;visibility:hidden;z-index:1001;transition:opacity .24s ease,visibility .24s ease}.app-container.mobile-nav-open::before{opacity:1;visibility:visible}.main-workspace{margin-left:0!important;padding:18px!important}.sidebar-burger{display:flex;position:relative;z-index:1003}.app-container{width:100%;overflow-x:hidden}.top-hero-banner{gap:12px}.top-hero-banner>div:first-child{min-width:0}}
      @media(max-width:560px){.main-workspace{padding:14px!important}.top-hero-banner h1{font-size:1.25rem}.top-hero-banner{padding:16px;align-items:flex-start}.top-hero-banner>div:first-child{align-items:flex-start!important}.table-responsive{overflow-x:auto}}
    </style>
  <body>

    <div class="app-container">

      <aside class="sidebar-navigation" data-active="dashboard" id="sidebarNavigation">
        <div class="brand-box">
          <div class="brand-avatar">
            <img src="images/BCP.png" alt="BCP Logo" style="width: 100%; height: 100%; object-fit: contain; background:#218838; border-radius: 12px; padding: 4px;" />
          </div>
          <div class="brand-title" id="sidebarBrandTitle">
            <h4>TrackSphere</h4>
            <p>IT Request Portal</p>
          </div>
        </div>
    
          <!-- Document preview modal -->
          <div id="docModal" class="modal-overlay" style="display:none; align-items:center; justify-content:center;">
            <div class="modal-content" style="max-width:900px; width:90%;">
              <div class="modal-header">
                <div>
                  <h3 class="m-0">Supporting Document</h3>
                </div>
                <button type="button" class="modal-close-btn" onclick="closeDocModal()">&times;</button>
              </div>
              <div class="modal-body" style="text-align:center;">
                <img id="docModalImg" src="" alt="Document" style="max-width:100%; height:auto; border-radius:6px;" />
              </div>
            </div>
          </div>

          <script>
            function openDocModal(url){
              try{
                var m = document.getElementById('docModal');
                var img = document.getElementById('docModalImg');
                if(!m || !img) return;
                img.src = url;
                m.style.display = 'flex';
              }catch(e){console.error('openDocModal error', e);}      
            }
            function closeDocModal(){
              try{
                var m = document.getElementById('docModal');
                var img = document.getElementById('docModalImg');
                if(!m || !img) return;
                img.src = '';
                m.style.display = 'none';
              }catch(e){console.error('closeDocModal error', e);}      
            }
            // close when clicking on overlay background
            document.addEventListener('click', function(e){
              var m = document.getElementById('docModal');
              if(!m) return;
              if(e.target === m) closeDocModal();
            });
          </script>

        <div id="sidebarMenu">
          <nav class="nav-menu">
          <button type="button" class="nav-item-btn active-tab" onclick="switchSection('dashboard')">
            <?= htmlspecialchars(i18n_t('nav_metrics')) ?>
          </button>
          <button type="button" class="nav-item-btn" onclick="switchSection('new-request')">
            <?= htmlspecialchars(i18n_t('nav_request_form')) ?>
          </button>
          <button type="button" class="nav-item-btn" onclick="switchSection('requests-list')">
            <?= htmlspecialchars(i18n_t('nav_request')) ?>
          </button>
          <button type="button" class="nav-item-btn" onclick="switchSection('processed-requests')">
            <?= htmlspecialchars(i18n_t('nav_processed')) ?>
          </button>
          <?php if (!isset($_SESSION['username']) || strcasecmp($_SESSION['username'], 'IT') !== 0): ?>
          <button type="button" class="nav-item-btn" onclick="window.location.href='purchasing/index.php'">
            <?= htmlspecialchars(i18n_t('nav_purchasing')) ?>
          </button>
          <button type="button" class="nav-item-btn" onclick="window.location.href='accounting/index.php'">
            <?= htmlspecialchars(i18n_t('nav_accounting')) ?>
          </button>
          <?php endif; ?>
          <button type="button" class="nav-item-btn" onclick="switchSection('accountability-list')">
            <?= htmlspecialchars(i18n_t('nav_accountability')) ?>
          </button>
          <button type="button" class="nav-item-btn" onclick="switchSection('accountability-storage')">
            <?= htmlspecialchars(i18n_t('nav_returned')) ?>
          </button>
          <button type="button" class="nav-item-btn" onclick="switchSection('turnover-list')">
            <?= htmlspecialchars(i18n_t('nav_turnover')) ?>
          </button>
          <hr style="margin: 12px 0; border: none; border-top: 1px solid rgba(255,255,255,0.1);" />
          <button type="button" class="nav-item-btn" onclick="try{sessionStorage.setItem('app_nav_next','1')}catch(e){} window.location.href='monitoring_index.php'" style="background-color: rgba(52, 179, 90, 0.15); border: 1px solid rgba(52, 179, 90, 0.3); color: #34b35a;">
            🔄 <?= htmlspecialchars(i18n_t('nav_itamm')) ?>
          </button>
          <form method="post" class="sidebar-logout">
            <input type="hidden" name="action" value="logout">
            <button type="submit"><?= htmlspecialchars(i18n_t('nav_logout')) ?></button>
          </form>
        </nav>

      </aside>

      <main class="main-workspace">
        
        <header class="top-hero-banner">
          <div style="display:flex;align-items:center;gap:14px;">
          <button type="button" id="sidebarToggle" class="sidebar-burger" aria-label="Toggle sidebar menu">☰</button>
          <div>
            <div class="text-uppercase tracking-wider" style="color: #f2d57a; font-size: 0.78rem; font-weight: 800; margin-bottom: 8px; letter-spacing: 0.16em; text-shadow: 0 0 10px rgba(33, 136, 56, 0.25);">IT Monitoring System</div>
            <h1>Connecting IT Teams Through Smarter Monitoring.</h1>
          </div>
          </div>
          <div class="header-user">
            <?= i18n_selector() ?>
            <button type="button" class="header-theme" id="themeToggle">🌙 Dark</button>
            <?php echo avatar_block(); ?>
          </div>
        </header>

        <?php if ($error_message): ?>
          <div class="alert-banner error"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <?php if ($success_message): ?>
          <div class="alert-banner success"><?php echo htmlspecialchars($success_message); ?></div>
        <?php endif; ?>

        <section id="dashboard" class="workspace-card visible">
          <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
              <h3 class="fw-bold m-0">Operational Overview Report</h3>
              <p class="text-muted small m-0">Real-time analytics regarding requested items mapped over current tracking blocks.</p>
            </div>
          </div>

          <div class="metrics-row">
            <div class="metric-box">
              <span>Today</span>
              <strong><?php echo $today_count; ?></strong>
            </div>
            <div class="metric-box">
              <span>This Week</span>
              <strong><?php echo $week_count; ?></strong>
            </div>
            <div class="metric-box">
              <span>This Month</span>
              <strong><?php echo $month_count; ?></strong>
            </div>
            <div class="metric-box">
              <span>This Year</span>
              <strong><?php echo $year_count; ?></strong>
            </div>
          </div>

          <div class="metrics-row">
            <div class="metric-box">
              <span>Waiting for Request Letter</span>
              <strong><?php echo $waiting_count; ?></strong>
            </div>
            <div class="metric-box">
              <span>For Approval</span>
              <strong><?php echo $approval_count; ?></strong>
            </div>
            <div class="metric-box">
              <span>Purchasing (For PO)</span>
              <strong><?php echo $purchasing_count; ?></strong>
            </div>
            <div class="metric-box">
              <span>Waiting for Cheque</span>
              <strong><?php echo $waiting_cheque_count; ?></strong>
            </div>
          </div>

          <div class="metrics-row">
            <div class="metric-box">
              <span>Cheque (For Release)</span>
              <strong><?php echo $cheque_release_count; ?></strong>
            </div>
            <div class="metric-box">
              <span>For Pick Up</span>
              <strong><?php echo $pickup_count; ?></strong>
            </div>
            <div class="metric-box">
              <span>Processed</span>
              <strong><?php echo $processed_count; ?></strong>
            </div>
          </div>

          <div class="visual-spike-container">
            <h5 class="text-uppercase text-muted small fw-bold mb-3">Workflow Pipeline Volume Spike</h5>
            <div class="spike-graph-frame">
              <div class="spike-bar-column">
                <div class="spike-bar" style="height: 30%;"></div>
                <span class="spike-label">Today</span>
              </div>
              <div class="spike-bar-column">
                <div class="spike-bar" style="height: 55%;"></div>
                <span class="spike-label">This Week</span>
              </div>
              <div class="spike-bar-column">
                <div class="spike-bar" style="height: 80%;"></div>
                <span class="spike-label">This Month</span>
              </div>
              <div class="spike-bar-column">
                <div class="spike-bar" style="height: 100%;"></div>
                <span class="spike-label">Total Load</span>
              </div>
            </div>
          </div>
        </section>

        <section id="new-request" class="workspace-card">
          <div class="mb-4">
            <h3 class="fw-bold m-0">Request Form</h3>
          </div>

          <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="action" value="create_request">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Employee Full Name</label>
                <input type="text" class="form-control" name="employee_name" placeholder="Jane Doe" required />
              </div>
              <div class="col-md-6">
                <label class="form-label">Type of Asset Requested</label>
                <input type="text" class="form-control" name="asset_type" placeholder="e.g. ThinkPad X1 Carbon" required />
              </div>
              <div class="col-md-6">
                <label class="form-label">Department Selection</label>
                <select class="form-select" name="department" required>
                  <option value="" disabled selected hidden>Choose Department</option>
                  <option value="SALES">SALES</option>
                  <option value="PURCHASING">PURCHASING</option>
                  <option value="INVENTORY">INVENTORY</option>
                  <option value="IT">IT</option>
                  <option value="HR">HR</option>
                  <option value="ENGINEERING">ENGINEERING</option>
                  <option value="MARKETING">MARKETING</option>
                  <option value="Accounting">Accounting</option>
                  <option value="CONSULTANT">CONSULTANT</option>
                  <option value="GA">GA</option>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label">Company</label>
                <?= company_picker_html('company', '', true, 'company') ?>
              </div>
              <div class="col-md-4">
                <label class="form-label">Date</label>
                <input type="date" class="form-control" name="request_date" required />
              </div>
              <div class="col-md-6">
                <label class="form-label">Request Letter</label>
                <label class="upload-card" for="requestImageInput" id="requestCard">
                  <div class="upload-card-content" id="requestCardContent">
                    <div class="upload-icon">⬆️</div>
                    <div>
                      <strong>Attach your request letter</strong>
                      <div class="upload-hint">Drag and drop or click to select a digital request image</div>
                    </div>
                  </div>
                  <div class="upload-card-preview" id="requestImagePreview">
                    <div class="upload-preview-placeholder">No image selected yet</div>
                  </div>
                  <input id="requestImageInput" type="file" class="upload-input" name="request_image" accept="image/*" />
                </label>
              </div>
            </div>
            <button type="submit" class="btn btn-primary mt-4 px-4 fw-bold">Commit Asset Profile</button>
          </form>
        </section>

        <section id="requests-list" class="workspace-card">
          <div class="mb-4">
            <h3 class="fw-bold m-0">Asset Request</h3>
            <p class="text-muted small">Comprehensive breakdown overview mapping out status progression blocks.</p>
          </div>

          <div class="table-responsive dashboard-table-card">
            <table class="table table-dark table-hover align-middle m-0">
              <thead>
                <tr>
                  <th>Employee Name</th>
                  <th>Asset Target</th>
                  <th>Status</th>
                  <th class="text-center">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($requests as $request): ?>
                <tr>
                  <td class="fw-bold text-center align-middle"><?php echo htmlspecialchars($request['employee_name']); ?></td>
                  <td class="text-center align-middle"><?php echo htmlspecialchars($request['asset_type']); ?></td>
                  <td class="text-center align-middle">
                      <form action="index.php" method="post" class="d-flex gap-2">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="request_id" value="<?php echo $request['id']; ?>">
                        <?php $current_rank = status_rank($request['status'] ?? 'Waiting for request letter'); ?>
                        <select class="form-select form-select-sm" name="status" style="max-width: 220px;">
                          <?php $opt = 'Waiting for request letter'; $opt_rank = status_rank($opt); ?>
                          <option value="<?php echo $opt; ?>" <?php echo ($request['status'] === $opt) ? 'selected' : ''; ?> <?php echo ($opt_rank < $current_rank) ? 'disabled' : ''; ?>>Waiting for request letter</option>

                          <?php $opt = 'For Approval'; $opt_rank = status_rank($opt); ?>
                          <option value="<?php echo $opt; ?>" <?php echo (in_array($request['status'], ['For Approval', 'For approval', 'For approval (boss)'], true)) ? 'selected' : ''; ?> <?php echo ($opt_rank < $current_rank) ? 'disabled' : ''; ?>>For Approval</option>

                          <?php $opt = 'Purchasing'; $opt_rank = status_rank($opt); ?>
                          <option value="<?php echo $opt; ?>" <?php echo ($request['status'] === 'Purchasing') ? 'selected' : ''; ?> <?php echo ($opt_rank < $current_rank) ? 'disabled' : ''; ?>>Purchasing (For PO)</option>

                          <?php $opt = 'Waiting for cheque'; $opt_rank = status_rank($opt); ?>
                          <option value="<?php echo $opt; ?>" <?php echo ($request['status'] === 'Waiting for cheque') ? 'selected' : ''; ?> <?php echo ($opt_rank < $current_rank) ? 'disabled' : ''; ?>>Waiting for cheque</option>

                          <?php $opt = 'Cheque (For Release)'; $opt_rank = status_rank($opt); ?>
                          <option value="<?php echo $opt; ?>" <?php echo (in_array($request['status'], ['Cheque (For Release)', 'Cheque'], true)) ? 'selected' : ''; ?> <?php echo ($opt_rank < $current_rank) ? 'disabled' : ''; ?>>Cheque (For Release)</option>

                          <?php $opt = 'For pick up'; $opt_rank = status_rank($opt); ?>
                          <option value="<?php echo $opt; ?>" <?php echo ($request['status'] === 'For pick up') ? 'selected' : ''; ?> <?php echo ($opt_rank < $current_rank) ? 'disabled' : ''; ?>>For pick up</option>

                          <?php $opt = 'Processed'; $opt_rank = status_rank($opt); ?>
                          <option value="<?php echo $opt; ?>" <?php echo (in_array($request['status'], ['Processed', 'Done'], true)) ? 'selected' : ''; ?> <?php echo ($opt_rank < $current_rank) ? 'disabled' : ''; ?>>Processed</option>
                        </select>
                        <button type="submit" class="btn btn-sm btn-outline-light">Update</button>
                      </form>
                  </td>
                  <td class="text-center">
                    <button type="button" class="btn btn-sm btn-info text-dark fw-bold px-3 view-btn" data-id="<?php echo htmlspecialchars($request['id'], ENT_QUOTES, 'UTF-8'); ?>" data-request="<?php echo base64_encode(json_encode($request, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>">View Profile</button>
                  </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($requests)): ?>
                <tr>
                  <td colspan="4" class="text-center text-muted py-4">No assets tracked inside active relational database layers.</td>
                </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section id="processed-requests" class="workspace-card">
          <div class="mb-4">
            <h3 class="fw-bold m-0">Processed Request</h3>
            <p class="text-muted small">Processed asset requests are stored separately for reporting and audit.</p>
          </div>

          <form method="get" class="mb-4">
            <div class="table-responsive dashboard-table-card">
              <table class="table table-dark table-hover align-middle m-0">
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>Type of Asset</th>
                    <th>Requested</th>
                    <th>Processed</th>
                    <th>Status</th>
                    <th class="text-center">Action</th>
                  </tr>
                </thead>
                <tbody>
                <?php foreach ($processed_requests as $request): ?>
                <tr>
                  <td class="fw-bold text-center align-middle"><?php echo htmlspecialchars($request['employee_name']); ?></td>
                  <td class="text-center align-middle"><?php echo htmlspecialchars($request['asset_type']); ?></td>
                  <td class="text-center align-middle"><?php echo htmlspecialchars($request['request_date']); ?></td>
                  <td class="text-center align-middle"><?php echo htmlspecialchars($request['processed_date'] ?? '-'); ?></td>
                  <td class="text-center align-middle"><?php echo status_badge($request['status']); ?></td>
                  <td class="text-center align-middle">
                    <button type="button" class="btn btn-sm btn-info text-dark fw-bold px-3 view-btn" data-id="<?php echo htmlspecialchars($request['id'], ENT_QUOTES, 'UTF-8'); ?>" data-request="<?php echo base64_encode(json_encode($request, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>">View Profile</button>
                  </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($processed_requests)): ?>
                <tr>
                  <td colspan="5" class="text-center text-muted py-4">No processed requests found for the selected filters.</td>
                </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
          </form>
        </section>

        <section id="accountability-list" class="workspace-card">
          <div class="mb-4">
            <h3 class="fw-bold m-0">Accountability</h3>
            <p class="text-muted small">Review asset accountability records and track return or turnover actions.</p>
          </div>

          <div class="table-responsive dashboard-table-card">
            <table class="table table-dark table-hover align-middle m-0">
              <thead>
                <tr>
                  <th>Employee</th>
                  <th>Company</th>
                  <th>Department</th>
                  <th>Asset Type</th>
                  <th>Status</th>
                  <th class="text-center">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($active_accountabilities as $entry): ?>
                <tr>
                  <td class="fw-bold text-center align-middle"><?php echo htmlspecialchars($entry['employee_name']); ?></td>
                  <td class="text-center align-middle"><?php echo htmlspecialchars($entry['company']); ?></td>
                  <td class="text-center align-middle"><?php echo htmlspecialchars($entry['department']); ?></td>
                  <td class="text-center align-middle"><?php echo htmlspecialchars($entry['asset_type']); ?></td>
                  <td class="text-center align-middle"><?php echo status_badge($entry['request_status'] ?? '-'); ?></td>
                  <td class="text-center align-middle">
                    <div class="d-flex flex-column gap-2">
                      <button type="button" class="btn btn-sm btn-outline-light" onclick="openTransferModal(<?php echo intval($entry['request_id']); ?>, 'return')">Asset Return</button>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($active_accountabilities)): ?>
                <tr>
                  <td colspan="6" class="text-center text-muted py-4">No accountability records found.</td>
                </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section id="accountability-storage" class="workspace-card">
          <div class="mb-4">
            <h3 class="fw-bold m-0">Returned Assets</h3>
            <p class="text-muted small">Track returned asset details, condition, and return notes for closed accountability entries.</p>
          </div>

          <div class="table-responsive dashboard-table-card">
            <table class="table table-dark table-hover align-middle m-0">
              <thead>
                <tr>
                  <th>Employee</th>
                  <th>Company</th>
                  <th>Item Description</th>
                  <th class="text-center">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($returned_accountabilities as $entry): ?>
                  <?php $requestAccountability = json_decode($entry['request_accountability'] ?? '', true) ?: []; ?>
                  <?php $transfers = is_array($requestAccountability['transfers'] ?? null) ? $requestAccountability['transfers'] : []; ?>
                  <?php $lastTransfer = end($transfers); reset($transfers); ?>
                <tr>
                  <td class="fw-bold text-center align-middle"><?php echo htmlspecialchars($entry['employee_name']); ?></td>
                  <td class="text-center align-middle"><?php echo htmlspecialchars($entry['company']); ?></td>
                  <td class="text-start align-middle compact-details"><?php echo htmlspecialchars(mb_strimwidth($entry['specs'] ?? '-', 0, 160, '...')); ?></td>
                  <td class="text-center align-middle action-cell">
                    <div class="d-flex justify-content-center align-items-center gap-2">
                      <button type="button" class="btn btn-sm btn-outline-light" onclick="openTransferModal(<?php echo intval($entry['request_id']); ?>, 'turnover')">Turn Over</button>
                      <button type="button" class="btn btn-sm btn-info text-dark fw-bold view-btn" data-id="<?php echo htmlspecialchars($entry['request_id'], ENT_QUOTES, 'UTF-8'); ?>" data-request="<?php echo base64_encode(json_encode($entry, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>">View</button>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($returned_accountabilities)): ?>
                <tr>
                  <td colspan="4" class="text-center text-muted py-4">No stored returned asset records available.</td>
                </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section id="turnover-list" class="workspace-card">
          <div class="mb-4">
            <h3 class="fw-bold m-0">Turn Over</h3>
            <p class="text-muted small">Review assets scheduled for handover with the receiving person's details.</p>
          </div>

          <div class="table-responsive dashboard-table-card">
            <table class="table table-dark table-hover align-middle m-0">
              <thead>
                <tr>
                  <th>Recipient</th>
                  <th>Asset Type</th>
                  <th>Status</th>
                  <th class="text-center">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($turnover_records as $entry): ?>
                <tr>
                  <td class="fw-bold text-center align-middle"><?php echo htmlspecialchars($entry['recipient_name']); ?></td>
                  <td class="text-center align-middle"><?php echo htmlspecialchars($entry['asset_type']); ?></td>
                  <td class="text-center align-middle"><?php echo status_badge($entry['request_status'] ?? 'Turned Over'); ?></td>
                  <td class="text-center align-middle action-cell">
                    <div class="d-flex justify-content-center align-items-center gap-2">
                      <button type="button" class="btn btn-sm btn-info text-dark fw-bold view-btn" data-id="<?php echo htmlspecialchars($entry['request_id'], ENT_QUOTES, 'UTF-8'); ?>" data-request="<?php echo base64_encode(json_encode($entry, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>">View</button>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($turnover_records)): ?>
                <tr>
                  <td colspan="4" class="text-center text-muted py-4">No turnover records found.</td>
                </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section id="accountability" class="workspace-card">
          <div class="mb-4 d-flex justify-content-between align-items-center">
            <h3 class="fw-bold m-0">Accountability Entry</h3>
            <div>
              <button type="button" class="btn btn-sm btn-outline-light" onclick="switchSection('processed-requests')">Back to Profile</button>
            </div>
          </div>

          <form method="post" action="index.php" id="accountabilityForm">
            <input type="hidden" name="action" value="save_accountability">
            <input type="hidden" name="request_id" id="accountabilityRequestId" value="">

            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Employee</label>
                <input type="text" class="form-control" id="acctEmployeeName" readonly />
              </div>
              <div class="col-md-6">
                <label class="form-label">Asset Type</label>
                <input type="text" class="form-control" id="acctAssetType" readonly />
              </div>

              <div class="col-md-6">
                <label class="form-label">Department</label>
                <input type="text" class="form-control" id="acctDepartment" readonly />
              </div>
              <div class="col-md-6">
                <label class="form-label">Company</label>
                <input type="text" class="form-control" id="acctCompany" readonly />
              </div>
              <div class="col-md-6">
                <label class="form-label">Request Date</label>
                <input type="text" class="form-control" id="acctRequestDate" readonly />
              </div>
              <div class="col-md-6">
                <label class="form-label">Processed Date</label>
                <input type="text" class="form-control" id="acctProcessedDate" readonly />
              </div>

              <div class="col-md-6">
                <label class="form-label">Specs</label>
                <input type="text" name="specs" id="acctSpecs" class="form-control" required />
              </div>
              <div class="col-md-6">
                <label class="form-label">Serial Number</label>
                <input type="text" name="serial_number" id="acctSerial" class="form-control" required />
              </div>
              <div class="col-md-4">
                <label class="form-label">Brand</label>
                <input type="text" name="brand" id="acctBrand" class="form-control" required />
              </div>
              <div class="col-md-4">
                <label class="form-label">Model</label>
                <input type="text" name="model" id="acctModel" class="form-control" required />
              </div>
              <div class="col-md-4">
                <label class="form-label">Monitor</label>
                <input type="text" name="monitor" id="acctMonitor" class="form-control" required />
              </div>
              <div class="col-md-4">
                <label class="form-label">Mouse</label>
                <input type="text" name="mouse" id="acctMouse" class="form-control" required />
              </div>

              <div class="col-md-6">
                <label class="form-label">Keyboard</label>
                <input type="text" name="keyboard" id="acctKeyboard" class="form-control" required />
              </div>

              <div class="col-md-6">
                <label class="form-label">Additional Information</label>
                <textarea name="additional_info" id="acctAdditionalInfo" class="form-control" rows="2" placeholder="Installed applications, accessories, or special notes"></textarea>
              </div>

              <div class="col-md-6">
                <label class="form-label">Others</label>
                <div class="others-dropdown">
                  <button type="button" class="btn btn-outline-light w-100 text-start" id="othersToggle">Select other items</button>
                  <div class="others-panel p-3 mt-2" id="othersPanel" style="display:none; background: rgba(15,23,42,0.9); border:1px solid rgba(255,255,255,0.04); border-radius:8px;">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="others[]" value="AVR" id="other_avr">
                      <label class="form-check-label" for="other_avr">AVR</label>
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="others[]" value="WiFi Dongle" id="other_wifi">
                      <label class="form-check-label" for="other_wifi">WiFi Dongle</label>
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="others[]" value="Mousepad" id="other_mousepad">
                      <label class="form-check-label" for="other_mousepad">Mousepad</label>
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="others[]" value="Cam" id="other_cam">
                      <label class="form-check-label" for="other_cam">Cam</label>
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="others[]" value="Headset" id="other_headset">
                      <label class="form-check-label" for="other_headset">Headset</label>
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="others[]" value="CPU Rack" id="other_cpurack">
                      <label class="form-check-label" for="other_cpurack">CPU Rack</label>
                    </div>
                  </div>
                </div>
              </div>

              <div class="col-12">
                <label class="form-label">Remarks</label>
                <textarea name="remarks" id="acctRemarks" class="form-control" rows="2" required></textarea>
              </div>
            </div>

            <div class="mt-4 d-flex flex-wrap gap-2">
              <button type="submit" id="saveAccountabilityButton" class="btn btn-primary">Save Accountability</button>
              <button type="button" class="btn btn-outline-light" onclick="switchSection('processed-requests')">Cancel</button>
            </div>
          </form>
        </section>


        <!-- Asset Profile Modal -->
        <div id="profileModal" class="modal-overlay">
          <div class="modal-content">
            <div class="modal-header">
              <div>
                <h3 class="m-0">Asset Request Profile</h3>
                <p class="text-muted small mb-0">Print or review the request details.</p>
              </div>
              <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-light me-2" id="openAccountabilityBtn" style="display: none;" onclick="openAccountability(window.currentModalRequestData)">Accountability</button>
                <button type="button" class="modal-close-btn" onclick="closeProfileModal()">&times;</button>
              </div>
            </div>

            <div class="modal-body">
              <input type="hidden" id="modalRequestId" value="">
              <!-- Profile Information Section -->
              <div class="profile-section">
                <h5 class="section-title">Request Information</h5>
                <div class="info-grid">
                  <div class="info-item">
                    <span class="info-label" id="modalEmployeeLabel">Employee Name:</span>
                    <span class="info-value" id="modalEmployeeName">-</span>
                  </div>
                  <div class="info-item" id="modalRecipientRow" style="display:none;">
                    <span class="info-label">Recipient:</span>
                    <span class="info-value" id="modalRecipientName">-</span>
                  </div>
                  <div class="info-item" id="modalRecipientCompanyRow" style="display:none;">
                    <span class="info-label">Recipient Company:</span>
                    <span class="info-value" id="modalRecipientCompany">-</span>
                  </div>
                  <div class="info-item">
                    <span class="info-label">Asset Type:</span>
                    <span class="info-value" id="modalAssetType">-</span>
                  </div>
                  <div class="info-item">
                    <span class="info-label">Department:</span>
                    <span class="info-value" id="modalDepartment">-</span>
                  </div>
                  <div class="info-item">
                    <span class="info-label">Company:</span>
                    <span class="info-value" id="modalCompany">-</span>
                  </div>
                  <div class="info-item">
                    <span class="info-label">Request Date:</span>
                    <span class="info-value" id="modalRequestDate">-</span>
                  </div>
                  <div class="info-item">
                    <span class="info-label">Processed Date:</span>
                    <span class="info-value" id="modalProcessedDate">-</span>
                  </div>
                  <div class="info-item">
                    <span class="info-label">Current Status:</span>
                    <span class="info-value status-pill" id="modalStatus">-</span>
                  </div>
                </div>
              </div>

              <div class="profile-section" id="modalAccountabilitySection">
                <h5 class="section-title">Accountability Snapshot</h5>
                <div class="info-grid">
                  <div class="info-item"><span class="info-label">Specs:</span><span class="info-value" id="modalSpecs">-</span></div>
                  <div class="info-item"><span class="info-label">Serial Number:</span><span class="info-value" id="modalSerial">-</span></div>
                  <div class="info-item"><span class="info-label">Brand / Model:</span><span class="info-value" id="modalBrandModel">-</span></div>
                  <div class="info-item"><span class="info-label">Monitor / Mouse / Keyboard:</span><span class="info-value" id="modalPeripherals">-</span></div>
                  <div class="info-item" id="modalAdditionalInfoRow"><span class="info-label">Additional Info:</span><span class="info-value" id="modalAdditionalInfo">-</span></div>
                  <div class="info-item" id="modalTurnoverRemarksRow" style="display:none;"><span class="info-label">Turnover Remarks:</span><span class="info-value" id="modalTurnoverRemarks">-</span></div>
                  <div class="info-item"><span class="info-label">Remarks:</span><span class="info-value" id="modalRemarks">-</span></div>
                </div>
              </div>

              <div class="profile-section" id="modalImagesSection" style="display:none;">
                <h5 class="section-title">Request Documents</h5>
                <div class="info-grid">
                  <div class="info-item" id="modalRequestImageRow" style="display:none;">
                    <span class="info-label">Request Letter:</span>
                    <div class="info-value"><button type="button" class="image-preview-btn" onclick="openImageModal(document.getElementById('modalRequestImage').src)"><img id="modalRequestImage" src="" alt="Request image" style="max-width:100%; max-height:160px; border-radius:8px; object-fit:contain;" /></button></div>
                  </div>
                  <div class="info-item" id="modalRequestUploadRow" style="display:none;">
                    <span class="info-label">Upload Request Letter</span>
                    <div class="info-value">
                      <form id="modalRequestImageForm" method="post" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="upload_request_image" />
                        <input type="hidden" name="request_id" id="modalRequestImageRequestId" value="" />
                        <label class="upload-card" for="modalRequestImageInput" id="modalRequestCard">
                          <div class="upload-card-content" id="modalRequestCardContent">
                            <div class="upload-icon">⬆️</div>
                            <div>
                              <strong>Attach your request letter</strong>
                              <div class="upload-hint">Choose a request letter for this asset request</div>
                            </div>
                          </div>
                          <div class="upload-card-preview" id="modalRequestPreview">
                            <div class="upload-preview-placeholder">No request letter selected yet</div>
                          </div>
                          <input id="modalRequestImageInput" type="file" class="upload-input" name="request_image" accept="image/*" />
                        </label>
                        <button type="submit" class="btn btn-sm btn-primary mt-2">Upload Request Letter</button>
                      </form>
                    </div>
                  </div>
                  <div class="info-item" id="modalBossApprovalImageRow" style="display:none;">
                    <span class="info-label">Approval Image:</span>
                    <div class="info-value"><button type="button" class="image-preview-btn" onclick="openImageModal(document.getElementById('modalBossApprovalImage').src)"><img id="modalBossApprovalImage" src="" alt="Approval image" style="max-width:100%; max-height:160px; border-radius:8px; object-fit:contain;" /></button></div>
                  </div>
                  <div class="info-item" id="modalBossApprovalUploadRow" style="display:none;">
                    <span class="info-label">Upload Approval Image</span>
                    <div class="info-value">
                      <form id="modalBossApprovalForm" method="post" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="upload_approval_image" />
                        <input type="hidden" name="request_id" id="modalApprovalRequestId" value="" />
                        <label class="upload-card" for="modalBossApprovalInput" id="modalApprovalCard">
                          <div class="upload-card-content" id="modalApprovalCardContent">
                            <div class="upload-icon">⬆️</div>
                            <div>
                              <strong>Attach your approval image</strong>
                              <div class="upload-hint">Choose a boss approval image for this request</div>
                            </div>
                          </div>
                          <div class="upload-card-preview" id="modalApprovalPreview">
                            <div class="upload-preview-placeholder">No approval image selected yet</div>
                          </div>
                          <input id="modalBossApprovalInput" type="file" class="upload-input" name="boss_approval_image" accept="image/*" />
                        </label>
                        <button type="submit" class="btn btn-sm btn-primary mt-2">Upload Approval Image</button>
                      </form>
                    </div>
                  </div>
                </div>
              </div>

            </div>
          </div>
        </div>

      </main>
    </div>

    <div id="imageModalOverlay" class="image-modal-overlay" onclick="closeImageModal(event)">
      <div class="image-modal-content" onclick="event.stopPropagation()">
        <img id="imageModalImage" src="" alt="Full preview" />
      </div>
    </div>


    <script>
      // Auto-hide alert messages after 1 second
      document.addEventListener('DOMContentLoaded', function() {
        const alertBanners = document.querySelectorAll('.alert-banner');
        alertBanners.forEach(banner => {
          setTimeout(() => {
            banner.style.transition = 'opacity 0.5s ease';
            banner.style.opacity = '0';
            setTimeout(() => {
              banner.style.display = 'none';
            }, 500);
          }, 1000);
        });

        const savedSection = localStorage.getItem('selectedSection');
        const savedAccountabilityState = localStorage.getItem('accountabilityEntryState');
        const urlParams = new URLSearchParams(window.location.search);
        const requestedSection = urlParams.get('section');

        function initialSection() {
          if (window.location.search.includes('processed_')) return 'processed-requests';
          if (requestedSection && document.getElementById(requestedSection)) return requestedSection;
          if (savedSection === 'accountability' && savedAccountabilityState) { loadAccountabilityFormState(); return 'accountability'; }
          if (savedSection && document.getElementById(savedSection)) return savedSection;
          return 'dashboard';
        }
        const init = initialSection();
        switchSection(init, { replace: true, push: false });
        // Keep the clean URL (no ?section=) but preserve the state for Back/Forward.
        try {
          const clean = window.location.pathname;
          window.history.replaceState({ section: init }, '', clean);
        } catch (e) {}

        window.addEventListener('popstate', function (e) {
          const sec = (e.state && e.state.section) ? e.state.section : (new URL(window.location.href).searchParams.get('section') || 'dashboard');
          if (document.getElementById(sec)) {
            switchSection(sec, { push: false });
          }
        });

        var accountabilityForm = document.getElementById('accountabilityForm');
        if (accountabilityForm) {
          var accountabilityFields = accountabilityForm.querySelectorAll('input, textarea');
          accountabilityFields.forEach(function(el) {
            el.addEventListener('input', function() {
              saveAccountabilityState();
              updateAccountabilitySaveButton();
            });
          });
          accountabilityForm.querySelectorAll('input[type="checkbox"][name="others[]"]').forEach(function(el) {
            el.addEventListener('change', function() {
              saveAccountabilityState();
              updateAccountabilitySaveButton();
            });
          });
          accountabilityForm.addEventListener('submit', function(event) {
            if (!accountabilityForm.checkValidity()) {
              event.preventDefault();
              event.stopPropagation();
              updateAccountabilitySaveButton();
              alert('Please complete all accountability fields before saving.');
              return false;
            }
            localStorage.removeItem('accountabilityEntryState');
          });
          updateAccountabilitySaveButton();
        }
      });

      // Remember which section the user is on, so the server sends them back to it after a save
      document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form || (form.method || '').toLowerCase() !== 'post') return;
        let input = form.querySelector('input[name="return_section"]');
        if (!input) {
          input = document.createElement('input');
          input.type = 'hidden';
          input.name = 'return_section';
          form.appendChild(input);
        }
        input.value = localStorage.getItem('selectedSection') || '';
      }, true);

      function switchSection(targetSectionId, options) {
        const opts = options || {};
        const cards = document.querySelectorAll('.workspace-card');
        cards.forEach(card => card.classList.remove('visible'));
        const buttons = document.querySelectorAll('.nav-item-btn');
        buttons.forEach(btn => btn.classList.remove('active-tab'));

        const selectedSection = document.getElementById(targetSectionId);
        if (!selectedSection) return;
        selectedSection.classList.add('visible');
        localStorage.setItem('selectedSection', targetSectionId);

        const currentButton = Array.from(buttons).find(btn => {
          const oc = btn.getAttribute('onclick') || '';
          return oc.includes("'" + targetSectionId + "'") || oc.includes('"' + targetSectionId + '"');
        });
        if (currentButton) {
          currentButton.classList.add('active-tab');
        }

        const sidebar = document.getElementById('sidebarNavigation');
        if (sidebar) {
          sidebar.dataset.active = targetSectionId;
        }

        // Keep browser Back/Forward working for in-page section navigation.
        try {
          const url = new URL(window.location.href);
          url.searchParams.set('section', targetSectionId);
          if (opts.replace) {
            window.history.replaceState({ section: targetSectionId }, '', url.pathname + '?' + url.searchParams.toString());
          } else if (opts.push !== false) {
            const cur = (window.history.state && window.history.state.section) || new URL(window.location.href).searchParams.get('section') || 'dashboard';
            if (cur !== targetSectionId) {
              window.history.pushState({ section: targetSectionId }, '', url.pathname + '?' + url.searchParams.toString());
            }
          }
        } catch (e) { /* ignore */ }
      }

      // Auto-switch to New Asset Intake after successful form submission
      function switchToNewRequest(event) {
        event.preventDefault();
        const form = event.target;
        
        // Submit the form via AJAX
        const formData = new FormData(form);
        fetch('index.php', {
          method: 'POST',
          body: formData
        }).then(() => {
          // Switch to new request tab
          switchSection('new-request');
          // Clear form fields
          form.reset();
          // Reload page to show updated requests list and message
          setTimeout(() => {
            location.reload();
          }, 500);
        }).catch(error => {
          console.error('Error:', error);
          form.submit();
        });
      }

      // Attach the function to the form when page loads
      document.addEventListener('DOMContentLoaded', function() {
        const newRequestForm = document.querySelector('#new-request form');
        if (newRequestForm) {
          newRequestForm.addEventListener('submit', switchToNewRequest);
        }

        const requestImageInput = document.getElementById('requestImageInput');
        const requestImagePreview = document.getElementById('requestImagePreview');
        const requestCard = document.getElementById('requestCard');
        const requestCardContent = document.getElementById('requestCardContent');
        const modalRequestImageInput = document.getElementById('modalRequestImageInput');
        const modalRequestPreview = document.getElementById('modalRequestPreview');
        const modalRequestCard = document.getElementById('modalRequestCard');
        const modalBossApprovalInput = document.getElementById('modalBossApprovalInput');
        const modalApprovalPreview = document.getElementById('modalApprovalPreview');
        const modalApprovalCard = document.getElementById('modalApprovalCard');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const sidebar = document.getElementById('sidebarNavigation');
        const appContainer = document.querySelector('.app-container');

        function setSidebarCollapsed(collapsed) {
          if (sidebar) {
            sidebar.classList.toggle('collapsed', collapsed);
          }
          if (appContainer) {
            appContainer.classList.toggle('sidebar-collapsed', collapsed);
          }
        }

        const savedSidebarCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
        setSidebarCollapsed(savedSidebarCollapsed);

        if (sidebarToggle) {
          sidebarToggle.addEventListener('click', function() {
            const collapsed = !(sidebar && sidebar.classList.contains('collapsed'));
            setSidebarCollapsed(collapsed);
            localStorage.setItem('sidebarCollapsed', collapsed);
            if (window.innerWidth <= 768) {
              const open = appContainer.classList.toggle('mobile-nav-open');
              sidebarToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
              sidebarToggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
            }
          });
        }
        appContainer?.addEventListener('click', function(event) {
          if (event.target === appContainer) appContainer.classList.remove('mobile-nav-open');
        });
        sidebar?.addEventListener('click', function(event) {
          if (window.innerWidth <= 768 && event.target.closest('a')) appContainer.classList.remove('mobile-nav-open');
        });
        document.addEventListener('keydown', function(event) {
          if (event.key === 'Escape') appContainer.classList.remove('mobile-nav-open');
        });

        if (requestImageInput && requestImagePreview) {
          requestImageInput.addEventListener('change', function() {
            const file = requestImageInput.files[0];
            if (file && file.type.startsWith('image/')) {
              const imageUrl = URL.createObjectURL(file);
              requestCard.classList.add('selected');
              requestImagePreview.innerHTML = `
                <div class="upload-preview-image">
                  <div class="mb-2"><button type="button" class="image-preview-btn" onclick="openImageModal('${imageUrl}')"><img src="${imageUrl}" alt="Request image" style="max-width: 100%; max-height: 200px; border-radius: 8px; object-fit: contain; cursor: pointer;" /></button></div>
                </div>
                <div class="upload-preview-meta">Preview ready to submit.</div>
              `;
            } else {
              requestCard.classList.remove('selected');
              requestImagePreview.innerHTML = '<div class="upload-preview-placeholder">No image selected yet</div>';
            }
          });
        }
        if (modalRequestImageInput && modalRequestPreview) {
          modalRequestImageInput.addEventListener('change', function() {
            const file = modalRequestImageInput.files[0];
            if (file && file.type.startsWith('image/')) {
              const imageUrl = URL.createObjectURL(file);
              if (modalRequestCard) modalRequestCard.classList.add('selected');
              modalRequestPreview.innerHTML = `
                <div class="upload-preview-image">
                  <div class="mb-2"><button type="button" class="image-preview-btn" onclick="openImageModal('${imageUrl}')"><img src="${imageUrl}" alt="Request letter preview" style="max-width: 100%; max-height: 200px; border-radius: 8px; object-fit: contain; cursor: pointer;" /></button></div>
                </div>
                <div class="upload-preview-meta">Preview ready to submit.</div>
              `;
            } else {
              if (modalRequestCard) modalRequestCard.classList.remove('selected');
              modalRequestPreview.innerHTML = '<div class="upload-preview-placeholder">No request letter selected yet</div>';
            }
          });
        }
        if (modalBossApprovalInput && modalApprovalPreview) {
          modalBossApprovalInput.addEventListener('change', function() {
            const file = modalBossApprovalInput.files[0];
            if (file && file.type.startsWith('image/')) {
              const imageUrl = URL.createObjectURL(file);
              if (modalApprovalCard) modalApprovalCard.classList.add('selected');
              modalApprovalPreview.innerHTML = `
                <div class="upload-preview-image">
                  <div class="mb-2"><button type="button" class="image-preview-btn" onclick="openImageModal('${imageUrl}')"><img src="${imageUrl}" alt="Approval image" style="max-width: 100%; max-height: 200px; border-radius: 8px; object-fit: contain; cursor: pointer;" /></button></div>
                </div>
                <div class="upload-preview-meta">Preview ready to submit.</div>
              `;
            } else {
              if (modalApprovalCard) modalApprovalCard.classList.remove('selected');
              modalApprovalPreview.innerHTML = '<div class="upload-preview-placeholder">No approval image selected yet</div>';
            }
          });
        }
      });

      // Modal Functions
      function openProfileModal(requestData) {
        const modal = document.getElementById('profileModal');
        if (!modal) return;

        // Populate modal with request data
        const recipientName = requestData.recipient_name && requestData.recipient_name.toString().trim();
        const recipientCompany = requestData.recipient_company && requestData.recipient_company.toString().trim();
        const employeeName = requestData.employee_name || '-';
        document.getElementById('modalEmployeeLabel').textContent = recipientName ? 'Previous Owner:' : 'Employee Name:';
        document.getElementById('modalEmployeeName').textContent = employeeName;
        if (recipientName) {
          document.getElementById('modalRecipientName').textContent = recipientName;
          document.getElementById('modalRecipientRow').style.display = '';
        } else {
          document.getElementById('modalRecipientRow').style.display = 'none';
        }
        if (recipientCompany) {
          document.getElementById('modalRecipientCompany').textContent = recipientCompany;
          document.getElementById('modalRecipientCompanyRow').style.display = '';
        } else {
          document.getElementById('modalRecipientCompanyRow').style.display = 'none';
        }
        document.getElementById('modalAssetType').textContent = requestData.asset_type || '-';
        document.getElementById('modalDepartment').textContent = requestData.department || '-';
        document.getElementById('modalCompany').textContent = requestData.company || '-';
        document.getElementById('modalRequestDate').textContent = requestData.request_date || '-';
        document.getElementById('modalProcessedDate').textContent = requestData.processed_date || '-';
        document.getElementById('modalStatus').innerHTML = requestData.status ? formatStatusBadge(requestData.status) : '-';
        document.getElementById('modalRequestId').value = requestData.id;

        let accountabilityData = null;
        function parseJsonField(field) {
          if (!field) return null;
          try { return JSON.parse(field); } catch (e) { return null; }
        }
        accountabilityData = parseJsonField(requestData.request_accountability) || parseJsonField(requestData.accountability) || {};

        document.getElementById('modalSpecs').textContent = accountabilityData.specs || requestData.specs || '-';
        document.getElementById('modalSerial').textContent = accountabilityData.serial_number || requestData.serial_number || '-';
        document.getElementById('modalBrandModel').textContent = [accountabilityData.brand || requestData.brand || '-', accountabilityData.model || requestData.model || '-'].filter(Boolean).join(' / ');
        document.getElementById('modalPeripherals').textContent = [accountabilityData.monitor || requestData.monitor || '-', accountabilityData.mouse || requestData.mouse || '-', accountabilityData.keyboard || requestData.keyboard || '-'].filter(Boolean).join(' / ');
        const additionalInfo = (accountabilityData.additional_info || requestData.additional_info || '').toString().trim();
        const additionalInfoRow = document.getElementById('modalAdditionalInfoRow');
        if (additionalInfo) {
          document.getElementById('modalAdditionalInfo').textContent = additionalInfo;
          if (additionalInfoRow) additionalInfoRow.style.display = '';
        } else {
          if (additionalInfoRow) additionalInfoRow.style.display = 'none';
        }
        const transferRemarks = (requestData.transfer_remarks || '').toString().trim();
        if (transferRemarks) {
          document.getElementById('modalTurnoverRemarks').textContent = transferRemarks;
          document.getElementById('modalTurnoverRemarksRow').style.display = '';
        } else {
          document.getElementById('modalTurnoverRemarksRow').style.display = 'none';
        }
        document.getElementById('modalRemarks').textContent = accountabilityData.remarks || requestData.remarks || '-';

        // Show request images when there's no accountability snapshot
        function isNonEmptyObject(obj) {
          if (!obj) return false;
          for (var k in obj) {
            if (!Object.prototype.hasOwnProperty.call(obj, k)) continue;
            var v = obj[k];
            if (Array.isArray(v)) { if (v.length) return true; continue; }
            if (v !== null && v !== undefined && String(v).trim() !== '') return true;
          }
          return false;
        }
        var hasAccountability = isNonEmptyObject(accountabilityData);
        var requestImg = (requestData.request_image || '').toString().trim();
        var bossImg = (requestData.boss_approval_image || '').toString().trim();
        var acctSection = document.getElementById('modalAccountabilitySection');
        var imgsSection = document.getElementById('modalImagesSection');
        var requestImageRow = document.getElementById('modalRequestImageRow');
        var requestUploadRow = document.getElementById('modalRequestUploadRow');
        var requestImageRequestId = document.getElementById('modalRequestImageRequestId');
        var requestPreview = document.getElementById('modalRequestPreview');
        var requestCard = document.getElementById('modalRequestCard');
        var approvalImageRow = document.getElementById('modalBossApprovalImageRow');
        var approvalUploadRow = document.getElementById('modalBossApprovalUploadRow');
        var approvalRequestId = document.getElementById('modalApprovalRequestId');
        var approvalPreview = document.getElementById('modalApprovalPreview');
        var approvalCard = document.getElementById('modalApprovalCard');

        if (requestImageRequestId) {
          requestImageRequestId.value = requestData.id || '';
        }
        if (approvalRequestId) {
          approvalRequestId.value = requestData.id || '';
        }

        if (imgsSection) {
          imgsSection.style.display = '';
        }
        if (acctSection) {
          acctSection.style.display = hasAccountability ? '' : 'none';
        }

        if (requestImg) {
          var reqImgEl = document.getElementById('modalRequestImage');
          if (reqImgEl) reqImgEl.src = requestImg;
          if (requestImageRow) requestImageRow.style.display = '';
          if (requestUploadRow) requestUploadRow.style.display = 'none';
        } else {
          if (requestImageRow) requestImageRow.style.display = 'none';
          if (requestUploadRow) requestUploadRow.style.display = '';
          if (requestPreview) requestPreview.innerHTML = '<div class="upload-preview-placeholder">No request letter selected yet</div>';
          if (requestCard) requestCard.classList.remove('selected');
        }

        if (bossImg) {
          if (approvalImageRow) approvalImageRow.style.display = '';
          if (approvalUploadRow) approvalUploadRow.style.display = 'none';
          var bossImgEl = document.getElementById('modalBossApprovalImage');
          if (bossImgEl) bossImgEl.src = bossImg;
        } else {
          if (approvalImageRow) approvalImageRow.style.display = 'none';
          if (approvalUploadRow) approvalUploadRow.style.display = '';
          if (approvalPreview) approvalPreview.innerHTML = '<div class="upload-preview-placeholder">No approval image selected yet</div>';
          if (approvalCard) approvalCard.classList.remove('selected');
        }

        // Preserve current modal data for the modal state.
        window.currentModalRequestData = requestData;

        const openAcctBtn = document.getElementById('openAccountabilityBtn');
        if (openAcctBtn) {
          if (['Processed', 'Done'].includes(requestData.status)) {
            openAcctBtn.style.display = 'inline-flex';
          } else {
            openAcctBtn.style.display = 'none';
          }
        }

        // Show modal
        modal.classList.add('visible');
        requestAnimationFrame(function() {
          modal.classList.add('visible');
        });
      }

      // Open Accountability section and populate form
      function openAccountability(requestData) {
        if (!requestData || !requestData.id) return;
        // close profile modal if open
        closeProfileModal();

        // populate basic fields immediately (request-level fields)
        document.getElementById('accountabilityRequestId').value = requestData.id || '';
        document.getElementById('acctEmployeeName').value = requestData.employee_name || '';
        document.getElementById('acctAssetType').value = requestData.asset_type || '';
        document.getElementById('acctDepartment').value = requestData.department || '';
        document.getElementById('acctCompany').value = requestData.company || '';
        document.getElementById('acctRequestDate').value = requestData.request_date || '';
        document.getElementById('acctProcessedDate').value = requestData.processed_date || '';

        // helper to apply parsed accountability object to fields
        function applyAcct(acct) {
          document.getElementById('acctSpecs').value = (acct && acct.specs) ? acct.specs : '';
          document.getElementById('acctSerial').value = (acct && acct.serial_number) ? acct.serial_number : '';
          document.getElementById('acctBrand').value = (acct && acct.brand) ? acct.brand : '';
          document.getElementById('acctModel').value = (acct && acct.model) ? acct.model : '';
          document.getElementById('acctMonitor').value = (acct && acct.monitor) ? acct.monitor : '';
          document.getElementById('acctMouse').value = (acct && acct.mouse) ? acct.mouse : '';
          document.getElementById('acctKeyboard').value = (acct && acct.keyboard) ? acct.keyboard : '';
          document.getElementById('acctAdditionalInfo').value = (acct && acct.additional_info) ? acct.additional_info : '';
          document.getElementById('acctRemarks').value = (acct && acct.remarks) ? acct.remarks : '';

          var others = (acct && Array.isArray(acct.others)) ? acct.others : [];
          var panel = document.getElementById('othersPanel');
          var inputs = panel.querySelectorAll('input[type="checkbox"][name="others[]"]');
          inputs.forEach(function(chk) { chk.checked = others.indexOf(chk.value) !== -1; });
        }

        function openAccountabilityAndSwitch(acctObj) {
          applyAcct(acctObj);
          switchSection('accountability');
          saveAccountabilityState();
          updateAccountabilitySaveButton();
        }

        if (requestData.accountability) {
          var acctObj = null;
          try { acctObj = JSON.parse(requestData.accountability); } catch (e) { acctObj = null; }
          openAccountabilityAndSwitch(acctObj);
          return;
        }

        // otherwise fetch from server
        var fd = new FormData();
        fd.append('action', 'fetch_accountability');
        fd.append('request_id', requestData.id);

        fetch('index.php', { method: 'POST', body: fd })
          .then(function(res) { return res.json(); })
          .then(function(data) {
            var acctObj = null;
            if (data && data.success && data.row) {
              // ensure request is Processed or Done
              if (!['Processed', 'Done'].includes(data.row.status || '')) {
                alert('Accountability is available only for requests with status "Processed" or "Done".');
                switchSection('processed-requests');
                return;
              }
              if (data.row.accountability) {
                try { acctObj = JSON.parse(data.row.accountability); } catch (e) { acctObj = null; }
              }
            } else if (data && data.row && !['Processed', 'Done'].includes(data.row.status || '')) {
              alert('Accountability is available only for requests with status "Processed" or "Done".');
              switchSection('processed-requests');
              return;
            }
            applyAcct(acctObj);
            switchSection('accountability');
          })
          .catch(function() {
            // on error, still open empty accountability
            applyAcct(null);
            switchSection('accountability');
          });
      }

      function getAccountabilityState() {
        var requestId = document.getElementById('accountabilityRequestId').value;
        if (!requestId) return null;
        var others = Array.from(document.querySelectorAll('#othersPanel input[type="checkbox"][name="others[]"]:checked')).map(function(chk){ return chk.value; });
        return {
          request_id: requestId,
          employee_name: document.getElementById('acctEmployeeName').value || '',
          asset_type: document.getElementById('acctAssetType').value || '',
          department: document.getElementById('acctDepartment').value || '',
          company: document.getElementById('acctCompany').value || '',
          request_date: document.getElementById('acctRequestDate').value || '',
          processed_date: document.getElementById('acctProcessedDate').value || '',
          specs: document.getElementById('acctSpecs').value || '',
          serial_number: document.getElementById('acctSerial').value || '',
          brand: document.getElementById('acctBrand').value || '',
          model: document.getElementById('acctModel').value || '',
          monitor: document.getElementById('acctMonitor').value || '',
          mouse: document.getElementById('acctMouse').value || '',
          keyboard: document.getElementById('acctKeyboard').value || '',
          others: others,
          additional_info: document.getElementById('acctAdditionalInfo').value || '',
          remarks: document.getElementById('acctRemarks').value || ''
        };
      }

      function saveAccountabilityState() {
        var state = getAccountabilityState();
        if (!state) return;
        localStorage.setItem('accountabilityEntryState', JSON.stringify(state));
      }

      function loadAccountabilityFormState() {
        var raw = localStorage.getItem('accountabilityEntryState');
        if (!raw) return;
        try {
          var state = JSON.parse(raw);
          if (!state || !state.request_id) return;
          document.getElementById('accountabilityRequestId').value = state.request_id;
          document.getElementById('acctEmployeeName').value = state.employee_name || '';
          document.getElementById('acctAssetType').value = state.asset_type || '';
          document.getElementById('acctDepartment').value = state.department || '';
          document.getElementById('acctCompany').value = state.company || '';
          document.getElementById('acctRequestDate').value = state.request_date || '';
          document.getElementById('acctProcessedDate').value = state.processed_date || '';
          document.getElementById('acctSpecs').value = state.specs || '';
          document.getElementById('acctSerial').value = state.serial_number || '';
          document.getElementById('acctBrand').value = state.brand || '';
          document.getElementById('acctModel').value = state.model || '';
          document.getElementById('acctMonitor').value = state.monitor || '';
          document.getElementById('acctMouse').value = state.mouse || '';
          document.getElementById('acctKeyboard').value = state.keyboard || '';
          document.getElementById('acctAdditionalInfo').value = state.additional_info || '';
          document.getElementById('acctRemarks').value = state.remarks || '';

          var panel = document.getElementById('othersPanel');
          if (panel) {
            var inputs = panel.querySelectorAll('input[type="checkbox"][name="others[]"]');
            inputs.forEach(function(chk) {
              chk.checked = Array.isArray(state.others) && state.others.indexOf(chk.value) !== -1;
            });
            updateOthersToggleLabel();
          }
          updateAccountabilitySaveButton();
        } catch (e) {
          console.error('Failed to restore accountability state', e);
        }
      }

      function updateAccountabilitySaveButton() {
        var form = document.getElementById('accountabilityForm');
        var button = document.getElementById('saveAccountabilityButton');
        if (!form || !button) return;
        button.disabled = !form.checkValidity();
      }

      // Others dropdown behavior
      function updateOthersToggleLabel() {
        var panel = document.getElementById('othersPanel');
        var inputs = panel.querySelectorAll('input[type="checkbox"][name="others[]"]');
        var selected = [];
        inputs.forEach(function(chk){ if (chk.checked) selected.push(chk.value); });
        var btn = document.getElementById('othersToggle');
        btn.textContent = selected.length ? (selected.join(', ')) : 'Select other items';
      }

      document.addEventListener('click', function(e){
        var panel = document.getElementById('othersPanel');
        var toggle = document.getElementById('othersToggle');
        if (!panel || !toggle) return;
        if (toggle.contains(e.target)) {
          panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
          return;
        }
        if (!panel.contains(e.target) && e.target !== toggle) {
          panel.style.display = 'none';
        }
      });

      // update label when checkboxes change
      document.addEventListener('change', function(e){
        if (e.target && e.target.name === 'others[]') {
          updateOthersToggleLabel();
        }
        if (e.target && e.target.name === 'return_reasons[]' && e.target.id === 'returnReasonOther') {
          var otherGroup = document.getElementById('transferReasonOtherGroup');
          if (!otherGroup) return;
          otherGroup.style.display = e.target.checked ? 'block' : 'none';
        }
      });

      function closeProfileModal() {
        const modal = document.getElementById('profileModal');
        modal.classList.remove('visible');
      }

      function openImageModal(imageSrc) {
        const overlay = document.getElementById('imageModalOverlay');
        const image = document.getElementById('imageModalImage');
        image.src = imageSrc;
        overlay.classList.add('visible');
      }


      function closeImageModal(event) {
        if (event && event.target !== event.currentTarget) {
          return;
        }
        document.getElementById('imageModalOverlay').classList.remove('visible');
      }

      function openTransferModal(requestId, actionType) {
        var overlay = document.getElementById('transferModalOverlay');
        if (!overlay) return;

        document.getElementById('transferRequestId').value = requestId;
        document.getElementById('transferActionType').value = actionType;
        document.getElementById('transferActionLabel').textContent = actionType === 'return' ? 'Asset Return' : 'Turn Over';
        var transferScopeEl = document.getElementById('transferScope');
        if (transferScopeEl) transferScopeEl.value = 'asset_only';
        document.getElementById('transferRecipientName').value = '';
        document.getElementById('transferRecipientCompany').value = '';
        document.getElementById('transferDestination').value = 'Storage';
        document.getElementById('transferReturnType').value = 'Resigned';
        document.getElementById('transferAssetCondition').value = 'Good';
        document.querySelectorAll('input[name="return_reasons[]"]').forEach(function(chk){ chk.checked = false; });
        document.getElementById('transferReasonOtherText').value = '';
        document.getElementById('transferReasonOtherGroup').style.display = 'none';
        document.getElementById('transferNotes').value = '';
        document.getElementById('transferNotes').placeholder = actionType === 'return' ? 'Enter return remarks' : 'Enter additional turnover remarks';

        var recipientNameGroup = document.getElementById('transferRecipientNameGroup');
        var recipientCompanyGroup = document.getElementById('transferRecipientCompanyGroup');
        var destinationGroup = document.getElementById('transferDestinationGroup');
        var fixedNoteGroup = document.getElementById('transferFixedNoteGroup');
        var transferRecipientName = document.getElementById('transferRecipientName');
        var transferRecipientCompany = document.getElementById('transferRecipientCompany');

        var transferTypeGroup = document.getElementById('transferTypeGroup');
        var transferConditionGroup = document.getElementById('transferConditionGroup');
        var transferReasonsGroup = document.getElementById('transferReasonsGroup');
        var transferReasonOtherGroup = document.getElementById('transferReasonOtherGroup');

        if (actionType === 'turnover') {
          recipientNameGroup.style.display = 'block';
          recipientCompanyGroup.style.display = 'block';
          destinationGroup.style.display = 'none';
          transferTypeGroup.style.display = 'none';
          transferConditionGroup.style.display = 'none';
          transferReasonsGroup.style.display = 'none';
          transferReasonOtherGroup.style.display = 'none';
          fixedNoteGroup.style.display = 'block';
          document.getElementById('transferTurnoverDocGroup').style.display = 'block';
          document.getElementById('transferReturnDocGroup').style.display = 'none';
          document.getElementById('transferFixedNote').textContent = 'Turned over by previous owner';
          transferRecipientName.required = true;
          transferRecipientCompany.required = true;
        } else {
          recipientNameGroup.style.display = 'none';
          recipientCompanyGroup.style.display = 'none';
          // Do not show return destination for Asset Return (keeps form minimal)
          destinationGroup.style.display = 'none';
          transferTypeGroup.style.display = 'block';
          transferConditionGroup.style.display = 'block';
          transferReasonsGroup.style.display = 'block';
          transferReasonOtherGroup.style.display = 'none';
          fixedNoteGroup.style.display = 'none';
          document.getElementById('transferTurnoverDocGroup').style.display = 'none';
          document.getElementById('transferReturnDocGroup').style.display = 'block';
          transferRecipientName.required = false;
          transferRecipientCompany.required = false;
        }

        overlay.classList.add('visible');
      }

      function closeTransferModal() {
        var overlay = document.getElementById('transferModalOverlay');
        if (!overlay) return;
        overlay.classList.remove('visible');
      }

      function formatStatusSlug(status) {
        if (!status) return 'default';
        const normalized = status.toString().trim().toLowerCase();
        const map = {
          'waiting for request letter': 'waiting',
          'for approval': 'approval',
          'for approval (boss)': 'approval',
          'purchasing': 'purchasing',
          'waiting for cheque': 'cheque',
          'cheque (for release)': 'cheque',
          'cheque': 'cheque',
          'for pick up': 'pickup',
          'processed': 'processed',
          'done': 'done',
          'returned': 'processed',
          'turned over': 'processed'
        };
        return map[normalized] || 'default';
      }

      function formatStatusBadge(status) {
        const slug = formatStatusSlug(status);
        const label = String(status || '').trim() || '-';
        return `<span class="status-pill status-${slug}">${label}</span>`;
      }

      function bindModalImagePreview(inputId, previewId, labelText = 'Preview ready to submit.') {
        const input = document.getElementById(inputId);
        const preview = document.getElementById(previewId);
        if (!input || !preview) return;

        input.addEventListener('change', function() {
          const file = input.files[0];
          if (file && file.type.startsWith('image/')) {
            const imageUrl = URL.createObjectURL(file);
            preview.innerHTML = `
              <div class="upload-preview-image">
                <div class="mb-2"><button type="button" class="image-preview-btn" onclick="openImageModal('${imageUrl}')"><img src="${imageUrl}" alt="Upload preview" style="max-width: 100%; max-height: 200px; border-radius: 8px; object-fit: contain; cursor: pointer;" /></button></div>
              </div>
              <div class="upload-preview-meta">${labelText}</div>
            `;
          } else {
            preview.innerHTML = '<div class="upload-preview-placeholder">No image selected yet</div>';
          }
        });
      }

      // Compatibility wrapper for older code paths that call bindApprovalImagePreview
      function bindApprovalImagePreview(inputId, previewId, labelText = 'Approval image ready to submit.') {
        return bindModalImagePreview(inputId, previewId, labelText);
      }


      // Close profile or transfer modal when clicking outside
      document.addEventListener('click', function(event) {
        const profileModal = document.getElementById('profileModal');
        const transferModal = document.getElementById('transferModalOverlay');

        if (profileModal && event.target === profileModal) {
          closeProfileModal();
        }
        if (transferModal && event.target === transferModal) {
          closeTransferModal();
        }
      });

      // Close modal with Escape key
      document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
          closeProfileModal();
          if (typeof closePrintModal === 'function') {
            closePrintModal();
          }
          closeImageModal();
        }
      });

      document.addEventListener('DOMContentLoaded', function() {
        try {
          var params = new URLSearchParams(window.location.search);
          if (params.get('open_accountability')) {
            window.history.replaceState({}, document.title, window.location.pathname);
          }
        } catch (e) {
          // ignore
        }

        // Bind view buttons that carry base64-encoded JSON in data-request
        function parseDataRequest(data) {
          if (!data) return null;
          try {
            return JSON.parse(atob(data));
          } catch (e) {
            try {
              // handle UTF-8 properly: atob -> percent-encoding -> decode
              var bin = atob(data);
              var utf8 = decodeURIComponent(escape(bin));
              return JSON.parse(utf8);
            } catch (e2) {
              console.error('Failed to decode base64 request payload', e, e2);
              return null;
            }
          }
        }

        document.querySelectorAll('.view-btn').forEach(function(btn) {
          if (btn._boundViewBtn) return;
          btn._boundViewBtn = true;
          btn.addEventListener('click', function(e) {
            var id = btn.getAttribute('data-id');
            var data = btn.getAttribute('data-request');
            var fallback = parseDataRequest(data);

            if (!id) {
              if (fallback) {
                try { openProfileModal(fallback); } catch (err) { console.error('openProfileModal threw an error', err); }
              } else {
                console.warn('view-btn clicked but no data-id or valid data-request present');
              }
              return;
            }

            var fd = new FormData();
            fd.append('action', 'fetch_request');
            fd.append('request_id', id);
            fetch('index.php', { method: 'POST', body: fd })
              .then(function(res){ return res.json(); })
              .then(function(data){
                if (data && data.success && data.row) {
                  try { openProfileModal(data.row); } catch (err) { console.error('openProfileModal error after fetch', err); }
                } else if (fallback) {
                  try { openProfileModal(fallback); } catch (err) { console.error('openProfileModal threw an error', err); }
                } else {
                  console.warn('fetch_request returned no row for id', id, data);
                }
              })
              .catch(function(err){
                console.error('fetch_request failed', err);
                if (fallback) {
                  try { openProfileModal(fallback); } catch (err) { console.error('openProfileModal threw an error', err); }
                }
              });
          });
        });
      });
    </script>

    <div id="transferModalOverlay" class="modal-overlay">
      <div class="modal-content">
        <div class="modal-header">
          <div>
            <h3 class="m-0">Transfer Action</h3>
            <p class="text-muted small mb-0">Record return or turnover activity for this accountability entry.</p>
          </div>
          <button type="button" class="modal-close-btn" onclick="closeTransferModal()">&times;</button>
        </div>
            <div class="modal-body">
              <form method="post" action="index.php" id="transferForm" enctype="multipart/form-data">
            <input type="hidden" name="action" value="save_transfer">
            <input type="hidden" name="request_id" id="transferRequestId" value="">
            <input type="hidden" name="transfer_action" id="transferActionType" value="">

            <div class="mb-3">
              <label class="form-label">Action</label>
              <p id="transferActionLabel" class="mb-0 text-white"></p>
            </div>

            <div class="mb-3">
              <label class="form-label">Transfer Scope</label>
              <select class="form-select" name="transfer_scope" id="transferScope">
                <option value="asset_only">Asset only</option>
              </select>
            </div>

            <div class="mb-3" id="transferRecipientNameGroup" style="display:none;">
              <label class="form-label">Recipient Name</label>
              <input type="text" class="form-control" name="recipient_name" id="transferRecipientName" placeholder="Enter recipient name" />
            </div>

            <div class="mb-3" id="transferRecipientCompanyGroup" style="display:none;">
              <label class="form-label">Recipient Company</label>
              <input type="text" class="form-control" name="recipient_company" id="transferRecipientCompany" placeholder="Enter recipient company" />
            </div>

            <div class="mb-3" id="transferDestinationGroup" style="display:none;">
              <label class="form-label">Return Destination</label>
              <input type="text" class="form-control" name="return_destination" id="transferDestination" placeholder="Storage" value="Storage" />
            </div>

            <div class="mb-3" id="transferFixedNoteGroup" style="display:none;">
              <label class="form-label">Note</label>
              <p id="transferFixedNote" class="mb-0 text-white"></p>
            </div>

            <div class="mb-3" id="transferTypeGroup" style="display:none;">
              <label class="form-label">Return Type</label>
              <select class="form-select" name="return_type" id="transferReturnType" required>
                <option value="Resigned">Resigned</option>
                <option value="Non-Resigned">Non-Resigned</option>
              </select>
            </div>

            <div class="mb-3" id="transferConditionGroup" style="display:none;">
              <label class="form-label">Asset Condition</label>
              <select class="form-select" name="asset_condition" id="transferAssetCondition">
                <option value="Good">Good</option>
                <option value="Fair">Fair</option>
                <option value="Poor">Poor</option>
              </select>
            </div>

            <div class="mb-3" id="transferReasonsGroup" style="display:none;">
              <label class="form-label">Reason for Return</label>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="return_reasons[]" id="returnReasonProject" value="Project Completion" />
                <label class="form-check-label" for="returnReasonProject">Project Completion</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="return_reasons[]" id="returnReasonUpgrade" value="Asset Upgrade/Replacement" />
                <label class="form-check-label" for="returnReasonUpgrade">Asset Upgrade/Replacement</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="return_reasons[]" id="returnReasonMaintenance" value="Routing Maintenance" />
                <label class="form-check-label" for="returnReasonMaintenance">Routing Maintenance</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="return_reasons[]" id="returnReasonMalfunction" value="Equipment Malfunction" />
                <label class="form-check-label" for="returnReasonMalfunction">Equipment Malfunction</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="return_reasons[]" id="returnReasonOther" value="Other" />
                <label class="form-check-label" for="returnReasonOther">Other</label>
              </div>
            </div>
            <div class="mb-3" id="transferReasonOtherGroup" style="display:none;">
              <label class="form-label">Other reason</label>
              <input type="text" class="form-control" name="return_reason_other" id="transferReasonOtherText" placeholder="Describe other reason" />
            </div>
            <div class="mb-3" id="transferReturnDocGroup" style="display:none;">
              <label class="form-label">Return Document (image)</label>
              <input type="file" class="form-control" name="return_document" id="transferReturnDocument" accept="image/*" />
            </div>

            <div class="mb-3" id="transferTurnoverDocGroup" style="display:none;">
              <label class="form-label">Turnover Document (image)</label>
              <input type="file" class="form-control" name="turnover_document" id="transferTurnoverDocument" accept="image/*" />
            </div>

            <div class="mb-3">
              <label class="form-label">Remarks</label>
              <textarea class="form-control" name="notes" id="transferNotes" rows="3" placeholder="Enter notes or transfer details"></textarea>
            </div>

            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-primary">Confirm Transfer</button>
              <button type="button" class="btn btn-outline-light" onclick="closeTransferModal()">Cancel</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  
<script>
(function () {
  var root = document.documentElement;
  var btn = document.getElementById('themeToggle');
  var saved = null;
  try { saved = localStorage.getItem('app-theme'); } catch (e) {}
  function apply(theme) {
    root.setAttribute('data-theme', theme);
    btn.textContent = theme === 'dark' ? '☀️ ' + (window.t ? window.t('Light') : 'Light') : '🌙 ' + (window.t ? window.t('Dark') : 'Dark');
  }
  apply(saved === 'light' ? 'light' : 'dark');
  btn.addEventListener('click', function () {
    var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    apply(next);
    try { localStorage.setItem('app-theme', next); } catch (e) {}
  });
})();
</script>
<?php require_once __DIR__ . '/i18n.php'; echo i18n_apply(); ?>
<?= company_picker_assets() ?>
</body>
</html>

