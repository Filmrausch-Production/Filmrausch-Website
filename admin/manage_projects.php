<?php
// admin/manage_projects.php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/auth.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Datenbankverbindung nicht verfügbar.</p><a href='manage_pages.php' class='admin-btn'>Zurück</a></div>");
}

// Festes Basis-Set der wichtigsten Filmformate & Genres
$base_categories = [
    'Spielfilm',
    'Kurzfilm',
    'Dokumentarfilm',
    'Imagefilm',
    'Event-Doku',
    'Aftermovie',
    'Musikvideo',
    'Kunstfilm / Experimentell',
    'Werbespot / Commercial',
    'Recruiting-Film',
];

// === AJAX HANDLER: PROJEKT SPEICHERN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_project') {
    header('Content-Type: application/json; charset=utf-8');

    $title = trim($_POST['title'] ?? '');
    $slug  = trim($_POST['slug'] ?? '');
    $slug  = preg_replace('/[^a-z0-9-]/', '-', strtolower($slug));
    $slug  = preg_replace('/-+/', '-', $slug);
    $slug  = trim($slug, '-');

    // Neue Metadaten: Entstehungsjahr, Laufzeit (Minuten), Kategorie
    $raw_year     = trim((string)($_POST['release_year'] ?? ''));
    $release_year = ($raw_year !== '' && is_numeric($raw_year) && (int)$raw_year >= 1900 && (int)$raw_year <= 2100)
        ? (int)$raw_year
        : null;

    $raw_duration = trim((string)($_POST['duration'] ?? ''));
    $duration     = ($raw_duration !== '' && is_numeric($raw_duration) && (int)$raw_duration > 0)
        ? (int)$raw_duration
        : null;

    $category_select = trim((string)($_POST['category_select'] ?? ''));
    $category_custom = trim((string)($_POST['category_custom'] ?? ''));
    $category_val    = ($category_select === '__custom__') ? $category_custom : $category_select;
    $category        = ($category_val !== '') ? truncate_text($category_val, 100, '') : null;

    $description = trim($_POST['description'] ?? '');
    $video_url   = trim($_POST['video_url'] ?? '');
    $is_visible  = isset($_POST['is_visible']) ? 1 : 0;
    $is_featured = isset($_POST['is_featured']) ? 1 : 0;

    // Medien-Felder: Cover (16:9), Poster (Hochformat) & Szenen-Galerie (JSON)
    $cover_image_id  = !empty($_POST['cover_image_id']) ? (int)$_POST['cover_image_id'] : null;
    $poster_image_id = !empty($_POST['poster_image_id']) ? (int)$_POST['poster_image_id'] : null;

    $raw_gallery = !empty($_POST['gallery_json']) ? json_decode($_POST['gallery_json'], true) : [];
    $clean_gallery = [];
    if (is_array($raw_gallery)) {
        foreach ($raw_gallery as $gId) {
            if (is_numeric($gId) && (int)$gId > 0) {
                $clean_gallery[] = (int)$gId;
            }
        }
    }
    $gallery_json = json_encode(array_values(array_unique($clean_gallery)));

    $roles   = $_POST['credit_role'] ?? [];
    $names   = $_POST['credit_name'] ?? [];
    $credits = [];

    for ($i = 0; $i < count($roles); $i++) {
        $r = trim((string)($roles[$i] ?? ''));
        $n = trim((string)($names[$i] ?? ''));
        if ($r !== '' || $n !== '') {
            $credits[] = ['role' => $r, 'name' => $n];
        }
    }
    $credits_json = json_encode($credits, JSON_UNESCAPED_UNICODE);

    try {
        if (!empty($_POST['update_id'])) {
            $update_id = (int)$_POST['update_id'];
            $stmt = $pdo->prepare("
                UPDATE projects
                SET title = ?, slug = ?, release_year = ?, duration = ?, category = ?,
                    description = ?, credits = ?, video_url = ?,
                    is_visible = ?, is_featured = ?,
                    cover_image_id = ?, poster_image_id = ?, gallery_json = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $title, $slug, $release_year, $duration, $category,
                $description, $credits_json, $video_url,
                $is_visible, $is_featured,
                $cover_image_id, $poster_image_id, $gallery_json,
                $update_id,
            ]);
            echo json_encode(['success' => true, 'message' => 'Projekt aktualisiert!']);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO projects (
                    title, slug, release_year, duration, category,
                    description, credits, video_url,
                    is_visible, is_featured,
                    cover_image_id, poster_image_id, gallery_json
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $title, $slug, $release_year, $duration, $category,
                $description, $credits_json, $video_url,
                $is_visible, $is_featured,
                $cover_image_id, $poster_image_id, $gallery_json,
            ]);
            echo json_encode(['success' => true, 'message' => 'Projekt gespeichert!']);
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            echo json_encode(['success' => false, 'message' => 'Dieser Titel oder URL-Slug existiert bereits!']);
        } else {
            error_log('[Filmrausch manage_projects save] ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Speichern des Projekts.']);
        }
    }
    exit;
}

// === AJAX HANDLER: PROJEKT ABRUFEN (GET) ===
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_project') {
    header('Content-Type: application/json; charset=utf-8');
    $id = (int)($_GET['id'] ?? 0);

    $stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
    $stmt->execute([$id]);
    $project = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($project) {
        echo json_encode(['success' => true, 'data' => $project], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(['success' => false, 'message' => 'Projekt nicht gefunden.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// === AJAX HANDLER: PROJEKT LÖSCHEN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_project') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        // Medien werden NICHT gelöscht (sie liegen zentral), nur die Verknüpfung (das Projekt)
        $pdo->prepare("DELETE FROM projects WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        error_log('[Filmrausch manage_projects delete] ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Löschen des Projekts.']);
    }
    exit;
}

// === AJAX HANDLER: STATUS TOGGLE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
    header('Content-Type: application/json; charset=utf-8');
    $id    = (int)($_POST['id'] ?? 0);
    $field = $_POST['field'] ?? '';

    if (!in_array($field, ['is_visible', 'is_featured'], true)) {
        echo json_encode(['success' => false, 'message' => 'Ungültiges Feld.']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE projects SET $field = NOT $field WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        error_log('[Filmrausch manage_projects toggle] ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Aktualisieren des Status.']);
    }
    exit;
}

// Eigene Kategorien aus bestehenden Projekten dynamisch ermitteln und mit Basis-Katalog zusammenführen
$custom_categories = [];
$base_lower        = array_map('strtolower', $base_categories);
$catStmt           = $pdo->query("SELECT DISTINCT category FROM projects WHERE category IS NOT NULL AND TRIM(category) != '' ORDER BY category ASC");
foreach ($catStmt->fetchAll(PDO::FETCH_COLUMN) as $dbCat) {
    $trimmedCat = trim((string)$dbCat);
    if ($trimmedCat !== '' && !in_array(strtolower($trimmedCat), $base_lower, true)) {
        $custom_categories[] = $trimmedCat;
    }
}

// DATEN ABRUFEN FÜR TABELLE (inkl. Poster & Cover Dateinamen)
$stmt = $pdo->query("
    SELECT p.*,
           m_cover.filename  AS cover_filename,
           m_poster.filename AS poster_filename
    FROM projects p
    LEFT JOIN media m_cover  ON p.cover_image_id  = m_cover.id
    LEFT JOIN media m_poster ON p.poster_image_id = m_poster.id
    ORDER BY p.id DESC
");
$projects = $stmt->fetchAll();

include 'includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Projekt-Verwaltung (Portfolio)</h1>
            <p class="td-muted" style="margin-top: 6px;">Hier verwaltest du deine Filme inkl. Poster, Cover, Metadaten und Szenen-Galerie.</p>
        </div>
        <button type="button" class="admin-btn" onclick="openModal('new')">+ Neues Projekt</button>
    </header>

    <div class="card mt-30">
        <?php if (count($projects) > 0): ?>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Medien</th>
                            <th>Titel &amp; Details</th>
                            <th>Beschreibung</th>
                            <th class="td-right">Status</th>
                            <th class="td-right">Aktion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($projects as $project): ?>
                            <?php
                            $metaParts = [];
                            if (!empty($project['release_year'])) {
                                $metaParts[] = (int)$project['release_year'];
                            }
                            if (!empty($project['duration'])) {
                                $metaParts[] = (int)$project['duration'] . ' Min';
                            }
                            if (!empty($project['category'])) {
                                $metaParts[] = $project['category'];
                            }
                            $metaLine   = implode(' • ', $metaParts);
                            $thumbFile  = $project['poster_filename'] ?: $project['cover_filename'];
                            ?>
                            <tr class="clickable-row" onclick="openModal(<?php echo (int)$project['id']; ?>)">
                                <td>
                                    <div style="display: flex; gap: 6px; align-items: center;">
                                        <?php if (!empty($project['poster_filename'])): ?>
                                            <img src="../uploads/media/<?php echo htmlspecialchars($project['poster_filename']); ?>" title="Poster (Hochformat)" style="width: 34px; height: 46px; object-fit: cover; border-radius: 3px; border: 1px solid rgba(223,202,155,0.3);">
                                        <?php else: ?>
                                            <div title="Kein Poster" style="display:flex; justify-content:center; align-items:center; background:var(--navy); border:1px dashed rgba(255,255,255,0.12); width: 34px; height: 46px; border-radius: 3px; font-size: 0.65rem; color: rgba(255,255,255,0.3);">3:4</div>
                                        <?php endif; ?>

                                        <?php if (!empty($project['cover_filename'])): ?>
                                            <img src="../uploads/media/<?php echo htmlspecialchars($project['cover_filename']); ?>" title="Cover (16:9)" style="width: 64px; height: 36px; object-fit: cover; border-radius: 3px; border: 1px solid rgba(255,255,255,0.15);">
                                        <?php else: ?>
                                            <div title="Kein Cover" style="display:flex; justify-content:center; align-items:center; background:var(--navy); border:1px dashed rgba(255,255,255,0.12); width: 64px; height: 36px; border-radius: 3px; font-size: 0.65rem; color: rgba(255,255,255,0.3);">16:9</div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="td-bold">
                                    <div>
                                        <span class="admin-star-toggle <?php echo $project['is_featured'] ? 'active' : ''; ?>"
                                            onclick="event.stopPropagation(); toggleProjectStatus(<?php echo (int)$project['id']; ?>, 'is_featured', this)"
                                            title="Als Selected Cut markieren/entfernen">
                                            ★
                                        </span>
                                        <?php echo htmlspecialchars($project['title']); ?>
                                    </div>
                                    <?php if ($metaLine !== ''): ?>
                                        <small style="display: block; margin-top: 4px; margin-left: 22px; font-weight: normal; color: var(--gold); opacity: 0.85;">
                                            <?php echo htmlspecialchars($metaLine); ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td class="text-sm td-muted"><?php echo htmlspecialchars(truncate_text($project['description'] ?? '', 80, '...')); ?></td>
                                <td class="td-right status">
                                    <span class="admin-badge <?php echo $project['is_visible'] ? 'admin-badge-online' : 'admin-badge-draft'; ?>"
                                        style="cursor: pointer; transition: 0.2s;"
                                        onclick="event.stopPropagation(); toggleProjectStatus(<?php echo (int)$project['id']; ?>, 'is_visible', this)"
                                        title="Status ändern">
                                        <?php echo $project['is_visible'] ? 'Online' : 'Entwurf'; ?>
                                    </span>
                                </td>
                                <td class="td-right actions">
                                    <div class="table-action-group">
                                        <button type="button" class="admin-btn-outline admin-btn-small" onclick="event.stopPropagation(); openModal(<?php echo (int)$project['id']; ?>);">Bearbeiten</button>
                                        <button type="button" class="admin-btn-delete admin-btn-small" onclick="event.stopPropagation(); deleteProject(<?php echo (int)$project['id']; ?>);">Löschen</button>
                                    </div>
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

    <!-- MODAL FORMULAR -->
    <div class="admin-modal" id="projectModal">
        <div class="modal-content">
            <button type="button" class="modal-close" onclick="closeModal()" aria-label="Schließen">✕</button>
            <h2 id="modalTitle" class="admin-page-title">Neues Projekt</h2>

            <form id="projectForm" onsubmit="event.preventDefault(); saveProject();" style="margin-top: 20px;">
                <input type="hidden" name="project_id" id="projectId">
                <input type="hidden" name="poster_image_id" id="formPosterImageId">
                <input type="hidden" name="cover_image_id" id="formCoverImageId">
                <input type="hidden" name="gallery_json" id="formGalleryJson">

                <div class="admin-form-row">
                    <div class="admin-form-col">
                        <label class="admin-label">Projekttitel</label>
                        <input type="text" name="title" id="formTitle" class="admin-input" required>
                    </div>
                    <div class="admin-form-col">
                        <label class="admin-label">URL (Slug)</label>
                        <input type="text" name="slug" id="formSlug" class="admin-input" required>
                    </div>
                </div>

                <!-- NEUE METADATEN: JAHR, LAUFZEIT, KATEGORIE -->
                <div class="admin-form-row">
                    <div class="admin-form-col" style="flex: 0.7;">
                        <label class="admin-label">Entstehungsjahr</label>
                        <input type="number" name="release_year" id="formReleaseYear" min="1900" max="2100" step="1" placeholder="z. B. 2026" class="admin-input">
                    </div>
                    <div class="admin-form-col" style="flex: 0.8;">
                        <label class="admin-label">Laufzeit (in Minuten)</label>
                        <input type="number" name="duration" id="formDuration" min="1" step="1" placeholder="z. B. 15" class="admin-input">
                    </div>
                    <div class="admin-form-col" style="flex: 1.5;">
                        <label class="admin-label">Kategorie / Format</label>
                        <select name="category_select" id="formCategorySelect" class="admin-input" onchange="handleCategorySelectChange(this.value)">
                            <option value="">— Keine Angabe —</option>
                            <optgroup label="Standard-Formate">
                                <?php foreach ($base_categories as $cat): ?>
                                    <option value="<?php echo htmlspecialchars($cat); ?>"><?php echo htmlspecialchars($cat); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <?php if (!empty($custom_categories)): ?>
                                <optgroup label="Eigene Formate" id="customCategoryOptgroup">
                                    <?php foreach ($custom_categories as $cCat): ?>
                                        <option value="<?php echo htmlspecialchars($cCat); ?>"><?php echo htmlspecialchars($cCat); ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                            <option value="__custom__">+ Eigene Kategorie eingeben…</option>
                        </select>
                        <input type="text" name="category_custom" id="formCategoryCustom" class="admin-input" placeholder="Neue Kategorie eingeben (z. B. Festival-Teaser)" maxlength="100" style="display: none; margin-top: 8px;">
                    </div>
                </div>

                <div class="admin-form-row">
                    <div class="admin-form-col">
                        <label class="admin-label">Kurzbeschreibung</label>
                        <textarea name="description" id="formDesc" rows="5" class="admin-input" required></textarea>
                    </div>
                    <div class="admin-form-col">
                        <label class="admin-label">Credits</label>
                        <div id="creditContainer"></div>
                        <button type="button" class="btn-add-credit" onclick="addCredit()">+ Credit hinzufügen</button>
                    </div>
                </div>

                <div class="admin-form-group">
                    <label class="admin-label">Video URL (YouTube / Vimeo / lokales MP4)</label>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <input type="text" name="video_url" id="formVideo" class="admin-input" style="margin: 0; flex: 1;" placeholder="https://... oder /uploads/media/...">
                        <button type="button" class="admin-btn-outline admin-btn-small" style="white-space: nowrap;" onclick="openMediaManager({ mode: 'single', filterType: 'video', returnUrl: true, onSelect: (url) => { document.getElementById('formVideo').value = url; } })">Mediathek</button>
                        <button type="button" class="admin-btn-delete admin-btn-small" onclick="document.getElementById('formVideo').value = '';" title="Video entfernen">✕</button>
                    </div>
                </div>

                <div class="admin-form-row" style="margin-top: 20px;">
                    <div class="admin-form-col">
                        <div class="admin-form-group admin-toggle-group">
                            <label class="admin-toggle-label">
                                <input type="checkbox" name="is_visible" id="formVisible" value="1" class="admin-toggle-checkbox">
                                Projekt veröffentlichen (Online)
                            </label>
                        </div>
                    </div>
                    <div class="admin-form-col">
                        <div class="admin-form-group admin-toggle-group">
                            <label class="admin-toggle-label">
                                <input type="checkbox" name="is_featured" id="formFeatured" value="1" class="admin-toggle-checkbox">
                                Als „Selected Cut“ hervorheben
                            </label>
                        </div>
                    </div>
                </div>

                <!-- DREIGETEILTE MEDIEN-SEKTION: POSTER (3:4), COVER (16:9) & SZENEN-GALERIE -->
                <div class="admin-form-group" style="margin-top: 10px;">
                    <label class="admin-label" style="color: var(--gold); font-weight: 600;">Projekt-Medien</label>

                    <div class="project-media-slots">
                        <!-- SLOT 1: POSTER (HOCHFORMAT) -->
                        <div class="media-slot-card">
                            <div class="media-slot-preview is-poster" id="posterPreviewBox" onclick="selectProjectSingleMedia('poster')">
                                <span>Kein Poster</span>
                            </div>
                            <div class="media-slot-info">
                                <strong>Film-Poster (Hochformat)</strong>
                                <small>Für Projektkarten &amp; 3D-Karussell (empfohlen: 3:4 oder 2:3).</small>
                                <div class="media-slot-actions">
                                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="selectProjectSingleMedia('poster')">Poster wählen</button>
                                    <button type="button" class="admin-btn-delete admin-btn-small" id="clearPosterBtn" style="display: none;" onclick="clearProjectSingleMedia('poster')">✕</button>
                                </div>
                            </div>
                        </div>

                        <!-- SLOT 2: COVER (16:9 BREITBILD) -->
                        <div class="media-slot-card">
                            <div class="media-slot-preview is-cover" id="coverPreviewBox" onclick="selectProjectSingleMedia('cover')">
                                <span>Kein Cover</span>
                            </div>
                            <div class="media-slot-info">
                                <strong>Cover / Thumbnail (16:9)</strong>
                                <small>Für Video-Player, Breitbild-Ansichten &amp; Social-Vorschau.</small>
                                <div class="media-slot-actions">
                                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="selectProjectSingleMedia('cover')">Cover wählen</button>
                                    <button type="button" class="admin-btn-delete admin-btn-small" id="clearCoverBtn" style="display: none;" onclick="clearProjectSingleMedia('cover')">✕</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- SLOT 3: SZENENBILDER-GALERIE -->
                    <div style="margin-top: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <div>
                                <strong style="font-size: 0.9rem; color: var(--white);">Szenenbilder-Galerie (Stills)</strong>
                                <small class="form-help-text" style="margin-top: 2px;">Wird für die Hover-Diashow auf den Projektkarten und die Projekt-Galerie genutzt.</small>
                            </div>
                            <button type="button" class="admin-btn-outline admin-btn-small" onclick="openMediaManager({
                                mode: 'multiple',
                                selected: JSON.parse(document.getElementById('formGalleryJson').value || '[]'),
                                onSelect: setGalleryImages
                            })">+ Szenenbilder wählen</button>
                        </div>
                        <div class="admin-gallery-grid" id="projectGalleryGrid"></div>
                    </div>
                </div>

                <div class="form-actions-right mt-30">
                    <button type="button" class="admin-btn-secondary" onclick="closeModal()">Abbrechen</button>
                    <button type="submit" class="admin-btn" id="saveBtn">Speichern</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
include 'includes/admin_media_manager.php';
include 'includes/admin_footer.php';
