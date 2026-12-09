<?php
// admin/login.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../includes/db.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

// Wenn man schon eingeloggt ist, direkt zum Dashboard leiten
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header("Location: dashboard.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        $error = 'Datenbankverbindung nicht verfügbar.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, (string)$user['password'])) {
            // Login erfolgreich!
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_user']      = $user['username'];

            header("Location: dashboard.php");
            exit;
        } else {
            $error = 'Falscher Benutzername oder Passwort.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Filmrausch CMS | Login</title>
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@400;500;600;700&family=Work+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/variables.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="icon" href="../assets/img/system/Filmrausch Icon Rund.svg" type="image/svg+xml">
    <style>
        body {
            background-color: var(--navy);
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
            font-family: var(--font-body);
            color: white;
        }

        .login-box {
            background: rgba(0, 0, 0, 0.5);
            padding: 40px;
            border-radius: 8px;
            border: 1px solid rgba(223, 202, 155, 0.2);
            width: 100%;
            max-width: 350px;
            text-align: center;
        }

        .login-box h2 {
            color: var(--gold);
            font-family: var(--font-heading);
            margin-bottom: 25px;
        }

        input {
            width: 100%;
            padding: 12px;
            margin-bottom: 15px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(223, 202, 155, 0.3);
            color: white;
            border-radius: 4px;
            box-sizing: border-box;
        }

        button {
            width: 100%;
            padding: 12px;
            background: var(--gold);
            color: var(--navy);
            border: none;
            font-weight: bold;
            cursor: pointer;
            border-radius: 4px;
            text-transform: uppercase;
        }

        button:hover {
            opacity: 0.9;
        }

        .error {
            color: #ff6b6b;
            margin-bottom: 15px;
            font-size: 0.9rem;
        }
    </style>
</head>

<body>
    <div class="login-box">
        <h2>Admin Login</h2>
        <?php if ($error !== ''): ?><div class="error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
        <form method="POST">
            <input type="text" name="username" placeholder="Benutzername" required>
            <input type="password" name="password" placeholder="Passwort" required>
            <button type="submit">Einloggen</button>
        </form>
    </div>
</body>

</html>