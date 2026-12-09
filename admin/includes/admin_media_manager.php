<?php
// admin/includes/admin_media_manager.php
// Mehrfacheinbindung verhindern (wird zentral im Footer bereitgestellt, kann aber auch vorab eingebunden sein)
if (defined('FILMRAUSCH_MEDIA_MODAL_INCLUDED')) {
    return;
}
define('FILMRAUSCH_MEDIA_MODAL_INCLUDED', true);
?>
<div class="admin-modal" id="mediaManagerModal">
    <div class="modal-content" style="max-width: 1200px; width: 95%;">
        <button type="button" class="modal-close" onclick="closeMediaManager()" aria-label="Schließen">✕</button>
        <h2 class="admin-page-title" id="mediaManagerTitle">Medienbibliothek</h2>

        <input type="file" id="mediaFileInput" multiple accept="image/jpeg, image/png, image/webp, image/gif" style="display: none;" onchange="uploadMediaFiles(this)">

        <div class="media-modal-body" id="mediaModalBody">
            <div class="media-main-area">
                <div style="display: flex; gap: 10px; margin-bottom: 15px; flex-wrap: wrap; align-items: center;">
                    <input type="text" id="mediaSearchInput" class="admin-input" style="flex: 1; min-width: 200px; margin: 0;" placeholder="Suchen (Name, Tags, Notiz)…" oninput="renderMedia()">

                    <select id="mediaSortSelect" class="admin-input" style="width: auto; margin: 0;" onchange="renderMedia()">
                        <option value="newest">Neueste zuerst</option>
                        <option value="oldest">Älteste zuerst</option>
                        <option value="name_asc">Name (A–Z)</option>
                        <option value="name_desc">Name (Z–A)</option>
                    </select>

                    <button type="button" class="admin-btn-outline" onclick="toggleMediaViewMode()">Grid / Liste</button>
                </div>

                <div id="mediaSelectionTools" style="display: none; gap: 8px; margin-bottom: 15px; padding-bottom: 15px; border-bottom: 1px solid rgba(255,255,255,0.1); align-items: center;">
                    <span style="color: var(--gold); font-size: 0.8rem; text-transform: uppercase; margin-right: 4px;">Auswahl:</span>
                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="selectAllMedia()">Alle</button>
                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="deselectAllMedia()">Keine</button>
                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="invertMediaSelection()">Umkehren</button>
                </div>

                <div class="media-gallery" id="mediaGalleryGrid"></div>

                <div class="media-upload-zone" id="mediaUploadBtn" onclick="document.getElementById('mediaFileInput').click()">
                    + Bilder hochladen (auch mehrere gleichzeitig)
                </div>

                <div class="media-footer">
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <button type="button" class="admin-btn-secondary" onclick="closeMediaManager()">Schließen</button>
                        <button type="button" class="admin-btn-outline" id="mediaToggleEditBtn" onclick="toggleMediaEditMode()">Metadaten bearbeiten</button>
                    </div>
                    <button type="button" class="admin-btn" id="mediaSelectBtn" onclick="confirmMediaSelection()">Bild(er) einfügen</button>
                </div>
            </div>

            <!-- Rechte Seite: Metadaten (Nur im Bearbeiten-Modus sichtbar) -->
            <div class="media-sidebar" id="mediaSidebar">
                <h3 id="mediaSidebarTitle" style="margin-top: 0; color: var(--gold); font-size: 1.05rem;">Bilddetails</h3>

                <img id="mediaSidebarPreview" src="" style="width: 100%; height: 160px; object-fit: cover; border-radius: 4px; margin-bottom: 15px; display: none;">
                <div id="mediaSidebarMultiIcon" style="width: 100%; height: 160px; background: rgba(255,255,255,0.05); border: 1px dashed rgba(255,255,255,0.2); border-radius: 4px; margin-bottom: 15px; align-items: center; justify-content: center; font-size: 3rem; color: var(--gold); display: none;">
                    ◫
                </div>

                <div class="admin-form-group">
                    <label class="admin-label">Alt-Text (SEO)</label>
                    <input type="text" id="mediaAltText" class="admin-input" placeholder="Bildbeschreibung für Suchmaschinen">
                </div>
                <div class="admin-form-group">
                    <label class="admin-label">Tags (kommagetrennt)</label>
                    <input type="text" id="mediaTags" class="admin-input" placeholder="z. B. dreh, portrait, poster">
                </div>
                <div class="admin-form-group">
                    <label class="admin-label">Kommentar / Notiz</label>
                    <textarea id="mediaComment" class="admin-input" rows="4" placeholder="Interne Notiz (optional)"></textarea>
                </div>

                <div style="display: flex; gap: 10px; margin-top: 10px;">
                    <button type="button" class="admin-btn" id="mediaSaveBtn" style="flex: 1;" onclick="updateMediaDetails()">Details speichern</button>
                </div>
            </div>
        </div>

        <div id="mediaLightboxModal" style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0,0,0,0.9); z-index: 10000; align-items: center; justify-content: center; cursor: zoom-out;" onclick="this.style.display='none'">
            <img id="mediaLightboxImage" src="" style="max-width: 90%; max-height: 90%; border-radius: 8px; box-shadow: 0 10px 40px rgba(0,0,0,0.8);">
        </div>
    </div>
</div>
