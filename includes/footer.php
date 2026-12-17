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

    <!-- JavaScript Verknüpfung -->
    <script src="<?php echo htmlspecialchars(asset_url('assets/js/main.js', $base_path), ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script src="<?php echo htmlspecialchars(asset_url('assets/js/loading.js', $base_path), ENT_QUOTES, 'UTF-8'); ?>"></script>
</body>
</html>