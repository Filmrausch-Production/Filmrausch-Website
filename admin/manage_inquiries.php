<?php
// admin/manage_inquiries.php – Backup & Verwaltung aller Kontaktformular-Anfragen
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/auth.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Datenbankverbindung nicht verfügbar.</p></div>");
}

$pdo->exec("
    CREATE TABLE IF NOT EXISTS contact_inquiries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        salutation VARCHAR(40) NOT NULL DEFAULT '',
        name VARCHAR(160) NOT NULL,
        company VARCHAR(160) NOT NULL DEFAULT '',
        email VARCHAR(200) NOT NULL,
        phone VARCHAR(80) NOT NULL DEFAULT '',
        project_type VARCHAR(80) NOT NULL DEFAULT '',
        message TEXT NOT NULL,
        status ENUM('new','read','done') NOT NULL DEFAULT 'new',
        relay_status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
        relay_http_code INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_status_created (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// === AJAX: STATUS AKTUALISIEREN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_status') {
    header('Content-Type: application/json; charset=utf-8');
    $id     = (int)($_POST['id'] ?? 0);
    $status = (string)($_POST['status'] ?? '');
    if ($id <= 0 || !in_array($status, ['new', 'read', 'done'], true)) {
        echo json_encode(['success' => false, 'message' => 'Ungültige Parameter.']);
        exit;
    }
    $pdo->prepare("UPDATE contact_inquiries SET status = ? WHERE id = ?")->execute([$status, $id]);
    echo json_encode(['success' => true, 'status' => $status]);
    exit;
}

// === AJAX: ANFRAGE LÖSCHEN (DSGVO) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_inquiry') {
    header('Content-Type: application/json; charset=utf-8');
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Ungültige ID.']);
        exit;
    }
    $pdo->prepare("DELETE FROM contact_inquiries WHERE id = ?")->execute([$id]);
    echo json_encode(['success' => true]);
    exit;
}

$filterStatus = (string)($_GET['status'] ?? 'all');
if (!in_array($filterStatus, ['all', 'new', 'read', 'done'], true)) {
    $filterStatus = 'all';
}

$counts = ['all' => 0, 'new' => 0, 'read' => 0, 'done' => 0];
foreach ($pdo->query("SELECT status, COUNT(*) AS cnt FROM contact_inquiries GROUP BY status")->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $st = (string)$c['status'];
    if (isset($counts[$st])) {
        $counts[$st] = (int)$c['cnt'];
    }
    $counts['all'] += (int)$c['cnt'];
}

if ($filterStatus === 'all') {
    $inquiries = $pdo->query("SELECT * FROM contact_inquiries ORDER BY created_at DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->prepare("SELECT * FROM contact_inquiries WHERE status = ? ORDER BY created_at DESC, id DESC");
    $stmt->execute([$filterStatus]);
    $inquiries = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$statusLabels = [
    'new'  => ['label' => 'Neu',      'class' => 'admin-badge-gold'],
    'read' => ['label' => 'Gelesen',  'class' => 'admin-badge-draft'],
    'done' => ['label' => 'Erledigt', 'class' => 'admin-badge-online'],
];

include 'includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Kontaktanfragen</h1>
            <p class="td-muted" style="margin-top: 6px;">Lokales Sicherheits-Backup aller über das Kontaktformular gesendeten Anfragen (zusätzlich zu Google Forms).</p>
        </div>
        <div class="table-action-group">
            <a href="manage_inquiries.php?status=all" class="<?php echo $filterStatus === 'all' ? 'admin-btn' : 'admin-btn-outline'; ?> admin-btn-small">Alle (<?php echo $counts['all']; ?>)</a>
            <a href="manage_inquiries.php?status=new" class="<?php echo $filterStatus === 'new' ? 'admin-btn' : 'admin-btn-outline'; ?> admin-btn-small">Neu (<?php echo $counts['new']; ?>)</a>
            <a href="manage_inquiries.php?status=read" class="<?php echo $filterStatus === 'read' ? 'admin-btn' : 'admin-btn-outline'; ?> admin-btn-small">Gelesen (<?php echo $counts['read']; ?>)</a>
            <a href="manage_inquiries.php?status=done" class="<?php echo $filterStatus === 'done' ? 'admin-btn' : 'admin-btn-outline'; ?> admin-btn-small">Erledigt (<?php echo $counts['done']; ?>)</a>
        </div>
    </header>

    <div class="card mt-30">
        <?php if (count($inquiries) > 0): ?>
            <div style="display: flex; flex-direction: column; gap: 14px;">
                <?php foreach ($inquiries as $inq):
                    $stKey  = (string)($inq['status'] ?? 'new');
                    $stMeta = $statusLabels[$stKey] ?? $statusLabels['new'];
                    $relay  = (string)($inq['relay_status'] ?? 'sent');
                    $dateStr = !empty($inq['created_at']) ? date('d.m.Y · H:i', strtotime((string)$inq['created_at'])) : '';
                ?>
                    <div class="inquiry-card" id="inquiryCard_<?php echo (int)$inq['id']; ?>" style="border: 1px solid rgba(255,255,255,0.09); border-radius: 8px; padding: 18px 20px; background: rgba(255,255,255,0.015);">
                        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px;">
                            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
                                <span class="admin-badge <?php echo $stMeta['class']; ?>" id="inqStatusBadge_<?php echo (int)$inq['id']; ?>"><?php echo $stMeta['label']; ?></span>
                                <strong style="color: var(--white); font-size: 1rem;">
                                    <?php echo htmlspecialchars(trim((string)$inq['salutation'] . ' ' . (string)$inq['name']), ENT_QUOTES, 'UTF-8'); ?>
                                </strong>
                                <?php if (!empty($inq['company'])): ?>
                                    <span class="td-muted" style="font-size: 0.88rem;">(<?php echo htmlspecialchars((string)$inq['company'], ENT_QUOTES, 'UTF-8'); ?>)</span>
                                <?php endif; ?>
                                <span class="admin-badge admin-badge-draft"><?php echo htmlspecialchars((string)$inq['project_type'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <span class="td-muted" style="font-size: 0.82rem;"><?php echo htmlspecialchars($dateStr, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if ($relay === 'sent'): ?>
                                    <span class="admin-badge admin-badge-online" title="Erfolgreich an Google Forms weitergeleitet">Google Forms: OK</span>
                                <?php elseif ($relay === 'failed'): ?>
                                    <span class="admin-badge" style="border: 1px solid rgba(243,156,18,0.5); color: var(--orange);" title="Google Forms war beim Versand nicht erreichbar – Anfrage ist hier lokal gesichert">Nur lokal gesichert</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div style="display: flex; flex-wrap: wrap; gap: 18px; margin-bottom: 12px; font-size: 0.88rem;">
                            <a href="mailto:<?php echo htmlspecialchars((string)$inq['email'], ENT_QUOTES, 'UTF-8'); ?>" style="color: var(--gold); text-decoration: none;">
                                <?php echo htmlspecialchars((string)$inq['email'], ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                            <?php if (!empty($inq['phone'])): ?>
                                <a href="tel:<?php echo htmlspecialchars((string)$inq['phone'], ENT_QUOTES, 'UTF-8'); ?>" style="color: rgba(232,236,239,0.85); text-decoration: none;">
                                    <?php echo htmlspecialchars((string)$inq['phone'], ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                            <?php endif; ?>
                        </div>

                        <div style="padding: 12px 14px; border-radius: 6px; background: rgba(10,17,24,0.65); border: 1px solid rgba(255,255,255,0.06); color: rgba(232,236,239,0.92); font-size: 0.92rem; line-height: 1.55; white-space: pre-wrap; margin-bottom: 14px;"><?php echo htmlspecialchars((string)$inq['message'], ENT_QUOTES, 'UTF-8'); ?></div>

                        <div class="table-action-group" style="justify-content: flex-end;">
                            <button type="button" class="admin-btn-outline admin-btn-small" onclick="setInquiryStatus(<?php echo (int)$inq['id']; ?>, 'read')">Als gelesen markieren</button>
                            <button type="button" class="admin-btn-outline admin-btn-small" onclick="setInquiryStatus(<?php echo (int)$inq['id']; ?>, 'done')">Erledigt</button>
                            <button type="button" class="admin-btn-delete admin-btn-small" onclick="deleteInquiry(<?php echo (int)$inq['id']; ?>)">Löschen</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty-state-text">Aktuell liegen keine Anfragen in dieser Ansicht vor.</p>
        <?php endif; ?>
    </div>
</div>

<script>
async function setInquiryStatus(id, status) {
    const fd = new FormData();
    fd.append('action', 'set_status');
    fd.append('id', String(id));
    fd.append('status', status);
    try {
        const resp = await fetch('manage_inquiries.php', { method: 'POST', body: fd });
        const data = await resp.json();
        if (data && data.success) {
            window.location.reload();
        }
    } catch (e) {
        console.error(e);
    }
}

function deleteInquiry(id) {
    const runDelete = async () => {
        const fd = new FormData();
        fd.append('action', 'delete_inquiry');
        fd.append('id', String(id));
        const resp = await fetch('manage_inquiries.php', { method: 'POST', body: fd });
        const data = await resp.json();
        if (data && data.success) {
            const card = document.getElementById('inquiryCard_' + id);
            if (card) card.remove();
        }
    };

    if (window.FilmrauschGuard && typeof window.FilmrauschGuard.confirmAction === 'function') {
        window.FilmrauschGuard.confirmAction({
            title: 'Anfrage endgültig löschen',
            message: 'Möchtest du diese Kontaktanfrage DSGVO-konform aus der Datenbank entfernen?',
            confirmLabel: 'Endgültig löschen',
            onConfirm: runDelete
        });
    } else {
        runDelete();
    }
}
</script>

<?php include 'includes/admin_footer.php'; ?>
