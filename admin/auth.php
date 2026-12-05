<?php
// admin/auth.php
session_start();

// Wenn keine gültige Login-Session existiert, rigoros zum Login zurückschicken
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}
