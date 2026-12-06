<?php
// admin/manage_projects.php

require_once '../includes/db.php';
require_once '../includes/helpers.php';
require_once 'auth.php';

if (!isset($pdo)) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Datenbankverbindung nicht verfügbar.</p><a href='manage_pages.php' class='admin-btn'>Zurück</a></div>");
}

// === AJAX HANDLER: PROJEKT SPEICHERN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_project') {
    header('Content-Type: application/json');

    $title = trim($_POST['title'] ?? '');
    $slug = trim($_POST['slug'] ?? '');
    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower($slug));
    $slug = preg_replace('/-+/', '-', $slug);
    $slug = trim($slug, '-');

    $description = trim($_POST['description'] ?? '');
    $video_url = trim($_POST['video_url'] ?? '');
    $is_visible = isset($_POST['is_visible']) ? 1 : 0;
    $is_featured = isset($_POST['is_featured']) ? 1 : 0;

    // Neue Media-Felder
    $cover_image_id = !empty($_POST['cover_image_id']) ? (int)$_POST['cover_image_id'] : null;
    $gallery_json = !empty($_POST['gallery_json']) ? $_POST['gallery_json'] : '[]';

    $roles = $_POST['credit_role'] ?? [];
    $names = $_POST['credit_name'] ?? [];
    $credits = [];

    for ($i = 0; $i < count($roles); $i++) {
        if (!empty(trim($roles[$i])) || !empty(trim($names[$i]))) {
            $credits[] = ['role' => trim($roles[$i]), 'name' => trim($names[$i])];
        }
    }
    $credits_json = json_encode($credits, JSON_UNESCAPED_UNICODE);

    try {
        if (!empty($_POST['update_id'])) {
            $update_id = (int)$_POST['update_id'];
            $stmt = $pdo->prepare("UPDATE projects SET title = ?, slug = ?, description = ?, credits = ?, video_url = ?, is_visible = ?, is_featured = ?, cover_image_id = ?, gallery_json = ? WHERE id = ?");
            $stmt->execute([$title, $slug, $description, $credits_json, $video_url, $is_visible, $is_featured, $cover_image_id, $gallery_json, $update_id]);
            echo json_encode(['success' => true, 'message' => 'Projekt aktualisiert!']);
        } else {
            $stmt = $pdo->prepare("INSERT INTO projects (title, slug, description, credits, video_url, is_visible, is_featured, cover_image_id, gallery_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$title, $slug, $description, $credits_json, $video_url, $is_visible, $is_featured, $cover_image_id, $gallery_json]);
            echo json_encode(['success' => true, 'message' => 'Projekt gespeichert!']);
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) echo json_encode(['success' => false, 'message' => 'Dieser Titel oder URL-Slug existiert bereits!']);
        else echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// === AJAX HANDLER: PROJEKT ABRUFEN (GET) ===
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_project') {
    header('Content-Type: application/json');
    $id = (int)$_GET['id'];

    $stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
    $stmt->execute([$id]);
    $project = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($project) {
        // Wir brauchen hier keine zweite Query mehr, da IDs bereits im JSON/Cover-Feld liegen!
        echo json_encode(['success' => true, 'data' => $project]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Projekt nicht gefunden.']);
    }
    exit;
}

// === AJAX HANDLER: PROJEKT LÖSCHEN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_project') {
    header('Content-Type: application/json');
    try {
        // Medien werden NICHT gelöscht (sie liegen zentral), nur die Verknüpfung (das Projekt)
        $pdo->prepare("DELETE FROM projects WHERE id = ?")->execute([(int)$_POST['id']]);
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// === AJAX HANDLER: STATUS TOGGLE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
    header('Content-Type: application/json');
    $id = (int)$_POST['id'];
    $field = $_POST['field'];

    // Sicherheits-Whitelist: Nur diese beiden Felder dürfen verändert werden
    if (!in_array($field, ['is_visible', 'is_featured'])) {
        echo json_encode(['success' => false, 'message' => 'Ungültiges Feld.']);
        exit;
    }

    try {
        // Wert umkehren (0 wird 1, 1 wird 0)
        $stmt = $pdo->prepare("UPDATE projects SET $field = NOT $field WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// DATEN ABRUFEN FÜR TABELLE
$stmt = $pdo->query("
    SELECT p.*, m.filename as cover_filename 
    FROM projects p 
    LEFT JOIN media m ON p.cover_image_id = m.id 
    ORDER BY p.id DESC
");
$projects = $stmt->fetchAll();

include 'includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Projekt-Verwaltung (Portfolio)</h1>
            <p class="td-muted" style="margin-top: 5px;">Hier verwaltest du deine Filme.</p>
        </div>
    </header>

    <div class="card mt-30">
        <?php if (count($projects) > 0): ?>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Cover</th>
                            <th>Titel</th>
                            <th>Beschreibung</th>
                            <th class="td-right">Visible</th>
                            <th class="td-right">Aktion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($projects as $project): ?>
                            <tr class="clickable-row" onclick="openModal(<?php echo $project['id']; ?>)">
                                <td>
                                    <?php if ($project['cover_filename']): ?>
                                        <img src="../uploads/media/<?php echo htmlspecialchars($project['cover_filename']); ?>" class="admin-thumbnail" style="width: 60px; height: 40px; object-fit: cover; border-radius: 4px;">
                                    <?php else: ?>
                                        <div class="admin-thumbnail-placeholder" style="display:flex; justify-content:center; align-items:center; background:var(--navy); border:1px solid rgba(255,255,255,0.1); width: 60px; height: 40px; border-radius: 4px;">-</div>
                                    <?php endif; ?>
                                </td>
                                <td class="td-bold">
                                    <span class="admin-star-toggle <?php echo $project['is_featured'] ? 'active' : ''; ?>"
                                        onclick="event.stopPropagation(); toggleProjectStatus(<?php echo $project['id']; ?>, 'is_featured', this)"
                                        title="Als Selected Cut markieren/entfernen">
                                        ★
                                    </span>
                                    <?php echo htmlspecialchars($project['title']); ?>
                                </td>
                                <td class="text-sm td-muted"><?php echo htmlspecialchars(truncate_text($project['description'] ?? '', 80, '...')); ?></td>
                                <td class="td-right status">
                                    <span class="admin-badge <?php echo $project['is_visible'] ? 'admin-badge-online' : 'admin-badge-draft'; ?>"
                                        style="cursor: pointer; transition: 0.2s;"
                                        onclick="event.stopPropagation(); toggleProjectStatus(<?php echo $project['id']; ?>, 'is_visible', this)"
                                        title="Status ändern">
                                        <?php echo $project['is_visible'] ? 'Online' : 'Entwurf'; ?>
                                    </span>
                                </td>
                                <td class="td-right actions">
                                    <button class="admin-btn-delete" onclick="event.stopPropagation(); deleteProject(<?php echo $project['id']; ?>);">Löschen</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="empty-state-text">Noch keine Projekte vorhanden.</p>
        <?php endif; ?>
    </div>

    <div class="fab-button" onclick="openModal('new')">+</div>

    <!-- MODAL FORMULAR -->
    <div class="admin-modal" id="projectModal">
        <div class="modal-content">
            <span class="modal-close" onclick="closeModal()">✕</span>
            <h2 id="modalTitle" class="admin-page-title">Neues Projekt</h2>

            <form id="projectForm" onsubmit="event.preventDefault(); saveProject();">
                <input type="hidden" name="project_id" id="projectId">

                <input type="hidden" name="cover_image_id" id="formCoverImageId">
                <input type="hidden" name="gallery_json" id="formGalleryJson">

                <div class="admin-form-group">
                    <label class="admin-label">Projekttitel</label>
                    <input type="text" name="title" id="formTitle" class="admin-input" required>
                </div>
                <div class="admin-form-group">
                    <label class="admin-label">URL (Slug)</label>
                    <input type="text" name="slug" id="formSlug" class="admin-input" required>
                </div>

                <div class="admin-form-row">
                    <div class="admin-form-col">
                        <label class="admin-label">Kurzbeschreibung</label>
                        <textarea name="description" id="formDesc" rows="4" class="admin-input" required></textarea>
                    </div>
                    <div class="admin-form-col">
                        <label class="admin-label">Credits</label>
                        <div id="creditContainer"></div>
                        <button type="button" class="admin-btn-outline mt-10" onclick="addCredit()">+ Credit hinzufügen</button>
                    </div>
                </div>
                <div class="admin-form-group">
                    <label class="admin-label">Video URL (YouTube/Vimeo)</label>
                    <input type="url" name="video_url" id="formVideo" class="admin-input">
                </div>

                <div class="admin-form-row" style="margin-top: 20px;">
                    <div class="admin-form-col">
                        <div class="admin-form-group admin-toggle-group">
                            <label class="admin-toggle-label">
                                <input type="checkbox" name="is_visible" id="formVisible" value="1" class="admin-toggle-checkbox">
                                Projekt veröffentlichen
                            </label>
                        </div>
                    </div>
                    <div class="admin-form-col">
                        <div class="admin-form-group admin-toggle-group">
                            <label class="admin-toggle-label">
                                <input type="checkbox" name="is_featured" id="formFeatured" value="1" class="admin-toggle-checkbox">
                                Als "Selected Cut" hervorheben
                            </label>
                        </div>
                    </div>
                </div>
                <div class="admin-form-group">
                    <label class="admin-label">Projekt-Medien (Galerie & Cover)</label>
                    <div style="margin-bottom: 15px;">
                        <button type="button" class="admin-btn-outline" onclick="openMediaManager({ 
                            mode: 'multiple', 
                            selected: JSON.parse(document.getElementById('formGalleryJson').value || '[]'), 
                            onSelect: setGalleryImages 
                        })">+ Bilder aus Medienbibliothek wählen</button>
                    </div>
                    <div class="admin-gallery-grid" id="projectGalleryGrid"></div>
                </div>
                <div class="form-actions-right mt-30">
                    <button type="button" class="admin-btn admin-btn-secondary" onclick="closeModal()">Abbrechen</button>
                    <button type="submit" class="admin-btn ml-10" id="saveBtn">Speichern</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
include 'includes/admin_media_manager.php';
include 'includes/admin_footer.php';
?>