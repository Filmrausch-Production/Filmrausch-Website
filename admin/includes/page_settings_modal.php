<?php
// admin/includes/page_settings_modal.php
// Einheitliches Einstellungs-Modal für Seiten (wird sowohl in manage_pages.php als auch in edit_page.php genutzt).
// Erwartet: $pages_tree_for_modal (Array aller Seiten in Baum-Reihenfolge mit id, title_display, parent_id)

if (!isset($pages_tree_for_modal) || !is_array($pages_tree_for_modal)) {
    $pages_tree_for_modal = [];
}
?>
<div class="admin-modal" id="unifiedPageModal">
    <div class="modal-content modal-md">
        <button type="button" class="modal-close" onclick="closeUnifiedPageModal()" aria-label="Schließen">✕</button>
        <h2 id="unifiedPageModalTitle" class="admin-page-title">Seiteneinstellungen</h2>
        <p class="td-muted text-sm" style="margin-top: 6px; margin-bottom: 22px;">
            Verwalte Titel, URL-Struktur, Sichtbarkeit und das Scroll-Verhalten dieser Seite zentral an einem Ort.
        </p>

        <form id="unifiedPageForm" onsubmit="event.preventDefault(); saveUnifiedPageSettings();">
            <input type="hidden" name="page_id" id="upfPageId" value="">

            <div class="admin-form-row">
                <div class="admin-form-col">
                    <label class="admin-label" for="upfTitle">Seitentitel</label>
                    <input type="text" name="title" id="upfTitle" class="admin-input" placeholder="z. B. Über uns" required>
                </div>
                <div class="admin-form-col">
                    <label class="admin-label" for="upfSlug">URL (Slug)</label>
                    <input type="text" name="slug" id="upfSlug" class="admin-input" placeholder="z. B. ueber-uns" required>
                    <small class="form-help-text">Adresse: deine-website.de/<b>slug</b></small>
                </div>
            </div>

            <div class="admin-form-group">
                <label class="admin-label" for="upfParent">Übergeordnete Seite (Verzeichnis)</label>
                <select name="parent_id" id="upfParent" class="admin-input">
                    <option value="">— Hauptebene (Root) —</option>
                    <?php foreach ($pages_tree_for_modal as $pt): ?>
                        <option value="<?php echo (int)$pt['id']; ?>" data-parent="<?php echo $pt['parent_id'] ? (int)$pt['parent_id'] : 'root'; ?>">
                            <?php echo htmlspecialchars($pt['title_display']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="admin-form-row" style="margin-top: 20px;">
                <div class="admin-form-col">
                    <div class="admin-toggle-group" style="height: 100%; margin-bottom: 0; box-sizing: border-box;">
                        <label class="admin-toggle-label">
                            <input type="checkbox" name="is_visible" id="upfVisible" value="1" class="admin-toggle-checkbox">
                            <strong>Seite veröffentlichen (Online)</strong>
                        </label>
                        <small class="form-help-text" style="margin-left: 28px; margin-top: 6px;">
                            Deaktiviert bleibt die Seite als interner Entwurf gespeichert.
                        </small>
                    </div>
                </div>

                <div class="admin-form-col">
                    <div class="admin-toggle-group" style="height: 100%; margin-bottom: 0; box-sizing: border-box;">
                        <label class="admin-toggle-label">
                            <input type="checkbox" name="use_frames" id="upfUseFrames" value="1" class="admin-toggle-checkbox">
                            <strong>Cinematic Frame-Scrolling</strong>
                        </label>
                        <small class="form-help-text" style="margin-left: 28px; margin-top: 6px;">
                            Vollbild-Snapping von Sektion zu Sektion (ideal für Start- &amp; Showcase-Seiten).
                        </small>
                    </div>
                </div>
            </div>

            <div class="form-actions-right mt-30">
                <button type="button" class="admin-btn-secondary" onclick="closeUnifiedPageModal()">Abbrechen</button>
                <button type="submit" class="admin-btn" id="upfSaveBtn">Einstellungen speichern</button>
            </div>
        </form>
    </div>
</div>
