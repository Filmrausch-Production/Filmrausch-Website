<?php
// admin/manage_users.php – Sichere Verwaltung aller Backend-Benutzerkonten
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/db.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Datenbankverbindung nicht verfügbar.</p><a href='dashboard.php' class='admin-btn'>Zurück</a></div>");
}

$currentAdminId = (int)($_SESSION['admin_user_id'] ?? 0);

/**
 * Verifiziert das aktuelle Passwort des eingeloggten Administrators vor jeder sicherheitskritischen Kontenänderung.
 */
function verifyCurrentAdminPassword(PDO $pdo, int $adminId, string $plainPassword): bool
{
    if ($adminId <= 0 || $plainPassword === '') {
        return false;
    }
    $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$adminId]);
    $hash = $stmt->fetchColumn();
    return is_string($hash) && verifyPasswordConstantTime($plainPassword, $hash);
}

// === AJAX HANDLER: BENUTZER ABRUFEN (GET) ===
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['action'] ?? '') === 'get_user') {
    header('Content-Type: application/json; charset=utf-8');
    $id   = (int)($_GET['id'] ?? 0);
    $stmt = $pdo->prepare("SELECT id, username, display_name, email, last_login_at, created_at FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode(
        $user ? ['success' => true, 'data' => $user] : ['success' => false, 'message' => 'Benutzerkonto nicht gefunden.'],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

// === AJAX HANDLER: BENUTZERKONTO ANLEGEN ODER BEARBEITEN (POST) ===
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'save_user') {
    header('Content-Type: application/json; charset=utf-8');

    if (!verifyAdminCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Ungültiges Sicherheits-Token. Bitte Seite neu laden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $currentPassword = (string)($_POST['current_password'] ?? '');
    if (!verifyCurrentAdminPassword($pdo, $currentAdminId, $currentPassword)) {
        echo json_encode(['success' => false, 'message' => 'Dein aktuelles Passwort zur Bestätigung ist nicht korrekt.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $userId          = !empty($_POST['user_id']) ? (int)$_POST['user_id'] : null;
    $username        = trim((string)($_POST['login'] ?? $_POST['username'] ?? ''));
    $displayName     = trim((string)($_POST['display_name'] ?? ''));
    $email           = trim((string)($_POST['email'] ?? ''));
    $newPassword     = (string)($_POST['password'] ?? $_POST['new_password'] ?? '');
    $confirmPassword = (string)($_POST['password_confirmation'] ?? $_POST['confirm_password'] ?? '');

    if ($err = validateAdminUsername($username)) {
        echo json_encode(['success' => false, 'message' => $err], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Bitte gib eine gültige E-Mail-Adresse ein (oder lasse das Feld leer).'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($userId === null && $newPassword === '') {
        echo json_encode(['success' => false, 'message' => 'Für ein neues Benutzerkonto muss ein Passwort vergeben werden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($newPassword !== '') {
        if ($newPassword !== $confirmPassword) {
            echo json_encode(['success' => false, 'message' => 'Die beiden neuen Passwörter stimmen nicht überein.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($pwErr = validateAdminPasswordStrength($newPassword)) {
            echo json_encode(['success' => false, 'message' => $pwErr], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    $displayNameVal = $displayName !== '' ? substr($displayName, 0, 100) : null;
    $emailVal       = $email !== '' ? substr($email, 0, 150) : null;

    try {
        if ($userId !== null) {
            if ($newPassword !== '') {
                $newHash = hashAdminPassword($newPassword);
                $stmt    = $pdo->prepare("UPDATE users SET username = ?, display_name = ?, email = ?, password = ? WHERE id = ?");
                $stmt->execute([$username, $displayNameVal, $emailVal, $newHash, $userId]);

                // Eigenes Konto geändert? Session-Bindung sofort erneuern (andere Geräte dieses Kontos werden ausgeloggt!)
                if ($userId === $currentAdminId) {
                    if (!headers_sent()) {
                        session_regenerate_id(true);
                    }
                    $_SESSION['admin_auth_hash']  = computeSessionAuthHash($newHash);
                    $_SESSION['last_regenerated'] = time();
                }
            } else {
                $stmt = $pdo->prepare("UPDATE users SET username = ?, display_name = ?, email = ? WHERE id = ?");
                $stmt->execute([$username, $displayNameVal, $emailVal, $userId]);
            }

            if ($userId === $currentAdminId) {
                $_SESSION['admin_user']         = $username;
                $_SESSION['admin_display_name'] = (string)($displayNameVal ?? '');
            }

            echo json_encode(['success' => true, 'message' => 'Benutzerkonto erfolgreich aktualisiert.'], JSON_UNESCAPED_UNICODE);
        } else {
            $newHash = hashAdminPassword($newPassword);
            $stmt    = $pdo->prepare("INSERT INTO users (username, display_name, email, password) VALUES (?, ?, ?, ?)");
            $stmt->execute([$username, $displayNameVal, $emailVal, $newHash]);

            echo json_encode(['success' => true, 'message' => 'Neues Benutzerkonto erfolgreich angelegt.'], JSON_UNESCAPED_UNICODE);
        }
    } catch (PDOException $e) {
        $msg = ($e->getCode() == 23000) ? 'Dieser Benutzername existiert bereits!' : 'Datenbankfehler beim Speichern.';
        echo json_encode(['success' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// === AJAX HANDLER: BENUTZERKONTO LÖSCHEN (POST) ===
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'delete_user') {
    header('Content-Type: application/json; charset=utf-8');

    if (!verifyAdminCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Ungültiges Sicherheits-Token. Bitte Seite neu laden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $targetId        = (int)($_POST['id'] ?? 0);
    $currentPassword = (string)($_POST['current_password'] ?? '');

    if ($targetId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Ungültige Benutzer-ID.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($targetId === $currentAdminId) {
        echo json_encode(['success' => false, 'message' => 'Du kannst dein eigenes aktuell angemeldetes Konto nicht löschen.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($totalUsers <= 1) {
        echo json_encode(['success' => false, 'message' => 'Das letzte verbleibende Administratorkonto kann nicht gelöscht werden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!verifyCurrentAdminPassword($pdo, $currentAdminId, $currentPassword)) {
        echo json_encode(['success' => false, 'message' => 'Dein aktuelles Passwort zur Bestätigung ist nicht korrekt.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$targetId]);
    echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
    exit;
}

// Alle Benutzerkonten abrufen
$users = $pdo->query("SELECT id, username, display_name, email, last_login_at, created_at FROM users ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

include __DIR__ . '/includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Benutzerkonten</h1>
            <p class="td-muted" style="margin-top: 6px;">Verwalte die Administratoren-Zugänge für das Backend. Alle Änderungen erfordern zur Sicherheit dein aktuelles Passwort.</p>
        </div>
        <button type="button" class="admin-btn" onclick="openUserModal('new')">+ Neuer Benutzer</button>
    </header>

    <div class="card mt-30">
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Benutzer</th>
                        <th>E-Mail</th>
                        <th>Letzte Anmeldung</th>
                        <th>Erstellt am</th>
                        <th class="td-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <?php
                        $isSelf      = ((int)$u['id'] === $currentAdminId);
                        $displayText = trim((string)($u['display_name'] ?? ''));
                        $lastLogin   = !empty($u['last_login_at']) ? date('d.m.Y, H:i', strtotime((string)$u['last_login_at'])) . ' Uhr' : 'Noch nie';
                        $createdAt   = !empty($u['created_at']) ? date('d.m.Y', strtotime((string)$u['created_at'])) : '—';
                        ?>
                        <tr class="clickable-row" onclick="openUserModal(<?php echo (int)$u['id']; ?>)">
                            <td class="td-bold">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <span><?php echo htmlspecialchars($displayText !== '' ? $displayText : (string)$u['username'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="td-muted text-sm" style="font-weight: normal;">@<?php echo htmlspecialchars((string)$u['username'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if ($isSelf): ?>
                                        <span class="admin-badge admin-badge-gold">Aktiv (Du)</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="td-muted"><?php echo !empty($u['email']) ? htmlspecialchars((string)$u['email'], ENT_QUOTES, 'UTF-8') : '—'; ?></td>
                            <td class="td-muted text-sm"><?php echo htmlspecialchars($lastLogin, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="td-muted text-sm"><?php echo htmlspecialchars($createdAt, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="actions td-right">
                                <div class="table-action-group">
                                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="event.stopPropagation(); openUserModal(<?php echo (int)$u['id']; ?>)">Bearbeiten</button>
                                    <?php if (!$isSelf && count($users) > 1): ?>
                                        <button type="button" class="admin-btn-delete admin-btn-small" onclick="event.stopPropagation(); openDeleteUserModal(<?php echo (int)$u['id']; ?>, '<?php echo htmlspecialchars((string)$u['username'], ENT_QUOTES, 'UTF-8'); ?>')">Löschen</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL: BENUTZER ANLEGEN / BEARBEITEN -->
<div class="admin-modal" id="userModal">
    <div class="modal-content modal-md">
        <button type="button" class="modal-close" onclick="closeUserModal()" aria-label="Schließen">✕</button>
        <h2 id="userModalTitle" class="admin-page-title">Benutzerkonto bearbeiten</h2>
        <p class="td-muted text-sm" style="margin-top: 6px; margin-bottom: 22px;">
            Passwörter werden mit Bcrypt (Cost 12) kryptographisch gehasht. Beim Ändern eines Passworts werden andere aktive Sitzungen dieses Kontos sofort beendet.
        </p>

        <!-- Formular 1: Ausschließlich Zugangsdaten des neuen/bearbeiteten Kontos (nach GitHub/HeyLogin-Vorlage) -->
        <form id="userForm" action="manage_users.php" method="POST" onsubmit="event.preventDefault(); saveUserAccount();" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($admin_csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="user_id" id="ufUserId" value="">

            <div class="admin-form-group">
                <label class="admin-label" for="ufUsername">Benutzername *</label>
                <input type="text" name="login" id="ufUsername" class="admin-input" autocapitalize="off" autocorrect="off" autocomplete="username webauthn" placeholder="z. B. shiva" minlength="3" maxlength="50" required>
                <small class="form-help-text">3–50 Zeichen: Buchstaben, Zahlen, Punkt, Bindestrich, Unterstrich.</small>
            </div>

            <div class="admin-form-row" style="margin-top: 16px;">
                <div class="admin-form-col">
                    <label class="admin-label" for="ufNewPassword" id="ufNewPasswordLabel">Neues Passwort</label>
                    <input type="password" name="password" id="ufNewPassword" class="admin-input" autocomplete="new-password" oninput="updatePasswordStrengthHint(this.value)" placeholder="Mind. 12 Zeichen">
                </div>
                <div class="admin-form-col">
                    <label class="admin-label" for="ufConfirmPassword">Passwort wiederholen</label>
                    <input type="password" name="password_confirmation" id="ufConfirmPassword" class="admin-input" autocomplete="new-password" placeholder="Zur Sicherheit wiederholen">
                </div>
            </div>
            <small id="ufPasswordHint" class="form-help-text" style="margin-top: -8px; margin-bottom: 18px;">
                Mindestens 12 Zeichen mit Groß-/Kleinbuchstaben + Zahl/Sonderzeichen (oder eine Passphrase ab 16 Zeichen).
            </small>

            <div class="admin-form-row" style="margin-top: 18px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.08);">
                <div class="admin-form-col">
                    <label class="admin-label" for="ufDisplayName">Anzeigename (optional)</label>
                    <input type="text" name="display_name" id="ufDisplayName" class="admin-input" autocomplete="off" data-lpignore="true" data-1p-ignore="true" placeholder="z. B. Shiva" maxlength="100">
                </div>
                <div class="admin-form-col">
                    <label class="admin-label" for="ufEmail">E-Mail-Adresse (optional)</label>
                    <input type="email" name="email" id="ufEmail" class="admin-input" autocomplete="off" data-lpignore="true" data-1p-ignore="true" placeholder="name@filmrausch-production.com" maxlength="150">
                </div>
            </div>
            <button type="submit" style="display: none;" tabindex="-1" aria-hidden="true"></button>
        </form>

        <!-- Formular 2: Getrennte Sicherheitsbestätigung mit eigenem Admin-Passwort (ohne zweites username-Feld im Modal) -->
        <form id="userAuthConfirmForm" onsubmit="event.preventDefault(); saveUserAccount();" autocomplete="on">
            <div class="admin-toggle-group" style="margin-top: 16px;">
                <label class="admin-label" for="ufCurrentPassword" style="color: var(--gold);">🔒 Sicherheitsbestätigung: Dein aktuelles Passwort *</label>
                <input type="password" name="current_password" id="ufCurrentPassword" class="admin-input" autocomplete="current-password" placeholder="Dein eigenes aktuelles Admin-Passwort" required>
            </div>

            <div id="userFormError" class="admin-alert admin-alert-error" style="display: none; margin-top: 14px; margin-bottom: 0;"></div>

            <div class="form-actions-right mt-30">
                <button type="button" class="admin-btn-secondary" onclick="closeUserModal()">Abbrechen</button>
                <button type="submit" class="admin-btn" id="ufSaveBtn">Speichern</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: BENUTZERKONTO LÖSCHEN -->
<div class="admin-modal" id="deleteUserModal">
    <div class="modal-content modal-sm">
        <button type="button" class="modal-close" onclick="closeDeleteUserModal()" aria-label="Schließen">✕</button>
        <h2 class="admin-page-title">Benutzerkonto löschen</h2>
        <p class="td-muted text-sm" style="margin-top: 10px; line-height: 1.5;">
            Möchtest du das Benutzerkonto <strong id="duTargetName" style="color: var(--white);"></strong> wirklich unwiderruflich entfernen? Alle aktiven Sitzungen dieses Kontos werden sofort beendet.
        </p>

        <form id="deleteUserForm" onsubmit="event.preventDefault(); confirmDeleteUser();" style="margin-top: 20px;">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($admin_csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="id" id="duUserId" value="">

            <div class="admin-form-group">
                <label class="admin-label" for="duCurrentPassword" style="color: var(--gold);">🔒 Dein aktuelles Passwort zur Bestätigung *</label>
                <input type="password" name="current_password" id="duCurrentPassword" class="admin-input" autocomplete="current-password" required>
            </div>

            <div id="deleteUserError" class="admin-alert admin-alert-error" style="display: none;"></div>

            <div class="form-actions-right mt-30">
                <button type="button" class="admin-btn-secondary" onclick="closeDeleteUserModal()">Abbrechen</button>
                <button type="submit" class="admin-btn-delete" id="duSubmitBtn">Endgültig löschen</button>
            </div>
        </form>
    </div>
</div>

<script>
const userModal = document.getElementById('userModal');
const deleteUserModal = document.getElementById('deleteUserModal');
let initialUserFormState = '';

function serializeUserModalForm() {
    const form = document.getElementById('userForm');
    if (!form) return '';
    return new URLSearchParams(new FormData(form)).toString();
}

function isUserModalDirty() {
    return Boolean(userModal && userModal.classList.contains('active'))
        && initialUserFormState !== ''
        && serializeUserModalForm() !== initialUserFormState;
}

if (userModal) {
    userModal.addEventListener('click', (e) => {
        if (e.target === userModal) closeUserModal();
    });
}
if (deleteUserModal) {
    deleteUserModal.addEventListener('click', (e) => {
        if (e.target === deleteUserModal) closeDeleteUserModal();
    });
}

function showUserError(boxId, message) {
    const el = document.getElementById(boxId);
    if (!el) return;
    if (!message) {
        el.style.display = 'none';
        el.innerText = '';
    } else {
        el.style.display = 'block';
        el.innerText = message;
    }
}

function updatePasswordStrengthHint(pw) {
    const hint = document.getElementById('ufPasswordHint');
    if (!hint) return;
    if (!pw) {
        hint.style.color = '';
        hint.innerText = 'Mindestens 12 Zeichen mit Groß-/Kleinbuchstaben + Zahl/Sonderzeichen (oder eine Passphrase ab 16 Zeichen).';
        return;
    }
    const len = Array.from(pw).length;
    const hasLower = /[a-zäöüß]/.test(pw);
    const hasUpper = /[A-ZÄÖÜ]/.test(pw);
    const hasNumSpec = /[0-9\W_]/.test(pw);

    if (len >= 16 || (len >= 12 && hasLower && hasUpper && hasNumSpec)) {
        hint.style.color = 'var(--green)';
        hint.innerText = '✓ Starkes Passwort (' + len + ' Zeichen).';
    } else {
        hint.style.color = 'var(--orange)';
        hint.innerText = 'Noch zu schwach (' + len + '/12 Zeichen – Groß-, Kleinbuchstaben + Zahl/Sonderzeichen oder mind. 16 Zeichen).';
    }
}

async function openUserModal(id) {
    const form = document.getElementById('userForm');
    const confirmForm = document.getElementById('userAuthConfirmForm');
    if (!form) return;
    form.reset();
    if (confirmForm) confirmForm.reset();
    showUserError('userFormError', '');
    updatePasswordStrengthHint('');

    const idInput = document.getElementById('ufUserId');
    const titleEl = document.getElementById('userModalTitle');
    const pwLabel = document.getElementById('ufNewPasswordLabel');
    const pwInput = document.getElementById('ufNewPassword');
    const confirmInput = document.getElementById('ufConfirmPassword');
    const saveBtn = document.getElementById('ufSaveBtn');

    if (id === 'new') {
        idInput.value = '';
        titleEl.innerText = 'Neuen Benutzer anlegen';
        pwLabel.innerText = 'Passwort *';
        pwInput.required = true;
        confirmInput.required = true;
        saveBtn.innerText = 'Benutzer anlegen';
        userModal.classList.add('active');
        initialUserFormState = serializeUserModalForm();
        setTimeout(() => document.getElementById('ufUsername')?.focus(), 50);
        return;
    }

    titleEl.innerText = 'Lade Benutzerdaten…';
    pwLabel.innerText = 'Neues Passwort (leer lassen = unverändert)';
    pwInput.required = false;
    confirmInput.required = false;
    saveBtn.innerText = 'Änderungen speichern';
    userModal.classList.add('active');

    try {
        const res = await fetch('manage_users.php?action=get_user&id=' + encodeURIComponent(id));
        const json = await res.json();
        if (json.success && json.data) {
            titleEl.innerText = 'Benutzerkonto bearbeiten';
            idInput.value = json.data.id;
            document.getElementById('ufUsername').value = json.data.username || '';
            document.getElementById('ufDisplayName').value = json.data.display_name || '';
            document.getElementById('ufEmail').value = json.data.email || '';
            initialUserFormState = serializeUserModalForm();
        } else {
            alert(json.message || 'Fehler beim Laden.');
            closeUserModal(true);
        }
    } catch (e) {
        alert('Fehler beim Laden der Benutzerdaten.');
        closeUserModal(true);
    }
}

function closeUserModal(force = false) {
    if (!userModal) return;
    if (!force && isUserModalDirty() && window.FilmrauschGuard) {
        window.FilmrauschGuard.confirmLeave({
            message: 'Du hast ungespeicherte Änderungen an diesem Benutzerkonto. Möchtest du das Fenster wirklich schließen?',
            onDiscard: () => closeUserModal(true),
        });
        return;
    }
    initialUserFormState = '';
    userModal.classList.remove('active');
}

async function saveUserAccount() {
    const form = document.getElementById('userForm');
    const confirmForm = document.getElementById('userAuthConfirmForm');
    const saveBtn = document.getElementById('ufSaveBtn');
    if (!form || !confirmForm || !saveBtn) return;

    if (!form.reportValidity() || !confirmForm.reportValidity()) {
        return;
    }

    showUserError('userFormError', '');
    const oldText = saveBtn.innerText;
    saveBtn.innerText = 'Speichert…';
    saveBtn.disabled = true;

    const formData = new FormData(form);
    formData.append('current_password', document.getElementById('ufCurrentPassword')?.value || '');
    formData.append('action', 'save_user');

    try {
        const res = await fetch('manage_users.php', { method: 'POST', body: formData });
        const json = await res.json();
        if (json.success) {
            initialUserFormState = '';
            if (window.FilmrauschGuard) window.FilmrauschGuard.allowNextUnload();
            location.reload();
        } else {
            showUserError('userFormError', json.message || 'Fehler beim Speichern.');
        }
    } catch (e) {
        showUserError('userFormError', 'Netzwerkfehler beim Speichern.');
    } finally {
        saveBtn.innerText = oldText;
        saveBtn.disabled = false;
    }
}

function openDeleteUserModal(id, username) {
    document.getElementById('deleteUserForm')?.reset();
    document.getElementById('duUserId').value = id;
    document.getElementById('duTargetName').innerText = '@' + username;
    showUserError('deleteUserError', '');
    deleteUserModal.classList.add('active');
    setTimeout(() => document.getElementById('duCurrentPassword')?.focus(), 50);
}

function closeDeleteUserModal() {
    if (deleteUserModal) deleteUserModal.classList.remove('active');
}

async function confirmDeleteUser() {
    const form = document.getElementById('deleteUserForm');
    const btn = document.getElementById('duSubmitBtn');
    if (!form || !btn) return;

    showUserError('deleteUserError', '');
    const oldText = btn.innerText;
    btn.innerText = 'Löscht…';
    btn.disabled = true;

    const formData = new FormData(form);
    formData.append('action', 'delete_user');

    try {
        const res = await fetch('manage_users.php', { method: 'POST', body: formData });
        const json = await res.json();
        if (json.success) {
            initialUserFormState = '';
            if (window.FilmrauschGuard) window.FilmrauschGuard.allowNextUnload();
            location.reload();
        } else {
            showUserError('deleteUserError', json.message || 'Fehler beim Löschen.');
        }
    } catch (e) {
        showUserError('deleteUserError', 'Netzwerkfehler beim Löschen.');
    } finally {
        btn.innerText = oldText;
        btn.disabled = false;
    }
}
window.addEventListener('DOMContentLoaded', () => {
    if (window.FilmrauschGuard && userModal) {
        window.FilmrauschGuard.register('userModal', {
            isDirty: () => isUserModalDirty(),
        });
    }
});
</script>

<?php include __DIR__ . '/includes/admin_footer.php'; ?>
