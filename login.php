<?php
require_once 'config.php';

// Sudah login? langsung ke dashboard
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error_msg = '';
$auth_mode = (isset($_GET['mode']) && $_GET['mode'] === 'register') ? 'register' : 'login';
$current_prayer = $prayers[array_rand($prayers)];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ---------------- LOGIN ----------------
    if (isset($_POST['action_login'])) {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_email'] = $user['email'];
            header('Location: index.php');
            exit;
        } else {
            $error_msg = 'Alamat email atau kata sandi Anda salah.';
        }

    // ---------------- REGISTER ----------------
    } elseif (isset($_POST['action_register'])) {
        $name     = trim($_POST['name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $agree    = isset($_POST['agreeTerms']);

        if (!$agree) {
            $error_msg = 'Anda harus menyetujui syarat layanan SiTensi untuk melanjutkan pendaftaran.';
        } elseif ($name === '' || $email === '' || $password === '') {
            $error_msg = 'Semua kolom wajib diisi.';
        } elseif (strlen($password) < 6) {
            $error_msg = 'Kata sandi minimal 6 karakter.';
        } else {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);

            if ($stmt->fetch()) {
                $error_msg = 'Alamat email ini sudah terdaftar. Silakan masuk.';
            } else {
                $pdo->beginTransaction();
                try {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare(
                        'INSERT INTO users (email, password, name, age, gender, step_goal, current_steps, weight, height, water_intake)
                         VALUES (?, ?, ?, 35, "Laki-laki", 8000, 0, 60.0, 165.0, 0.00)'
                    );
                    $stmt->execute([$email, $hash, $name]);
                    $newUserId = $pdo->lastInsertId();

                    // Buat riwayat tensi default 7 hari terakhir (120/80)
                    $bpStmt = $pdo->prepare(
                        'INSERT INTO bp_history (user_id, tanggal, sistolik, diastolik) VALUES (?, ?, 120, 80)'
                    );
                    for ($i = 6; $i >= 0; $i--) {
                        $date = date('Y-m-d', strtotime("-$i days"));
                        $bpStmt->execute([$newUserId, $date]);
                    }

                    $pdo->commit();

                    $_SESSION['user_id'] = $newUserId;
                    $_SESSION['user_email'] = $email;
                    header('Location: index.php?registered=1');
                    exit;
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error_msg = 'Pendaftaran gagal, silakan coba lagi.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SiTensi - Log Masuk</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .animate-in { animation: fadeIn 0.4s ease-out forwards; }
        .zoom-in-95 { animation: zoomIn 0.3s ease-out forwards; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes zoomIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
    </style>
</head>
<body class="bg-slate-50 antialiased flex flex-col justify-center items-center min-h-screen p-6 relative overflow-hidden">
    <div class="absolute top-[-10%] left-[-10%] w-[50%] h-[50%] bg-blue-200/40 rounded-full blur-3xl z-0"></div>
    <div class="absolute bottom-[-10%] right-[-10%] w-[60%] h-[60%] bg-orange-200/30 rounded-full blur-3xl z-0"></div>

    <div class="w-full max-w-md bg-white/85 backdrop-blur-md rounded-3xl shadow-xl border border-slate-100 p-8 relative z-10 animate-in zoom-in-95">
        <div class="text-center mb-5">
            <div class="w-14 h-14 bg-blue-100 rounded-2xl flex items-center justify-center mx-auto mb-2 border-2 border-white shadow-md">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-9 h-9 text-blue-600"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>
            </div>
            <h1 class="text-3xl font-extrabold text-blue-700">Si<span class="text-orange-500">Tensi</span></h1>
            <p class="text-[11px] text-slate-500 mt-0.5 font-semibold">Pemantau Tekanan Darah Cerdas Indonesia</p>
        </div>

        <div class="bg-gradient-to-br from-orange-400/10 to-orange-500/5 border border-orange-200/50 rounded-2xl p-4 mb-6 text-center">
            <p class="text-xs text-orange-700 leading-relaxed font-semibold italic">"<?php echo htmlspecialchars($current_prayer); ?>"</p>
        </div>

        <?php if (!empty($error_msg)): ?>
            <div class="bg-red-50 border border-red-200 text-red-600 text-xs p-3 rounded-xl mb-4 font-medium flex items-start gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 mt-0.5 flex-shrink-0"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
                <span><?php echo htmlspecialchars($error_msg); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($auth_mode === 'login'): ?>
            <form method="POST" class="space-y-4">
                <h2 class="text-base font-bold text-slate-800 mb-1">Masuk ke Akun Anda</h2>
                <div class="relative">
                    <span class="absolute left-3 top-3.5 text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                    </span>
                    <input type="email" name="email" required placeholder="Masukkan Email" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" class="w-full bg-slate-50/50 border border-slate-200 rounded-xl py-2.5 pl-10 pr-4 text-sm outline-none focus:ring-2 focus:ring-blue-300" />
                </div>
                <div class="relative">
                    <span class="absolute left-3 top-3.5 text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    </span>
                    <input type="password" name="password" required placeholder="Maukkan Password" class="w-full bg-slate-50/50 border border-slate-200 rounded-xl py-2.5 pl-10 pr-4 text-sm outline-none focus:ring-2 focus:ring-blue-300" />
                </div>
                <button type="submit" name="action_login" class="w-full py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl transition-all shadow-md">Masuk Sekarang</button>
                <div class="text-center text-xs text-slate-500 pt-1">
                    Belum punya akun? <a href="login.php?mode=register" class="text-orange-500 font-bold hover:underline">Daftar Sekarang</a>
                </div>
            </form>
        <?php else: ?>
            <form method="POST" class="space-y-4">
                <h2 class="text-base font-bold text-slate-800 mb-1">Daftar Akun SiTensi</h2>
                <div class="relative">
                    <span class="absolute left-3 top-3.5 text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    </span>
                    <input type="text" name="name" required placeholder="Nama Lengkap" value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" class="w-full bg-slate-50/50 border border-slate-200 rounded-xl py-2.5 pl-10 pr-4 text-sm outline-none focus:ring-2 focus:ring-blue-300" />
                </div>
                <div class="relative">
                    <span class="absolute left-3 top-3.5 text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                    </span>
                    <input type="email" name="email" required placeholder="Alamat Email" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" class="w-full bg-slate-50/50 border border-slate-200 rounded-xl py-2.5 pl-10 pr-4 text-sm outline-none focus:ring-2 focus:ring-blue-300" />
                </div>
                <div class="relative">
                    <span class="absolute left-3 top-3.5 text-slate-400">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    </span>
                    <input type="password" name="password" required minlength="6" placeholder="Kata Sandi Baru (min. 6 karakter)" class="w-full bg-slate-50/50 border border-slate-200 rounded-xl py-2.5 pl-10 pr-4 text-sm outline-none focus:ring-2 focus:ring-blue-300" />
                </div>
                <div class="flex items-start pl-1">
                    <input type="checkbox" name="agreeTerms" id="agreeTerms" class="mt-1 mr-2 rounded text-blue-600 focus:ring-blue-400" <?php echo isset($_POST['agreeTerms']) ? 'checked' : ''; ?>>
                    <label for="agreeTerms" class="text-[11px] text-slate-500 leading-tight">Saya menyetujui Kebijakan Privasi SiTensi dan bersedia memantau kesehatan rutin.</label>
                </div>
                <button type="submit" name="action_register" class="w-full py-3 bg-orange-500 hover:bg-orange-600 text-white font-bold rounded-xl transition-all shadow-md">Daftar Akun</button>
                <div class="text-center text-xs text-slate-500 pt-1">
                    Sudah memiliki akun? <a href="login.php?mode=login" class="text-blue-600 font-bold hover:underline">Masuk Sekarang</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
