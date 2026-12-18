<?php
// admin/edit_page.php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/db.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Datenbankverbindung nicht verfügbar.</p><a href='manage_pages.php' class='admin-btn'>Zurück</a></div>");
}

$page_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$page_id) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Keine Seiten-ID übergeben.</p><a href='manage_pages.php' class='admin-btn'>Zurück</a></div>");
}

$stmt = $pdo->prepare("SELECT * FROM pages WHERE id = ?");
$stmt->execute([$page_id]);
$page = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$page) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Seite nicht gefunden.</p><a href='manage_pages.php' class='admin-btn'>Zurück</a></div>");
}

// Alle Seiten laden (für das einheitliche Einstellungs-Modal & den Live-Vorschau-Seitenwechsler)
$all_cms_pages = $pdo->query("SELECT * FROM pages ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);

function buildEditorPageTree($elements, $parentId = null, $prefix = '')
{
    $branch = [];
    foreach ($elements as $element) {
        if ($element['parent_id'] == $parentId) {
            $element['title_display'] = $prefix . $element['title'];
            $branch[]                 = $element;
            $children                 = buildEditorPageTree($elements, $element['id'], $prefix . '— ');
            if ($children) {
                $branch = array_merge($branch, $children);
            }
        }
    }
    return $branch;
}
$pages_tree_for_modal = buildEditorPageTree($all_cms_pages);

$stmt = $pdo->query("SELECT * FROM components ORDER BY name ASC");
$allComponents = $stmt->fetchAll(PDO::FETCH_ASSOC);

$containers  = [];
$atoms       = [];
$smartBlocks = [];

foreach ($allComponents as $comp) {
    $schema = json_decode($comp['schema_json'], true);
    $type   = $schema['type'] ?? 'text';

    if (in_array($type, ['section', 'flex_box', 'grid', 'carousel', 'queryLoop', 'popup'])) {
        $containers[] = $comp;
    } elseif (in_array($type, ['contactForm', 'projectCard', 'projectCredits', 'video', 'gallery', 'customHtml'])) {
        $smartBlocks[] = $comp;
    } else {
        $atoms[] = $comp;
    }
}

// Logische Workflow-Reihenfolge statt rein alphabetisch
function sortComponentsByTypeOrder(array &$list, array $typeOrder): void
{
    $orderMap = array_flip($typeOrder);
    usort($list, function ($a, $b) use ($orderMap) {
        $typeA = json_decode($a['schema_json'], true)['type'] ?? '';
        $typeB = json_decode($b['schema_json'], true)['type'] ?? '';
        $posA  = $orderMap[$typeA] ?? 999;
        $posB  = $orderMap[$typeB] ?? 999;
        if ($posA === $posB) {
            return strcmp((string)$a['name'], (string)$b['name']);
        }
        return $posA <=> $posB;
    });
}

sortComponentsByTypeOrder($containers, ['section', 'grid', 'flex_box', 'carousel', 'queryLoop', 'popup']);
sortComponentsByTypeOrder($atoms, ['headline', 'text', 'image', 'button', 'spacer', 'scrollIndicator']);
sortComponentsByTypeOrder($smartBlocks, ['projectCard', 'projectCredits', 'video', 'gallery', 'contactForm', 'customHtml']);

function renderSidebarButtons($components)
{
    foreach ($components as $comp) {
        echo '<div class="component-add-btn" data-component-id="' . $comp['id'] . '" data-schema="' . htmlspecialchars($comp['schema_json']) . '">';
        echo '<span>+</span> ' . htmlspecialchars($comp['name']);
        echo '</div>';
    }
}

$page_settings     = !empty($page['settings_json']) ? json_decode($page['settings_json'], true) : [];
$use_frames        = isset($page_settings['use_frames']) ? (int)$page_settings['use_frames'] : 0;
$hide_navbar_state = isset($page_settings['hide_navbar_on_top']) ? (int)$page_settings['hide_navbar_on_top'] : 0;
$start_preview     = !empty($_GET['preview']) ? 1 : 0;

include 'includes/admin_header.php';
?>

<link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/style.css', '../'), ENT_QUOTES, 'UTF-8'); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/responsive.css', '../'), ENT_QUOTES, 'UTF-8'); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/pageBuilder.css', '../'), ENT_QUOTES, 'UTF-8'); ?>">

<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
<script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>

<div class="editor-wrapper" id="editorWrapper">

    <div class="editor-topbar">
        <div class="topbar-left">
            <a href="manage_pages.php" class="admin-btn-outline admin-btn-small">← Zurück</a>
            <h2 class="topbar-page-title">
                <span id="topbarModeLabel">Bearbeite:</span>
                <span id="topbarPageTitleText"><?php echo htmlspecialchars($page['title']); ?></span>
                <span class="topbar-slug" id="topbarPageSlugText">/<?php echo htmlspecialchars($page['slug']); ?></span>
            </h2>
        </div>

        <!-- ZENTRALER LIVE-PREVIEW TOGGLE + KONTEXT-WERKZEUGE -->
        <div class="topbar-center">
            <label class="live-preview-toggle-pill" title="Zwischen Editor und echter, schreibgeschützter Website-Vorschau umschalten">
                <input type="checkbox" id="livePreviewToggle" class="admin-toggle-slider" onchange="toggleLivePreviewMode(this.checked)">
                <span class="live-preview-toggle-text">Live-Vorschau</span>
            </label>

            <div class="live-preview-toolbar" id="livePreviewToolbar" style="display: none;">
                <select id="livePreviewPageSelect" class="admin-input live-preview-select" onchange="switchLivePreviewTarget(this.value)" title="Zwischen Seiten der Website wechseln">
                    <option value="__current__">Aktuelle Editor-Seite (Live-Stand)</option>
                    <optgroup label="CMS-Seiten">
                        <?php foreach ($all_cms_pages as $cp): ?>
                            <option value="preview.php?page_id=<?php echo (int)$cp['id']; ?>">
                                <?php echo htmlspecialchars($cp['title']); ?> (/<?php echo htmlspecialchars($cp['slug']); ?>)<?php echo !$cp['is_visible'] ? ' [Entwurf]' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>

                <div class="viewport-btn-group">
                    <button type="button" class="viewport-btn active" id="vpBtnDesktop" onclick="setPreviewViewport('desktop')" title="Desktop-Ansicht (100%)">Desktop</button>
                    <button type="button" class="viewport-btn" id="vpBtnMobile" onclick="setPreviewViewport('mobile')" title="Smartphone-Ansicht (390 × 844 px)">Mobile</button>
                </div>

                <button type="button" class="admin-btn-outline admin-btn-small" onclick="openPreviewInNewTab()" title="Vorschau in eigenem Browser-Tab öffnen">↗ Tab</button>
            </div>
        </div>

        <div class="topbar-right" id="editorActionButtons">
            <button type="button" class="admin-btn-outline" id="openRevisionsTopBtn" onclick="openPageRevisionsModal()">Verlauf</button>
            <button type="button" class="admin-btn-outline" id="openSettingsTopBtn" onclick="openUnifiedPageModal(PAGE_ID)">Seiteneinstellungen</button>
            <button type="button" class="admin-btn" id="savePageContentBtn" onclick="savePageBlocks()">Seite speichern</button>
        </div>
    </div>

    <!-- MODUS 1: VISUELLER PAGE BUILDER (BEARBEITEN) -->
    <div class="editor-main" id="editorMainWorkspace">
        <div class="editor-canvas-container">
            <div class="canvas-frame-header">
                <?php include __DIR__ . '/../includes/components/navbar.php'; ?>
            </div>
            <div class="editor-canvas is-empty" id="editor-canvas">
            </div>
            <div class="canvas-frame-footer">
                <?php include __DIR__ . '/../includes/components/footer_ui.php'; ?>
            </div>
        </div>

        <!-- RECHTE SEITENLEISTE -->
        <div class="editor-properties-panel" id="propertiesPanel">

            <!-- VIEW 1: BAUSTEINE AUSWÄHLEN -->
            <div id="panelViewComponents" style="display: flex; flex-direction: column; height: 100%;">
                <div class="properties-header">
                    <h3 style="margin: 0; color: var(--gold); font-size: 1.05rem;">Bausteine</h3>
                </div>
                <div class="properties-body" id="componentsList">
                    <div class="component-group" data-group-key="containers">
                        <button type="button" class="category-accordion-btn" onclick="toggleComponentGroup('containers')">
                            <span>Layout &amp; Container <small class="category-count"><?php echo count($containers); ?></small></span>
                            <span class="category-chevron">▾</span>
                        </button>
                        <div class="component-group-body">
                            <?php renderSidebarButtons($containers); ?>
                        </div>
                    </div>

                    <div class="component-group" data-group-key="atoms">
                        <button type="button" class="category-accordion-btn" onclick="toggleComponentGroup('atoms')">
                            <span>Basis-Atome <small class="category-count"><?php echo count($atoms); ?></small></span>
                            <span class="category-chevron">▾</span>
                        </button>
                        <div class="component-group-body">
                            <?php renderSidebarButtons($atoms); ?>
                        </div>
                    </div>

                    <div class="component-group" data-group-key="smartBlocks">
                        <button type="button" class="category-accordion-btn" onclick="toggleComponentGroup('smartBlocks')">
                            <span>Smart Blocks <small class="category-count"><?php echo count($smartBlocks); ?></small></span>
                            <span class="category-chevron">▾</span>
                        </button>
                        <div class="component-group-body">
                            <?php renderSidebarButtons($smartBlocks); ?>
                        </div>
                    </div>

                    <div class="component-group is-presets-group" data-group-key="presets">
                        <button type="button" class="category-accordion-btn is-gold" onclick="toggleComponentGroup('presets')">
                            <span>★ Deine Presets <small class="category-count" id="presetsCountBadge">0</small></span>
                            <span class="category-chevron">▾</span>
                        </button>
                        <div class="component-group-body presets-list" id="presetsList">
                            <p class="presets-empty-hint">Noch keine Presets gespeichert. Klicke bei einem Block auf ★, um ihn als Vorlage zu sichern.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- VIEW 2: BLOCK BEARBEITEN -->
            <div id="panelViewEditor" style="display: none; flex-direction: column; height: 100%;">
                <div class="properties-header">
                    <h3 id="blockEditorTitle" style="margin: 0; color: var(--gold); font-size: 1.05rem;">Block-Details</h3>
                    <button type="button" class="modal-close-inline" onclick="closeBlockEditor()" title="Schließen" aria-label="Schließen">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>

                <div class="properties-body">
                    <input type="hidden" id="currentEditBlockId">
                    <div id="blockEditorFormArea"></div>
                </div>

                <div class="properties-footer" style="display: flex; flex-direction: column; gap: 8px;">
                    <button type="button" class="admin-btn" style="width: 100%;" onclick="saveBlockData()">Vorschau aktualisieren</button>
                    <button type="button" class="admin-btn-outline" style="width: 100%;" onclick="openSavePresetModal(document.getElementById('currentEditBlockId').value)">★ Als Preset speichern</button>
                    <button type="button" class="admin-btn-secondary" style="width: 100%;" onclick="closeBlockEditor()">+ Weiteren Block</button>
                </div>
            </div>

        </div>
    </div>

    <!-- MODUS 2: ECHTE INTERAKTIVE LIVE-PREVIEW (SCHREIBGESCHÜTZT) -->
    <div class="live-preview-stage" id="livePreviewStage" style="display: none;">
        <div class="live-preview-frame-holder is-desktop" id="livePreviewFrameHolder">
            <iframe id="livePreviewFrame" name="livePreviewFrame" class="live-preview-iframe" title="Filmrausch Live-Vorschau"></iframe>
        </div>
    </div>

    <!-- Verstecktes Formular zum Übertragen des aktuellen (auch ungespeicherten) Block-Baums an preview.php -->
    <input type="hidden" id="settingUseFramesState" value="<?php echo $use_frames; ?>">
    <input type="hidden" id="settingHideNavbarState" value="<?php echo $hide_navbar_state; ?>">
    <form id="livePreviewPostForm" action="preview.php" method="POST" target="livePreviewFrame" style="display: none;">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($admin_csrf_token ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="page_id" value="<?php echo (int)$page_id; ?>">
        <input type="hidden" name="use_frames" id="previewInputUseFrames" value="<?php echo $use_frames; ?>">
        <input type="hidden" name="hide_navbar_on_top" id="previewInputHideNavbar" value="<?php echo $hide_navbar_state; ?>">
        <input type="hidden" name="tree_json" id="previewInputTreeJson" value="[]">
    </form>

</div>

<!-- MODAL: BLOCK ALS PRESET SPEICHERN -->
<div class="admin-modal" id="savePresetModal" role="dialog" aria-modal="true" aria-labelledby="savePresetModalTitle">
    <div class="modal-content modal-sm">
        <button type="button" class="modal-close" onclick="closeSavePresetModal()" aria-label="Schließen">✕</button>
        <h2 id="savePresetModalTitle" class="admin-page-title">Als Preset speichern</h2>
        <p class="td-muted" style="margin-top: 8px; margin-bottom: 20px;">
            Speichere diesen Baustein (inklusive aller enthaltenen Unter-Blöcke und Einstellungen) als wiederverwendbare Vorlage für alle Seiten.
        </p>

        <form id="savePresetForm" onsubmit="event.preventDefault(); confirmSavePreset();">
            <input type="hidden" id="spBlockId" value="">
            <div class="admin-form-group">
                <label class="admin-label" for="spName">Name des Presets *</label>
                <input type="text" id="spName" class="admin-input" placeholder="z. B. Behind the Lens (Split-Grid)" maxlength="120" required>
            </div>
            <div class="form-actions-right mt-30">
                <button type="button" class="admin-btn-secondary" onclick="closeSavePresetModal()">Abbrechen</button>
                <button type="submit" class="admin-btn" id="spSaveBtn">★ Preset speichern</button>
            </div>
        </form>
    </div>
</div>

<!-- EINHEITLICHES SEITENEINSTELLUNGS-MODAL -->
<?php include 'includes/page_settings_modal.php'; ?>
<?php include 'includes/admin_media_manager.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
<script>
    const PAGE_ID = <?php echo (int)$page_id; ?>;
    const START_IN_LIVE_PREVIEW = <?php echo $start_preview; ?>;
</script>
<script src="<?php echo htmlspecialchars(asset_url('assets/js/pages.js', '../'), ENT_QUOTES, 'UTF-8'); ?>"></script>
<script src="<?php echo htmlspecialchars(asset_url('assets/js/pageBuilder.js', '../'), ENT_QUOTES, 'UTF-8'); ?>"></script>

<!-- MODAL: VERSIONS-HISTORIE (LETZTE 10 STÄNDE) -->
<div class="admin-modal" id="pageRevisionsModal">
    <div class="modal-content modal-md">
        <button type="button" class="modal-close" onclick="closePageRevisionsModal()" aria-label="Schließen">✕</button>
        <h2 class="admin-page-title">Versions-Historie</h2>
        <p class="td-muted text-sm" style="margin-top: 6px; margin-bottom: 18px;">
            Bei jedem Speichern werden automatisch die letzten 10 Stände dieser Seite gesichert.
        </p>
        <div id="pageRevisionsList" style="display: flex; flex-direction: column; gap: 10px; max-height: 52vh; overflow-y: auto;">
            <p class="td-muted">Lade Verlauf…</p>
        </div>
        <div class="form-actions-right" style="margin-top: 18px;">
            <button type="button" class="admin-btn-outline" onclick="closePageRevisionsModal()">Schließen</button>
        </div>
    </div>
</div>

<script>
function closePageRevisionsModal() {
    document.getElementById('pageRevisionsModal')?.classList.remove('active');
}

async function openPageRevisionsModal() {
    const modal = document.getElementById('pageRevisionsModal');
    const list = document.getElementById('pageRevisionsList');
    if (!modal || !list) return;
    list.innerHTML = '<p class="td-muted">Lade gespeicherte Stände…</p>';
    modal.classList.add('active');

    try {
        const resp = await fetch('api_blocks.php?action=list_revisions&page_id=' + encodeURIComponent(PAGE_ID));
        const data = await resp.json();
        if (!data.success || !Array.isArray(data.revisions) || data.revisions.length === 0) {
            list.innerHTML = '<p class="td-muted">Noch keine älteren Versionen vorhanden. Sobald du Änderungen speicherst, erscheinen sie hier.</p>';
            return;
        }
        list.innerHTML = data.revisions.map((r) => {
            const kb = Math.max(1, Math.round((Number(r.size_bytes) || 0) / 1024));
            const by = (r.saved_by || 'Admin').replace(/[<>&"]/g, '');
            const dt = (r.created_at || '').replace(/[<>&"]/g, '');
            return `
                <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;border:1px solid rgba(255,255,255,0.09);border-radius:6px;background:rgba(255,255,255,0.02);">
                    <div>
                        <strong style="color:var(--white);font-size:0.9rem;">${dt}</strong>
                        <div class="td-muted" style="font-size:0.8rem;margin-top:2px;">Gesichert von ${by} · ca. ${kb} KB</div>
                    </div>
                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="restorePageRevision(${Number(r.id)})">Wiederherstellen</button>
                </div>
            `;
        }).join('');
    } catch (e) {
        list.innerHTML = '<p style="color:#ff7675;">Verlauf konnte nicht geladen werden.</p>';
    }
}

function restorePageRevision(revId) {
    const runRestore = async () => {
        const resp = await fetch('api_blocks.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'restore_revision', page_id: PAGE_ID, revision_id: revId })
        });
        const data = await resp.json();
        if (data && data.success) {
            if (window.FilmrauschGuard?.allowNextUnload) window.FilmrauschGuard.allowNextUnload();
            window.location.reload();
        }
    };
    if (window.FilmrauschGuard?.confirmAction) {
        window.FilmrauschGuard.confirmAction({
            title: 'Version wiederherstellen',
            message: 'Möchtest du diesen früheren Stand wiederherstellen? Der aktuelle Stand wird vorher automatisch im Verlauf gesichert.',
            confirmLabel: 'Wiederherstellen',
            onConfirm: runRestore
        });
    } else {
        runRestore();
    }
}
</script>

<?php include 'includes/admin_footer.php'; ?>
