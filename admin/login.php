<?php
// admin/login.php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/../includes/db.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

startSecureAdminSession();

// Bereits vollständig authentifizierte Admins direkt weiterleiten
if (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true && !empty($_SESSION['admin_user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error  = '';
$notice = '';

$reason = (string)($_GET['reason'] ?? '');
if ($reason === 'timeout') {
    $notice = 'Deine Sitzung wurde aus Sicherheitsgründen nach längerer Inaktivität beendet.';
} elseif ($reason === 'expired') {
    $notice = 'Bitte melde dich erneut an, da sich deine Kontodaten geändert haben.';
} elseif ($reason === 'logged_out') {
    $notice = 'Du wurdest sicher abgemeldet.';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $submittedCsrf = (string)($_POST['csrf_token'] ?? '');
    $username      = trim((string)($_POST['username'] ?? ''));
    $password      = (string)($_POST['password'] ?? '');

    if (!verifyAdminCsrfToken($submittedCsrf)) {
        $error = 'Ungültiges Sicherheits-Token. Bitte lade die Seite neu und versuche es erneut.';
    } elseif (!($pdo instanceof PDO)) {
        $error = 'Datenbankverbindung nicht verfügbar.';
    } else {
        $clientIp       = getClientIpAddress();
        $lockoutMinutes = checkLoginRateLimitMinutes($pdo, $clientIp);

        if ($lockoutMinutes > 0) {
            $error = 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte warte noch ' . $lockoutMinutes . ' Minute' . ($lockoutMinutes === 1 ? '' : 'n') . '.';
        } else {
            $stmt = $pdo->prepare("SELECT id, username, display_name, password FROM users WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            $storedHash = $user ? (string)$user['password'] : null;

            // Zeitkonstante Verifikation (führt immer echten Bcrypt Cost-12 Hash durch -> kein Username-Timing-Leak!)
            if ($user && verifyPasswordConstantTime($password, $storedHash)) {
                $finalHash = (string)$user['password'];

                // Automatisches Rehash-Upgrade falls sich der Kostenfaktor künftig erhöht
                if (needsAdminPasswordRehash($finalHash)) {
                    $finalHash = hashAdminPassword($password);
                    $rehashStmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $rehashStmt->execute([$finalHash, (int)$user['id']]);
                }

                // Fehlversuche dieser IP löschen & Login-Zeitstempel speichern
                clearFailedLoginAttempts($pdo, $clientIp);
                $pdo->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")->execute([(int)$user['id']]);

                // Schutz gegen Session-Fixation: komplett neue Session-ID + neues CSRF-Token generieren!
                if (!headers_sent()) {
                    session_regenerate_id(true);
                }

                $_SESSION['admin_logged_in']    = true;
                $_SESSION['admin_user_id']      = (int)$user['id'];
                $_SESSION['admin_user']         = (string)$user['username'];
                $_SESSION['admin_display_name'] = trim((string)($user['display_name'] ?? ''));
                $_SESSION['admin_auth_hash']    = computeSessionAuthHash($finalHash);
                $_SESSION['last_activity']      = time();
                $_SESSION['last_regenerated']   = time();
                $_SESSION['csrf_token']         = bin2hex(random_bytes(32));

                header('Location: dashboard.php');
                exit;
            } else {
                recordFailedLoginAttempt($pdo, $clientIp, $username);
                $error = 'Falscher Benutzername oder Passwort.';
            }
        }
    }
}

$csrfToken = getAdminCsrfToken();
?>
<?php require_once __DIR__ . '/../includes/helpers.php'; ?>
<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Filmrausch CMS | Anmeldung</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/fonts.css', '../'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/variables.css', '../'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/admin.css', '../'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="96x96" href="../assets/img/system/favicon-96x96.png">
    <style>
        body {
            background-color: var(--navy);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
            box-sizing: border-box;
            font-family: var(--font-body);
            color: var(--white);
        }

        .login-card {
            background: rgba(5, 8, 12, 0.72);
            backdrop-filter: blur(10px);
            padding: 40px 36px;
            border-radius: 8px;
            border: 1px solid rgba(223, 202, 155, 0.22);
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.65);
            width: 100%;
            max-width: 390px;
            box-sizing: border-box;
        }

        .login-brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            margin-bottom: 28px;
            text-align: center;
        }

        .login-brand img {
            width: 44px;
            height: 44px;
        }

        .login-brand h1 {
            margin: 0;
            color: var(--gold);
            font-family: var(--font-heading);
            font-size: 1.35rem;
            font-weight: 600;
            letter-spacing: 0.5px;
        }

        .login-brand p {
            margin: 0;
            font-size: 0.85rem;
            color: rgba(255, 255, 255, 0.55);
        }

        .password-input-wrap {
            position: relative;
            display: flex;
            align-items: center;
        }

        .password-input-wrap .admin-input {
            padding-right: 42px;
        }

        .pw-toggle-btn {
            position: absolute;
            right: 8px;
            background: transparent;
            border: none;
            color: rgba(255, 255, 255, 0.5);
            cursor: pointer;
            font-size: 0.82rem;
            padding: 4px 6px;
            border-radius: 4px;
        }

        .pw-toggle-btn:hover {
            color: var(--gold);
        }

        .login-notice {
            background: rgba(223, 202, 155, 0.08);
            border: 1px solid rgba(223, 202, 155, 0.35);
            color: var(--gold);
            padding: 11px 14px;
            border-radius: 5px;
            font-size: 0.84rem;
            margin-bottom: 18px;
            line-height: 1.45;
        }

        .login-error {
            background: rgba(231, 76, 60, 0.12);
            border: 1px solid rgba(231, 76, 60, 0.45);
            color: #ff7675;
            padding: 11px 14px;
            border-radius: 5px;
            font-size: 0.84rem;
            margin-bottom: 18px;
            line-height: 1.45;
        }
    </style>
</head>

<body>
    <div class="login-card">
        <div class="login-brand">
            <img src="../assets/img/system/Filmrausch Icon Gold Transparent.svg" alt="Filmrausch">
            <div>
                <h1>Filmrausch CMS</h1>
                <p>Geschützter Administrationsbereich</p>
            </div>
        </div>

        <?php if ($notice !== '' && $error === ''): ?>
            <div class="login-notice"><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="login-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

            <div class="admin-form-group">
                <label class="admin-label" for="loginUsername">Benutzername</label>
                <input type="text" id="loginUsername" name="username" class="admin-input" autocomplete="username" required autofocus>
            </div>

            <div class="admin-form-group">
                <label class="admin-label" for="loginPassword">Passwort</label>
                <div class="password-input-wrap">
                    <input type="password" id="loginPassword" name="password" class="admin-input" autocomplete="current-password" required>
                    <button type="button" class="pw-toggle-btn" onclick="const i=document.getElementById('loginPassword'); const show=i.type==='password'; i.type=show?'text':'password'; this.setAttribute('aria-pressed', String(show)); this.style.color=show?'var(--gold)':'';" title="Passwort anzeigen/verbergen" aria-label="Passwort anzeigen/verbergen" aria-pressed="false">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="admin-btn" style="width: 100%; margin-top: 8px;">Sicher anmelden</button>
        </form>
    </div>
</body>

</html>