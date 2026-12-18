<?php
// admin/includes/admin_media_manager.php
// Mehrfacheinbindung verhindern (wird zentral im Footer bereitgestellt, kann aber auch vorab eingebunden sein)
if (defined('FILMRAUSCH_MEDIA_MODAL_INCLUDED')) {
    return;
}
define('FILMRAUSCH_MEDIA_MODAL_INCLUDED', true);
?>
<div class="admin-modal" id="mediaManagerModal">
    <div class="modal-content" style="max-width: 1240px; width: 96%;">
        <button type="button" class="modal-close" onclick="closeMediaManager()" aria-label="Schließen">✕</button>
        <h2 class="admin-page-title" id="mediaManagerTitle">Medienbibliothek</h2>

        <input type="file" id="mediaFileInput" multiple accept="image/jpeg,image/png,image/webp,image/gif,image/svg+xml,video/mp4,video/webm" style="display: none;" onchange="uploadMediaFiles(this)">

        <div class="media-modal-body is-filter-collapsed" id="mediaModalBody">
            <!-- Linke Spalte: Übersicht, Aufgaben & Filter -->
            <aside class="media-filter-sidebar" id="mediaFilterSidebar">
                <div class="media-filter-header">
                    <span>Filter &amp; Aufgaben</span>
                    <div style="display: flex; align-items: center; gap: 6px;">
                        <button type="button" class="media-filter-reset" id="mediaFilterResetBtn" style="display: none;" onclick="resetMediaFilters()">Reset</button>
                        <button type="button" class="media-sidebar-collapse-btn" onclick="toggleMediaFilterSidebar()" title="Nach links einklappen" aria-label="Filter nach links einklappen">‹</button>
                    </div>
                </div>

                <div class="media-filter-section">
                    <div class="media-filter-title">Medientyp</div>
                    <div id="mediaFilterTypeList" class="media-filter-list"></div>
                </div>

                <div class="media-filter-section">
                    <div class="media-filter-title">Aufgaben</div>
                    <div id="mediaFilterTaskList" class="media-filter-list"></div>
                </div>

                <div class="media-filter-section">
                    <div class="media-filter-title">Projekte</div>
                    <div id="mediaFilterProjectList" class="media-filter-list"></div>
                </div>

                <div class="media-filter-section">
                    <div class="media-filter-title">Tags</div>
                    <div id="mediaFilterTagList" class="media-filter-tags"></div>
                </div>
            </aside>

            <div class="media-main-area">
                <div class="media-toolbar-row">
                    <button type="button" class="admin-btn-outline admin-btn-small" id="mediaFilterToggleBtn" onclick="toggleMediaFilterSidebar()" title="Filter-Spalte ein-/ausblenden">Filter ›</button>
                    <input type="text" id="mediaSearchInput" class="admin-input" style="flex: 1; min-width: 160px; margin: 0;" placeholder="Suchen (Name, Tags, Notiz, Projekt)…" oninput="renderMedia()">

                    <select id="mediaGridSizeSelect" class="admin-input" style="width: auto; margin: 0;" onchange="setMediaGridTileSize(this.value)" title="Kachelgröße im Grid">
                        <option value="120">Größe: Klein</option>
                        <option value="180" selected>Größe: Mittel</option>
                        <option value="230">Größe: Groß</option>
                        <option value="280">Größe: Sehr groß</option>
                    </select>

                    <select id="mediaSortSelect" class="admin-input" style="width: auto; margin: 0;" onchange="renderMedia()">
                        <option value="newest">Neueste zuerst</option>
                        <option value="oldest">Älteste zuerst</option>
                        <option value="name_asc">Name (A–Z)</option>
                        <option value="name_desc">Name (Z–A)</option>
                        <option value="size_desc">Größe (absteigend)</option>
                    </select>

                    <button type="button" class="admin-btn-outline" onclick="toggleMediaViewMode()">Grid / Liste</button>
                </div>

                <div id="mediaSelectionTools" style="display: none; gap: 8px; margin-bottom: 12px; padding-bottom: 12px; border-bottom: 1px solid rgba(255,255,255,0.1); align-items: center; flex-wrap: wrap;">
                    <span style="color: var(--gold); font-size: 0.8rem; text-transform: uppercase; margin-right: 4px;">Auswahl:</span>
                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="selectAllMedia()">Alle</button>
                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="deselectAllMedia()">Keine</button>
                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="invertMediaSelection()">Umkehren</button>
                    <button type="button" class="admin-btn-delete admin-btn-small" id="mediaDeleteSelectedBtn" style="margin-left: auto; display: none;" onclick="deleteSelectedMedia()">Auswahl löschen</button>
                </div>

                <div class="media-gallery" id="mediaGalleryGrid"></div>

                <div class="media-upload-wrap">
                    <div class="media-upload-zone" id="mediaUploadBtn" onclick="document.getElementById('mediaFileInput').click()">
                        <div id="mediaUploadLabel">+ Bilder, SVGs oder Videos (MP4/WebM) hochladen – oder Dateien hierher ziehen</div>
                        <div class="media-upload-sub" id="mediaUploadLimitHint">Max. Dateigröße: 50M</div>
                        <div class="media-upload-progress" id="mediaUploadProgress" style="display: none;">
                            <div class="media-upload-progress-bar" id="mediaUploadProgressBar"></div>
                        </div>
                    </div>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px 20px; align-items: center; margin-top: 8px;">
                        <label class="admin-toggle-label media-keep-original-label" style="margin-top: 0;" title="Standardmäßig werden sehr große JPG/PNG/WEBP-Bilder automatisch für das Web optimiert (max. 2560 px).">
                            <input type="checkbox" id="mediaKeepOriginal" class="admin-toggle-checkbox">
                            <span>Original behalten (keine automatische Web-Optimierung)</span>
                        </label>
                        <label class="admin-toggle-label media-keep-original-label" style="margin-top: 0;" title="Konvertiert hochgeladene JPG- und PNG-Bilder automatisch ins platzsparende WebP-Format (inkl. Transparenz).">
                            <input type="checkbox" id="mediaConvertWebp" class="admin-toggle-checkbox" checked>
                            <span>Als WebP optimieren (spart 40–65 % Dateigröße)</span>
                        </label>
                    </div>
                </div>

                <div class="media-footer">
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <button type="button" class="admin-btn-secondary" onclick="closeMediaManager()">Schließen</button>
                        <button type="button" class="admin-btn-outline" id="mediaToggleEditBtn" onclick="toggleMediaEditMode()">Metadaten bearbeiten</button>
                    </div>
                    <button type="button" class="admin-btn" id="mediaSelectBtn" onclick="confirmMediaSelection()">Medium einfügen</button>
                </div>
            </div>

            <!-- Rechte Seite: Metadaten (Nur im Bearbeiten-Modus sichtbar) -->
            <div class="media-sidebar" id="mediaSidebar">
                <h3 id="mediaSidebarTitle" style="margin-top: 0; color: var(--gold); font-size: 1.05rem;">Mediendetails</h3>

                <div class="media-sidebar-preview-box" id="mediaSidebarPreviewBox" style="display: none;">
                    <img id="mediaSidebarPreview" src="" alt="" style="display: none;">
                    <video id="mediaSidebarVideoPreview" controls muted playsinline style="display: none;"></video>
                </div>
                <div id="mediaSidebarMultiIcon" style="width: 100%; height: 150px; background: rgba(255,255,255,0.05); border: 1px dashed rgba(255,255,255,0.2); border-radius: 6px; margin-bottom: 12px; align-items: center; justify-content: center; font-size: 2.5rem; color: var(--gold); display: none;">
                    ◫
                </div>

                <div class="media-meta-bar" id="mediaMetaBar" style="display: none;">
                    <div class="media-meta-info" id="mediaMetaInfo"></div>
                    <button type="button" class="admin-btn-outline admin-btn-small" id="mediaCopyUrlBtn" onclick="copySelectedMediaUrl()">URL kopieren</button>
                </div>

                <div class="admin-form-group">
                    <label class="admin-label" for="mediaProjectSelect">Filmprojekt-Zuordnung</label>
                    <select id="mediaProjectSelect" class="admin-input">
                        <option value="">— Kein Projekt —</option>
                    </select>
                </div>
                <div class="admin-form-group">
                    <label class="admin-label" for="mediaAltText">Alt-Text (SEO)</label>
                    <input type="text" id="mediaAltText" class="admin-input" placeholder="Bildbeschreibung für Suchmaschinen">
                </div>
                <div class="admin-form-group" style="position: relative;">
                    <label class="admin-label" for="mediaTags">Tags (kommagetrennt)</label>
                    <input type="text" id="mediaTags" class="admin-input" autocomplete="off" placeholder="z. B. dreh, portrait, poster">
                    <div class="media-tag-suggestions" id="mediaTagSuggestions" style="display: none;"></div>
                </div>
                <div class="admin-form-group">
                    <label class="admin-label" for="mediaComment">Kommentar / Notiz</label>
                    <textarea id="mediaComment" class="admin-input" rows="2" placeholder="Interne Notiz (optional)"></textarea>
                </div>

                <div class="media-usage-box" id="mediaUsageBox" style="display: none;">
                    <div class="media-usage-title">Verwendung auf der Website</div>
                    <div id="mediaUsageList" class="media-usage-list"></div>
                </div>

                <div style="display: flex; gap: 10px; margin-top: 12px;">
                    <button type="button" class="admin-btn" id="mediaSaveBtn" style="flex: 1;" onclick="updateMediaDetails()">Details speichern</button>
                </div>
            </div>
        </div>

        <div id="mediaLightboxModal" style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background: rgba(4,7,11,0.94); z-index: 10000; align-items: center; justify-content: center; cursor: zoom-out;" onclick="closeMediaLightbox(event)">
            <img id="mediaLightboxImage" src="" alt="" style="display: none; max-width: 90vw; max-height: 90vh; object-fit: contain; border-radius: 8px; box-shadow: 0 10px 40px rgba(0,0,0,0.8);">
            <video id="mediaLightboxVideo" controls playsinline style="display: none; max-width: 90vw; max-height: 90vh; border-radius: 8px; box-shadow: 0 10px 40px rgba(0,0,0,0.8); background: #000;" onclick="event.stopPropagation()"></video>
        </div>
    </div>
</div>
