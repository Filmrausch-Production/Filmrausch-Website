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

    <!-- JavaScript Verknüpfung -->
    <script src="<?php echo $base_path; ?>assets/js/main.js"></script>
    <script src="<?php echo $base_path; ?>assets/js/loading.js"></script>
</body>
</html>