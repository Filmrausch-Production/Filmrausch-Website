    </div> <!-- Ende .admin-main-content -->
    <?php include __DIR__ . '/admin_media_manager.php'; ?>

    <!-- GLOBALES SCHUTZ-MODAL BEI UNGESPEICHERTEN ÄNDERUNGEN -->
    <div class="admin-modal" id="unsavedChangesModal" role="dialog" aria-modal="true" aria-labelledby="unsavedModalTitle">
        <div class="modal-content modal-sm">
            <button type="button" class="modal-close" onclick="FilmrauschGuard.cancel()" aria-label="Schließen">✕</button>
            <h2 id="unsavedModalTitle" class="admin-page-title">Ungespeicherte Änderungen</h2>
            <p id="unsavedModalMessage" class="td-muted text-sm" style="margin-top: 12px; line-height: 1.55;">
                Du hast ungespeicherte Änderungen vorgenommen. Wenn du jetzt fortfährst, gehen diese Änderungen verloren.
            </p>
            <div class="form-actions-right mt-30" style="flex-wrap: wrap;">
                <button type="button" class="admin-btn-secondary" id="unsavedStayBtn" onclick="FilmrauschGuard.cancel()">Hier bleiben</button>
                <button type="button" class="admin-btn-delete" id="unsavedDiscardBtn" onclick="FilmrauschGuard.discard()">Verwerfen</button>
                <button type="button" class="admin-btn" id="unsavedSaveBtn" onclick="FilmrauschGuard.saveAndProceed()" style="display: none;">Speichern &amp; fortfahren</button>
            </div>
        </div>
    </div>

    <script src="../assets/js/admin.js"></script>
</body>

</html>
