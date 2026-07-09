<?php
/**
 * SiTensi - Konfigurasi Aplikasi & Koneksi Database
 * ---------------------------------------------------
 * Perbaikan dari versi sebelumnya:
 * - Database sungguhan (MySQL via PDO), bukan array palsu di $_SESSION
 * - Password di-hash (password_hash / password_verify), tidak plain text
 * - Semua query pakai prepared statement (aman dari SQL Injection)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ------------------- Kredensial Database -------------------
// Sesuaikan dengan pengaturan server Anda (XAMPP/Laragon default di bawah ini)
define('DB_HOST', 'localhost');
define('DB_NAME', 'sitensi_db');
define('DB_USER', 'root');
define('DB_PASS', '');

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Koneksi database gagal. Pastikan database "sitensi_db" sudah diimpor dari database.sql. Detail: ' . $e->getMessage());
}

// ------------------- Koleksi Doa & Motivasi -------------------
$prayers = [
    "Semoga detak jantung Anda selalu stabil hari ini. Ingat, ketenangan adalah kunci kesehatan pembuluh darah Anda. ❤️",
    "Kesehatan adalah berkah paling indah. Mari bersama-sama mengontrol tensi darah agar bisa terus berkumpul bahagia bersama keluarga. 🌿",
    "Setiap langkah kaki kecil dan segelas air putih hangat hari ini adalah investasi kesehatan bagi masa depan Anda. Tetap semangat!",
    "Hari baru, harapan baru. Semoga tekanan darah Anda hari ini berada dalam zona hijau dan tubuh Anda dipenuhi stamina sehat.",
    "Kami mendoakan agar pikiran Anda dilingkupi kedamaian hari ini. Kurangi garam, perbanyak senyuman, sehat selalu bersama SiTensi!"
];

// ------------------- Helper Evaluasi Tekanan Darah -------------------
function isBPHigh($sys, $dia) {
    return $sys >= 140 || $dia >= 90;
}

function isBPWarning($sys, $dia) {
    return (($sys >= 120 && $sys < 140) || ($dia >= 80 && $dia < 90));
}

function evaluateBP($sys, $dia) {
    if (isBPHigh($sys, $dia)) {
        return [
            'label' => 'Hipertensi (Tinggi)',
            'color' => 'text-red-500 bg-red-50 border-red-200',
            'desc'  => 'Kurangi asupan garam segera, hindari stres, pastikan minum obat teratur, dan konsultasikan dengan dokter.'
        ];
    } elseif (isBPWarning($sys, $dia)) {
        return [
            'label' => 'Pre-Hipertensi',
            'color' => 'text-orange-500 bg-orange-50 border-orange-200',
            'desc'  => 'Waspada. Batasi konsumsi asin & makanan olahan. Perbanyak aktivitas fisik ringan & air putih.'
        ];
    } else {
        return [
            'label' => 'Normal (Sehat)',
            'color' => 'text-green-600 bg-green-50 border-green-200',
            'desc'  => 'Luar biasa! Tekanan darah Anda optimal. Pertahankan gaya hidup sehat Anda.'
        ];
    }
}

// ------------------- Helper Tanggal Indonesia -------------------
function tgl_indo($tanggal) {
    $bulan = [1 => 'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $split = explode('-', $tanggal);
    return $split[2] . ' ' . $bulan[(int)$split[1]] . ' ' . $split[0];
}

function hari_indo($timestamp) {
    $days = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    return $days[(int)date('w', $timestamp)];
}

function sapaan_waktu() {
    $hour = (int)date('H');
    if ($hour >= 4 && $hour < 11) return 'Pagi';
    if ($hour >= 11 && $hour < 15) return 'Siang';
    if ($hour >= 15 && $hour < 18) return 'Sore';
    return 'Malam';
}

// ------------------- Helper Otentikasi -------------------
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

/**
 * Ambil data user lengkap dari database berdasarkan ID di session.
 * Selalu mengambil data terbaru (bukan cache session) supaya konsisten.
 */
function getCurrentUser(PDO $pdo) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        // Data user tidak ditemukan (mungkin sudah dihapus) -> paksa logout
        session_destroy();
        header('Location: login.php');
        exit;
    }

    return $user;
}

/**
 * Ambil riwayat tensi 7 hari terakhir milik seorang user, urut tanggal menaik,
 * lengkap dengan label hari dalam Bahasa Indonesia.
 */
function getBPHistory(PDO $pdo, $userId) {
    $stmt = $pdo->prepare('SELECT * FROM bp_history WHERE user_id = ? ORDER BY tanggal DESC LIMIT 7');
    $stmt->execute([$userId]);
    $rows = array_reverse($stmt->fetchAll());

    $history = [];
    foreach ($rows as $row) {
        $history[] = [
            'id'  => $row['id'],
            'day' => hari_indo(strtotime($row['tanggal'])),
            'date'=> $row['tanggal'],
            'sys' => (int)$row['sistolik'],
            'dia' => (int)$row['diastolik'],
        ];
    }
    return $history;
}

function getMeds(PDO $pdo, $userId) {
    $stmt = $pdo->prepare('SELECT * FROM meds WHERE user_id = ? ORDER BY jam ASC');
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}
