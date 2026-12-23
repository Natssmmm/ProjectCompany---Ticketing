<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../i18n.php';

// Allowed: the Accounting login, or any logged-in IT account (opened from the IT dashboard)
if (empty($_SESSION['portal_user']) || !in_array($_SESSION['portal_user'], ['ACCOUNTING', 'IT'], true)) {
    header('Location: ../landing_page.php');
    exit;
}

$success = get_flash('success');
$error = get_flash('error');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'logout') {
    session_destroy();
    header('Location: ../landing_page.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'confirm_cheque') {
    $request_id = intval($_POST['request_id'] ?? 0);
    if ($request_id > 0) {
        $pdo = get_db();
        $stmt = $pdo->prepare("SELECT status FROM requests WHERE id = ? AND created_by = ? LIMIT 1");
        $stmt->execute([$request_id, $_SESSION['user_id']]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$request) {
            flash('error', 'Request not found.');
        } elseif ($request['status'] !== 'Waiting for cheque') {
            flash('error', 'Only requests with status Waiting for cheque can be confirmed here.');
        } else {
            $update = $pdo->prepare("UPDATE requests SET status = ? WHERE id = ? AND created_by = ?");
            $update->execute(['Cheque (For Release)', $request_id, $_SESSION['user_id']]);
            if ($update->rowCount() > 0) {
                flash('success', 'Accounting confirmed. Status updated to Cheque (For Release).');
            } else {
                flash('error', 'Unable to update request status.');
            }
        }
    } else {
        flash('error', 'Invalid request selected.');
    }

    header('Location: index.php');
    exit;
}

$pdo = get_db();
$stmt = $pdo->prepare("SELECT * FROM requests WHERE status = 'Waiting for cheque' AND created_by = ? ORDER BY id DESC");
$stmt->execute([$_SESSION['user_id']]);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

$confirmedStmt = $pdo->prepare("SELECT * FROM requests WHERE status = 'Cheque (For Release)' AND created_by = ? ORDER BY id DESC");
$confirmedStmt->execute([$_SESSION['user_id']]);
$confirmed_requests = $confirmedStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accounting | TrackSphere</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="../theme.css" rel="stylesheet">
</head>
<body>
    <div id="cursorLight" class="cursor-light"></div>
    <div class="page">
        <div class="page-header">
            <div>
                <h1 class="page-title">Accounting</h1>
                <p class="page-subtitle">Review request documents before marking cheque release. Request letters and approval images are shown here so accounting has the full context.</p>
                <div class="tab-strip">
                    <button type="button" id="pendingTab" class="tab-btn active">Waiting for Cheque</button>
                    <button type="button" id="confirmedTab" class="tab-btn">Confirmed Cheque</button>
                </div>
            </div>
            <a class="btn btn-secondary" href="../index.php" style="margin-left:auto; text-decoration:none;">← Back</a>
            <?= i18n_selector() ?>
                <form method="post" style="margin-left:12px; display:flex; align-items:flex-start;">
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="btn btn-secondary">Logout</button>
            </form>
        </div>

        <?php if ($success): ?>
            <div class="flash flash-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="flash flash-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div id="pendingPanel">
            <?php if (empty($requests)): ?>
                <div class="card-notice">No accounting requests are available right now.</div>
            <?php else: ?>
                <table class="table-card">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Employee</th>
                            <th>Asset Type</th>
                            <th>Request Date</th>
                            <th>Department</th>
                            <th>Company</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requests as $request): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($request['request_code'] ?? $request['id']); ?></td>
                                <td><?php echo htmlspecialchars($request['employee_name']); ?></td>
                                <td><?php echo htmlspecialchars($request['asset_type']); ?></td>
                                <td><?php echo htmlspecialchars($request['request_date']); ?></td>
                                <td><?php echo htmlspecialchars($request['department']); ?></td>
                                <td><?php echo htmlspecialchars($request['company']); ?></td>
                                <td>
                                    <button type="button" class="btn btn-secondary view-profile-btn" data-request="<?php echo base64_encode(json_encode($request, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>">View</button>
                                    <form method="post" style="margin:0; display:inline-block;">
                                        <input type="hidden" name="action" value="confirm_cheque">
                                        <input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>">
                                        <button type="submit" class="btn btn-primary">Confirm Cheque</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div id="confirmedPanel" style="display: none;">
            <?php if (empty($confirmed_requests)): ?>
                <div class="card-notice">No confirmed cheques yet.</div>
            <?php else: ?>
                <table class="table-card">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Employee</th>
                            <th>Asset Type</th>
                            <th>Request Date</th>
                            <th>Department</th>
                            <th>Company</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($confirmed_requests as $request): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($request['request_code'] ?? $request['id']); ?></td>
                                <td><?php echo htmlspecialchars($request['employee_name']); ?></td>
                                <td><?php echo htmlspecialchars($request['asset_type']); ?></td>
                                <td><?php echo htmlspecialchars($request['request_date']); ?></td>
                                <td><?php echo htmlspecialchars($request['department']); ?></td>
                                <td><?php echo htmlspecialchars($request['company']); ?></td>
                                <td>
                                    <button type="button" class="btn btn-secondary view-profile-btn" data-request="<?php echo base64_encode(json_encode($request, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>">View</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <div id="profileModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-body">
                <input type="hidden" id="modalRequestId" value="">
                <div class="profile-section">
                    <h5 class="section-title">Request Information</h5>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">Employee Name:</span>
                            <span class="info-value" id="modalEmployeeName">-</span>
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
                    </div>
                </div>
                <div class="profile-section" id="modalImagesSection">
                    <h5 class="section-title">Request Documents</h5>
                    <div class="info-grid">
                        <div class="info-item" id="modalRequestImageRow" style="display:none;">
                            <span class="info-label">Request Letter:</span>
                            <div class="info-value"><button type="button" class="image-preview-btn" onclick="openImageModal(document.getElementById('modalRequestImage').src)"><img id="modalRequestImage" src="" alt="Request letter" style="max-width:100%; max-height:160px; border-radius:8px; object-fit:contain; cursor:pointer;" /></button></div>
                        </div>
                        <div class="info-item" id="modalBossApprovalImageRow" style="display:none;">
                            <span class="info-label">Approval Image:</span>
                            <div class="info-value"><button type="button" class="image-preview-btn" onclick="openImageModal(document.getElementById('modalBossApprovalImage').src)"><img id="modalBossApprovalImage" src="" alt="Approval image" style="max-width:100%; max-height:160px; border-radius:8px; object-fit:contain; cursor:pointer;" /></button></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="imageModalOverlay" class="image-modal-overlay" onclick="closeImageModal(event)">
      <div class="image-modal-content" onclick="event.stopPropagation()">
        <img id="imageModalImage" src="" alt="Full preview" />
      </div>
    </div>

    <script>
      document.addEventListener('DOMContentLoaded', function() {
        var flash = document.querySelector('.flash-success');
        var modal = document.getElementById('profileModal');
        var modalClose = document.getElementById('modalClose');
        var viewProfileButtons = document.querySelectorAll('.view-profile-btn');
        var pendingTab = document.getElementById('pendingTab');
        var confirmedTab = document.getElementById('confirmedTab');
        var pendingPanel = document.getElementById('pendingPanel');
        var confirmedPanel = document.getElementById('confirmedPanel');

        function openProfileModal(requestData) {
          if (!requestData) return;
          document.getElementById('modalEmployeeName').textContent = requestData.employee_name || '-';
          document.getElementById('modalAssetType').textContent = requestData.asset_type || '-';
          document.getElementById('modalDepartment').textContent = requestData.department || '-';
          document.getElementById('modalCompany').textContent = requestData.company || '-';
          document.getElementById('modalRequestDate').textContent = requestData.request_date || '-';
          document.getElementById('modalRequestId').value = requestData.id || '';

          var requestImageRow = document.getElementById('modalRequestImageRow');
          var bossApprovalRow = document.getElementById('modalBossApprovalImageRow');
          var requestImg = (requestData.request_image || '').toString().trim();
          var bossImg = (requestData.boss_approval_image || '').toString().trim();

          if (requestImg) {
            document.getElementById('modalRequestImage').src = requestImg.startsWith('http') || requestImg.startsWith('/') ? requestImg : '../' + requestImg;
            requestImageRow.style.display = '';
          } else {
            requestImageRow.style.display = 'none';
          }

          if (bossImg) {
            document.getElementById('modalBossApprovalImage').src = bossImg.startsWith('http') || bossImg.startsWith('/') ? bossImg : '../' + bossImg;
            bossApprovalRow.style.display = '';
          } else {
            bossApprovalRow.style.display = 'none';
          }

          modal.classList.add('visible');
        }

        function closeProfileModal() {
          if (!modal) return;
          modal.classList.remove('visible');
        }

        window.openImageModal = function(imageSrc) {
          var overlay = document.getElementById('imageModalOverlay');
          var image = document.getElementById('imageModalImage');
          image.src = imageSrc;
          overlay.classList.add('visible');
        };

        window.closeImageModal = function(event) {
          if (event && event.target !== event.currentTarget) {
            return;
          }
          document.getElementById('imageModalOverlay').classList.remove('visible');
        };

        function setActiveTab(tab) {
          if (tab === 'confirmed') {
            pendingPanel.style.display = 'none';
            confirmedPanel.style.display = 'block';
            pendingTab.classList.remove('active');
            confirmedTab.classList.add('active');
          } else {
            pendingPanel.style.display = 'block';
            confirmedPanel.style.display = 'none';
            pendingTab.classList.add('active');
            confirmedTab.classList.remove('active');
          }
        }

        if (pendingTab) {
          pendingTab.addEventListener('click', function() {
            setActiveTab('pending');
          });
        }

        if (confirmedTab) {
          confirmedTab.addEventListener('click', function() {
            setActiveTab('confirmed');
          });
        }

        viewProfileButtons.forEach(function(button) {
          button.addEventListener('click', function() {
            try {
              var payload = button.getAttribute('data-request');
              var requestData = JSON.parse(atob(payload));
              openProfileModal(requestData);
            } catch (e) {
              console.error('Unable to parse request data', e);
            }
          });
        });

        if (modalClose) {
          modalClose.addEventListener('click', closeProfileModal);
        }

        if (modal) {
          modal.addEventListener('click', function(event) {
            if (event.target === modal) {
              closeProfileModal();
            }
          });
        }

        if (flash) {
          setTimeout(function() {
            flash.classList.add('fadeout');
          }, 1600);
        }

        // Cursor-following light effect on title only
        var cursorLight = document.getElementById('cursorLight');
        var pageTitle = document.querySelector('.page-title');
        cursorLight.style.display = 'none';
        
        document.addEventListener('mousemove', function(e) {
          var x = e.clientX;
          var y = e.clientY;
          
          if (pageTitle) {
            var rect = pageTitle.getBoundingClientRect();
            var isOver = x >= rect.left && x <= rect.right && y >= rect.top && y <= rect.bottom;
            
            if (isOver) {
              cursorLight.style.display = 'block';
              cursorLight.style.left = (x - 80) + 'px';
              cursorLight.style.top = (y - 80) + 'px';
            } else {
              cursorLight.style.display = 'none';
            }
          }
        });
      });
    </script>
<?php require_once __DIR__ . '/../i18n.php'; echo i18n_apply('../'); ?>
</body>
</html>
