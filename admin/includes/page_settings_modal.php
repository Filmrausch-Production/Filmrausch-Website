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
        <p class="td-muted text-sm" style="margin-top: 6px; margin-bottom: 18px;">
            Verwalte Grunddaten, Scroll-Verhalten sowie SEO- &amp; Social-Media-Metadaten zentral an einem Ort.
        </p>

        <div class="admin-modal-tabs" role="tablist">
            <button type="button" class="admin-modal-tab active" id="upfTabBtnGeneral" onclick="switchUnifiedPageTab('general')" role="tab" aria-selected="true">Allgemein</button>
            <button type="button" class="admin-modal-tab" id="upfTabBtnSeo" onclick="switchUnifiedPageTab('seo')" role="tab" aria-selected="false">SEO &amp; Social</button>
        </div>

        <form id="unifiedPageForm" onsubmit="event.preventDefault(); saveUnifiedPageSettings();">
            <input type="hidden" name="page_id" id="upfPageId" value="">
            <input type="hidden" name="seo_og_image_id" id="upfSeoOgImageId" value="">

            <!-- TAB 1: ALLGEMEIN -->
            <div id="upfTabGeneral">
                <div class="admin-form-row">
                    <div class="admin-form-col">
                        <label class="admin-label" for="upfTitle">Seitentitel</label>
                        <input type="text" name="title" id="upfTitle" class="admin-input" placeholder="z. B. Über uns" oninput="updateSeoSerpPreview()" required>
                    </div>
                    <div class="admin-form-col">
                        <label class="admin-label" for="upfSlug">URL (Slug)</label>
                        <input type="text" name="slug" id="upfSlug" class="admin-input" placeholder="z. B. ueber-uns" oninput="updateSeoSerpPreview()" required>
                        <small class="form-help-text">Adresse: filmrausch-production.com/<b>slug</b></small>
                    </div>
                </div>

                <div class="admin-form-group" style="margin-top: 14px;">
                    <label class="admin-label" for="upfDescription">Seitenbeschreibung (optional)</label>
                    <textarea name="description" id="upfDescription" class="admin-input" rows="3" placeholder="Kurze Beschreibung dieser Seite – kann im Builder über Magic Link ({{page.description}}) eingebunden werden." oninput="updateSeoSerpPreview()"></textarea>
                    <small class="form-help-text">Dient als Seiten-Kurztext für Magic Links (<code>{{page.description}}</code>) und als automatischer Fallback, falls keine eigene SEO-Meta-Beschreibung gepflegt ist.</small>
                </div>

                <div class="admin-form-group">
                    <label class="admin-label" for="upfParent">Übergeordnete Seite (Verzeichnis)</label>
                    <select name="parent_id" id="upfParent" class="admin-input">
                        <option value="">— Hauptebene (Root) —</option>
                        <?php foreach ($pages_tree_for_modal as $pt): ?>
                            <option value="<?php echo (int)$pt['id']; ?>" data-parent="<?php echo $pt['parent_id'] ? (int)$pt['parent_id'] : 'root'; ?>">
                                <?php echo htmlspecialchars($pt['title_display'], ENT_QUOTES, 'UTF-8'); ?>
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

                <div class="admin-form-row" style="margin-top: 16px;">
                    <div class="admin-form-col">
                        <div class="admin-toggle-group" style="height: 100%; margin-bottom: 0; box-sizing: border-box;">
                            <label class="admin-toggle-label">
                                <input type="checkbox" name="hide_navbar_on_top" id="upfHideNavbarOnTop" value="1" class="admin-toggle-checkbox">
                                <strong>Navbar erst beim Scrollen einblenden</strong>
                            </label>
                            <small class="form-help-text" style="margin-left: 28px; margin-top: 6px;">
                                Aktiviert startet die Seite ohne Navbar (ideal für Hero-Videos).
                            </small>
                        </div>
                    </div>

                    <div class="admin-form-col">
                        <div class="admin-toggle-group" style="height: 100%; margin-bottom: 0; box-sizing: border-box;">
                            <label class="admin-toggle-label">
                                <input type="checkbox" name="show_in_navbar" id="upfShowInNavbar" value="1" class="admin-toggle-checkbox">
                                <strong>In Navigationsleiste (Navbar) anzeigen</strong>
                            </label>
                            <small class="form-help-text" style="margin-left: 28px; margin-top: 6px;">
                                Fügt diese Seite automatisch oben in die Navbar ein (Reihenfolge &amp; Extras unter „Navigation“).
                            </small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: SEO & SOCIAL (OPENGRAPH) -->
            <div id="upfTabSeo" style="display: none;">
                <div class="seo-serp-preview">
                    <div class="seo-serp-label">Google-Suchvorschau (Live)</div>
                    <div class="seo-serp-url" id="upfSerpUrl">filmrausch-production.com/</div>
                    <div class="seo-serp-title" id="upfSerpTitle">Filmrausch Production | Cinematic Storytelling</div>
                    <div class="seo-serp-desc" id="upfSerpDesc">Filmrausch Production aus Rostock – Experimental, Cinematic Storytelling für Kultur, Event, Imagefilm und Dokumentarfilm.</div>
                </div>

                <div class="admin-form-group">
                    <div class="seo-label-row">
                        <label class="admin-label" for="upfSeoTitle">Meta-Titel (optional)</label>
                        <span class="seo-char-count" id="upfSeoTitleCount">0 / 60</span>
                    </div>
                    <input type="text" name="seo_meta_title" id="upfSeoTitle" class="admin-input" maxlength="120" placeholder="Leer lassen für automatischen Titel (Seitentitel | Filmrausch Production)" oninput="updateSeoSerpPreview()">
                </div>

                <div class="admin-form-group">
                    <div class="seo-label-row">
                        <label class="admin-label" for="upfSeoDesc">Meta-Beschreibung (Google &amp; Social Snippet)</label>
                        <span class="seo-char-count" id="upfSeoDescCount">0 / 160</span>
                    </div>
                    <textarea name="seo_meta_description" id="upfSeoDesc" class="admin-input" rows="3" maxlength="320" placeholder="Kurze, einladende Zusammenfassung der Seite (optimal: 120–160 Zeichen)…" oninput="updateSeoSerpPreview()"></textarea>
                </div>

                <div class="admin-form-group">
                    <label class="admin-label">OpenGraph-Vorschaubild (WhatsApp, LinkedIn, Instagram &amp; X)</label>
                    <div class="media-slot-card">
                        <div class="media-slot-preview is-cover" id="upfSeoOgPreview" onclick="selectPageOgImage()">
                            <span>Kein Bild</span>
                        </div>
                        <div class="media-slot-info">
                            <strong>Social-Share-Vorschaubild (16:9)</strong>
                            <small>Empfohlen: 1200 × 630 px. Erscheint, wenn der Link dieser Seite geteilt wird.</small>
                            <div class="media-slot-actions">
                                <button type="button" class="admin-btn-outline admin-btn-small" onclick="selectPageOgImage()">Bild wählen</button>
                                <button type="button" class="admin-btn-delete admin-btn-small" id="upfSeoOgClearBtn" style="display: none;" onclick="clearPageOgImage()" title="Vorschaubild entfernen">✕</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="admin-toggle-group" style="margin-top: 16px; margin-bottom: 0;">
                    <label class="admin-toggle-label">
                        <input type="checkbox" name="seo_noindex" id="upfSeoNoindex" value="1" class="admin-toggle-checkbox">
                        <strong>Von Suchmaschinen ausschließen (<code>noindex, nofollow</code>)</strong>
                    </label>
                    <small class="form-help-text" style="margin-left: 28px; margin-top: 6px;">
                        Aktivieren für interne Testseiten, geschützte Kunden-Links oder rechtliche Pflichtseiten, die nicht bei Google erscheinen sollen.
                    </small>
                </div>
            </div>

            <div class="form-actions-right mt-30">
                <button type="button" class="admin-btn-secondary" onclick="closeUnifiedPageModal()">Abbrechen</button>
                <button type="submit" class="admin-btn" id="upfSaveBtn">Einstellungen speichern</button>
            </div>
        </form>
    </div>
</div>
