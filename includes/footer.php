    <?php
    if (!isset($base_path)) {
        $scriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $base_path  = (strpos($scriptPath, '/admin/') !== false) ? '../' : '';
    }
    include __DIR__ . '/components/footer_ui.php';
    ?>

    </div>

    <!-- Snapping Toggle Button -->
    <div class="snap-toggle" id="snapToggle" onclick="toggleSnap()">[ Snap: An ]</div>

    <?php if (!empty($is_logged_in_admin) && empty($is_admin_preview)): ?>
        <?php
        $adminEditHref  = !empty($cms_current_page_id)
            ? ($base_path . 'admin/edit_page.php?id=' . (int)$cms_current_page_id)
            : ($base_path . 'admin/manage_pages.php');
        $adminEditLabel = !empty($cms_is_draft_view)
            ? 'Entwurf · Im Backend bearbeiten'
            : (!empty($cms_current_page_id) ? 'Im Backend bearbeiten' : 'Backend öffnen');
        $adminBtnClass  = 'admin-live-edit-btn' . (!empty($cms_is_draft_view) ? ' is-draft' : '');
        ?>
        <a href="<?php echo htmlspecialchars($adminEditHref, ENT_QUOTES, 'UTF-8'); ?>"
           class="<?php echo $adminBtnClass; ?>"
           title="<?php echo htmlspecialchars($adminEditLabel, ENT_QUOTES, 'UTF-8'); ?>">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 20h9"></path>
                <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path>
            </svg>
            <span><?php echo htmlspecialchars($adminEditLabel, ENT_QUOTES, 'UTF-8'); ?></span>
        </a>
    <?php endif; ?>

    <?php
    // Dezentes Vorschau-Banner für Besucher mit geheimem Pre-Launch-Preview-Link (nicht für Admins oder im Snapshot)
    $isGuestPreview = empty($GLOBALS['fr_snapshot_render_mode'])
        && empty($is_logged_in_admin)
        && function_exists('frHasMaintenanceBypassAccess')
        && frHasMaintenanceBypassAccess();
    if ($isGuestPreview):
    ?>
        <div id="frGuestPreviewPill" style="position:fixed;left:18px;bottom:18px;z-index:5500;display:inline-flex;align-items:center;gap:10px;padding:8px 14px;border-radius:999px;background:rgba(10,17,24,0.92);border:1px solid rgba(223,202,155,0.55);color:var(--gold);font-family:var(--font-body);font-size:0.78rem;letter-spacing:0.03em;backdrop-filter:blur(8px);">
            <span>Vorschau-Modus · Pre-Launch</span>
            <button type="button" onclick="this.parentElement.remove()" aria-label="Hinweis ausblenden" style="background:none;border:none;color:var(--gold);cursor:pointer;font-size:0.9rem;line-height:1;padding:0;">✕</button>
        </div>
    <?php endif; ?>

    <!-- JavaScript Verknüpfung -->
    <script src="<?php echo htmlspecialchars(asset_url('assets/js/main.js', $base_path), ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script src="<?php echo htmlspecialchars(asset_url('assets/js/loading.js', $base_path), ENT_QUOTES, 'UTF-8'); ?>"></script>
</body>
</html>