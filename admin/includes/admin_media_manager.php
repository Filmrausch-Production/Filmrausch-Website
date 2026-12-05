<!-- admin/includes/admin_media_manager.php -->
<div class="admin-modal" id="mediaManagerModal">
    <div class="modal-content" style="max-width: 1200px; width: 95%;">
        <span class="modal-close" onclick="closeMediaManager()">✕</span>
        <h2 class="admin-page-title" id="mediaManagerTitle">Medienbibliothek</h2>

        <input type="file" id="mediaFileInput" multiple accept="image/jpeg, image/png, image/webp, image/gif" style="display: none;" onchange="uploadMediaFiles(this)">

        <div class="media-modal-body" id="mediaModalBody">
            <div class="media-main-area">
                <div style="display: flex; gap: 10px; margin-bottom: 15px; flex-wrap: wrap;">
                    <input type="text" id="mediaSearchInput" class="admin-input" style="flex: 1; min-width: 200px; margin: 0;" placeholder="Suchen (Name, Tags, Notiz)..." oninput="renderMedia()">

                    <select id="mediaSortSelect" class="admin-input" style="width: auto; margin: 0;" onchange="renderMedia()">
                        <option value="newest">Neueste zuerst</option>
                        <option value="oldest">Älteste zuerst</option>
                        <option value="name_asc">Name (A-Z)</option>
                        <option value="name_desc">Name (Z-A)</option>
                    </select>

                    <button class="admin-btn-outline" onclick="toggleMediaViewMode()">Grid / Liste</button>
                </div>
                <div id="mediaSelectionTools" style="display: none; gap: 10px; margin-bottom: 15px; padding-bottom: 15px; border-bottom: 1px solid rgba(255,255,255,0.1);">
                    <span style="color: var(--gold); align-self: center; font-size: 0.85rem; text-transform: uppercase;">Auswahl:</span>
                    <button class="admin-btn-outline admin-btn-small" onclick="selectAllMedia()">Alle</button>
                    <button class="admin-btn-outline admin-btn-small" onclick="deselectAllMedia()">Keine</button>
                    <button class="admin-btn-outline admin-btn-small" onclick="invertMediaSelection()">Umkehren</button>
                </div>

                <div class="media-gallery" id="mediaGalleryGrid"></div>
                <div class="media-upload-zone" id="mediaUploadBtn" onclick="document.getElementById('mediaFileInput').click()">
                    Bilder hochladen
                </div>
                <div class="media-footer">
                    <div>
                        <button class="admin-btn admin-btn-secondary" onclick="closeMediaManager()">Abbrechen</button>
                        <button class="admin-btn-outline ml-10" id="mediaToggleEditBtn" onclick="toggleMediaEditMode()">Galerie bearbeiten</button>
                    </div>
                    <button class="admin-btn" id="mediaSelectBtn" onclick="confirmMediaSelection()">Bild(er) einfügen</button>
                </div>
            </div>

            <!-- Rechte Seite: Metadaten (Nur im Bearbeiten-Modus sichtbar) -->
            <div class="media-sidebar" id="mediaSidebar">
                <h3 id="mediaSidebarTitle" style="margin-top: 0; color: var(--gold); font-size: 1.1rem;">Bilddetails</h3>

                <img id="mediaSidebarPreview" src="" style="width: 100%; height: 160px; object-fit: cover; border-radius: 4px; margin-bottom: 15px; display: none;">
                <div id="mediaSidebarMultiIcon" style="width: 100%; height: 160px; background: rgba(255,255,255,0.05); border: 1px dashed rgba(255,255,255,0.2); border-radius: 4px; margin-bottom: 15px; display: flex; align-items: center; justify-content: center; font-size: 3rem; color: var(--gold); display: none;">
                    ◫
                </div>

                <div class="admin-form-group">
                    <label class="admin-label">Alt-Text (SEO)</label>
                    <input type="text" id="mediaAltText" class="admin-input" placeholder="Kein Alt-Text">
                </div>
                <div class="admin-form-group">
                    <label class="admin-label">Tags (Kommagetrennt)</label>
                    <input type="text" id="mediaTags" class="admin-input" placeholder="z.B. porträt, natur, dunkel">
                </div>
                <div class="admin-form-group">
                    <label class="admin-label">Kommentar / Notiz</label>
                    <textarea id="mediaComment" class="admin-input" rows="4" placeholder="Interne Notiz (optional)"></textarea>
                </div>

                <div style="display: flex; gap: 10px; margin-top: 10px;">
                    <button class="admin-btn" id="mediaSaveBtn" style="flex: 1;" onclick="updateMediaDetails()">Speichern</button>
                </div>
            </div>
        </div>
        <div id="mediaLightboxModal" style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(0,0,0,0.9); z-index: 10000; align-items: center; justify-content: center; cursor: zoom-out;" onclick="this.style.display='none'">
            <img id="mediaLightboxImage" src="" style="max-width: 90%; max-height: 90%; border-radius: 8px; box-shadow: 0 10px 40px rgba(0,0,0,0.8);">
        </div>
    </div>
</div>