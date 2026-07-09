<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Hapus semua data session dan hancurkan session secara menyeluruh
$_SESSION = [];
session_destroy();

header('Location: login.php');
exit;
