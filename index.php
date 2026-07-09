<?php
require_once 'config.php';
requireLogin();

$active_tab = in_array($_GET['tab'] ?? '', ['dashboard', 'medis', 'edukasi', 'profil']) ? $_GET['tab'] : 'dashboard';
$alert_modal = null;
$userId = $_SESSION['user_id'];

if (isset($_GET['registered'])) {
    $tmpUser = getCurrentUser($pdo);
    $alert_modal = ['title' => 'Pendaftaran Berhasil', 'message' => 'Selamat datang ' . htmlspecialchars($tmpUser['name']) . '! Akun Anda telah berhasil dibuat.'];
}

// ================== PROSES POST ACTIONS ==================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Tambah / Ubah Tekanan Darah (hari ini)
    if (isset($_POST['add_bp'])) {
        $sys = intval($_POST['bp_sys']);
        $dia = intval($_POST['bp_dia']);
        $tanggal = !empty($_POST['bp_date']) ? $_POST['bp_date'] : date('Y-m-d');

        if ($sys > 0 && $dia > 0) {
            $stmt = $pdo->prepare(
                'INSERT INTO bp_history (user_id, tanggal, sistolik, diastolik) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE sistolik = VALUES(sistolik), diastolik = VALUES(diastolik)'
            );
            $stmt->execute([$userId, $tanggal, $sys, $dia]);
        }
        header('Location: index.php?tab=dashboard');
        exit;
    }

    // 2. Tambah Pengingat Obat
    if (isset($_POST['add_med'])) {
        $name = trim($_POST['med_name']);
        $time = trim($_POST['med_time']);
        if ($name !== '' && $time !== '') {
            $stmt = $pdo->prepare('INSERT INTO meds (user_id, name, jam, taken) VALUES (?, ?, ?, 0)');
            $stmt->execute([$userId, $name, $time]);
            $alert_modal = ['title' => 'Alarm Aktif', 'message' => "Alarm obat \"" . htmlspecialchars($name) . "\" diset pukul $time WIB."];
        }
    }

    // 3. Toggle status obat diminum / belum
    if (isset($_POST['toggle_med_id'])) {
        $medId = intval($_POST['toggle_med_id']);
        $stmt = $pdo->prepare('UPDATE meds SET taken = NOT taken WHERE id = ? AND user_id = ?');
        $stmt->execute([$medId, $userId]);
        header('Location: index.php?tab=' . $active_tab);
        exit;
    }

    // 3b. Hapus obat
    if (isset($_POST['delete_med_id'])) {
        $medId = intval($_POST['delete_med_id']);
        $stmt = $pdo->prepare('DELETE FROM meds WHERE id = ? AND user_id = ?');
        $stmt->execute([$medId, $userId]);
        header('Location: index.php?tab=' . $active_tab);
        exit;
    }

    // 4. Tambah Asupan Air Minum
    if (isset($_POST['add_water'])) {
        $amount = floatval($_POST['water_amount']);
        $stmt = $pdo->prepare('UPDATE users SET water_intake = LEAST(5.0, water_intake + ?) WHERE id = ?');
        $stmt->execute([$amount, $userId]);
        header('Location: index.php?tab=' . $active_tab);
        exit;
    }

    // 5. Ubah Berat & Tinggi Badan (BMI)
    if (isset($_POST['update_bmi'])) {
        $w = floatval($_POST['weight_input']);
        $h = floatval($_POST['height_input']);
        if ($w > 0 && $h > 0) {
            $stmt = $pdo->prepare('UPDATE users SET weight = ?, height = ? WHERE id = ?');
            $stmt->execute([$w, $h, $userId]);
        }
        header('Location: index.php?tab=' . $active_tab);
        exit;
    }

    // 6. Update Profil Pengguna
    if (isset($_POST['update_profile'])) {
        $name = trim($_POST['prof_name']);
        $age = intval($_POST['prof_age']);
        $gender = ($_POST['prof_gender'] === 'Perempuan') ? 'Perempuan' : 'Laki-laki';
        $goal = intval($_POST['prof_goal']);
        $steps = intval($_POST['prof_steps']);

        $avatarSql = '';
        $params = [$name ?: null, $age, $gender, $goal, $steps];

        if (isset($_FILES['prof_avatar']) && $_FILES['prof_avatar']['error'] === UPLOAD_ERR_OK) {
            $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo($_FILES['prof_avatar']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $allowedExt)) {
                $newFileName = 'avatar_' . $userId . '_' . time() . '.' . $ext;
                $destination = __DIR__ . '/uploads/' . $newFileName;
                if (move_uploaded_file($_FILES['prof_avatar']['tmp_name'], $destination)) {
                    $avatarSql = ', avatar_url = ?';
                    $params[] = 'uploads/' . $newFileName;
                }
            }
        }

        $sql = 'UPDATE users SET name = COALESCE(?, name), age = ?, gender = ?, step_goal = ?, current_steps = ?' . $avatarSql . ' WHERE id = ?';
        $params[] = $userId;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        header('Location: index.php?tab=profil');
        exit;
    }
}

// ================== AMBIL DATA TERBARU DARI DATABASE ==================
$u = getCurrentUser($pdo);
$bpHistory = getBPHistory($pdo, $userId);
$meds = getMeds($pdo, $userId);

// Perhitungan BMI
$bmi = $u['height'] > 0 ? round($u['weight'] / (($u['height'] / 100) ** 2), 1) : 0;
$bmi_eval = ['label' => 'Normal', 'color' => 'text-emerald-700 bg-emerald-100 border-emerald-200'];
if ($bmi < 18.5) {
    $bmi_eval = ['label' => 'Kurus', 'color' => 'text-orange-600 bg-orange-100 border-orange-200'];
} elseif ($bmi >= 25 && $bmi <= 29.9) {
    $bmi_eval = ['label' => 'Overweight', 'color' => 'text-yellow-700 bg-yellow-100 border-yellow-200'];
} elseif ($bmi >= 30) {
    $bmi_eval = ['label' => 'Obesitas', 'color' => 'text-red-700 bg-red-100 border-red-200'];
}

$selected_idx = isset($_GET['bp_idx']) ? intval($_GET['bp_idx']) : (count($bpHistory) - 1);
$selected_bp = isset($bpHistory[$selected_idx]) ? $bpHistory[$selected_idx] : ['sys' => 120, 'dia' => 80, 'day' => 'Hari'];
$bp_eval = evaluateBP($selected_bp['sys'], $selected_bp['dia']);

$greeting = sapaan_waktu();
$formatted_date = tgl_indo(date('Y-m-d'));
$avatar_img = $u['avatar_url'] ? htmlspecialchars($u['avatar_url']) : "https://api.dicebear.com/7.x/avataaars/svg?seed=" . urlencode($u['name']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SiTensi - Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    animation: {
                        'fade-in': 'fadeIn 0.5s ease-out',
                        'slide-up': 'slideUp 0.4s cubic-bezier(0.16, 1, 0.3, 1)',
                        'pop-in': 'popIn 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275)',
                    },
                    keyframes: {
                        fadeIn: { '0%': { opacity: '0' }, '100%': { opacity: '1' } },
                        slideUp: { '0%': { opacity: '0', transform: 'translateY(20px)' }, '100%': { opacity: '1', transform: 'translateY(0)' } },
                        popIn: { '0%': { opacity: '0', transform: 'scale(0.9)' }, '100%': { opacity: '1', transform: 'scale(1)' } }
                    }
                }
            }
        }
    </script>
    <style>
        /* Smooth scrolling behavior */
        html { scroll-behavior: smooth; }
        /* Hide scrollbar for clean UI */
        ::-webkit-scrollbar { width: 0px; background: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-slate-50 to-blue-50/50 antialiased font-sans text-slate-800 pb-24 min-h-screen">

    <?php if ($alert_modal): ?>
    <div id="alertModal" class="fixed inset-0 flex items-center justify-center bg-slate-900/40 backdrop-blur-sm z-50 p-6 animate-fade-in">
        <div class="bg-white rounded-[2rem] p-6 max-w-sm w-full text-center shadow-2xl border border-slate-100 animate-pop-in">
            <div class="w-16 h-16 bg-blue-50 text-blue-600 rounded-full flex items-center justify-center mx-auto mb-5 shadow-inner">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-8 h-8"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
            </div>
            <h3 class="font-extrabold text-slate-800 text-xl mb-2"><?php echo htmlspecialchars($alert_modal['title']); ?></h3>
            <p class="text-sm text-slate-500 leading-relaxed mb-6"><?php echo $alert_modal['message']; ?></p>
            <button onclick="document.getElementById('alertModal').style.display='none'" class="w-full py-3.5 bg-gradient-to-r from-blue-600 to-indigo-600 text-white text-sm font-bold rounded-2xl shadow-lg shadow-blue-500/30 hover:shadow-blue-500/50 transform hover:-translate-y-0.5 transition-all duration-300">Mengerti</button>
        </div>
    </div>
    <?php endif; ?>

    <div class="max-w-md mx-auto flex flex-col px-5 pt-6 animate-slide-up">
        
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-4 hover:opacity-80 transition-opacity cursor-pointer" onclick="window.location.href='index.php?tab=profil'">
                <div class="w-12 h-12 rounded-full overflow-hidden bg-white border-2 border-white shadow-md ring-2 ring-blue-50">
                    <img src="<?php echo $avatar_img; ?>" class="w-full h-full object-cover" alt="Avatar">
                </div>
                <div>
                    <h2 class="text-xs text-slate-400 font-bold tracking-wider uppercase mb-0.5">Selamat <?php echo $greeting; ?> 👋</h2>
                    <h1 class="text-lg font-black text-slate-800 leading-tight"><?php echo htmlspecialchars($u['name']); ?></h1>
                </div>
            </div>
            <div class="flex gap-2">
                <div class="bg-white p-3 rounded-2xl border border-slate-100 shadow-sm text-slate-600 relative hover:shadow-md transition-shadow cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                    <?php if (count($meds) > 0): ?>
                        <span class="absolute top-2 right-2 w-2.5 h-2.5 bg-red-500 rounded-full border-2 border-white animate-pulse"></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="inline-block text-[11px] text-blue-600 bg-blue-50 font-bold mb-5 self-start px-3 py-1.5 rounded-lg border border-blue-100 shadow-sm">
            <?php echo $formatted_date; ?>
        </div>

        <?php if ($active_tab === 'dashboard'): ?>
            <div class="space-y-5 animate-fade-in">

                <div class="bg-gradient-to-br from-white to-slate-50/50 rounded-[2rem] p-6 shadow-sm border border-slate-100 flex flex-col relative overflow-hidden transform hover:-translate-y-1 transition-transform duration-300">
                    <div class="flex justify-between items-start mb-5">
                        <div>
                            <span class="text-xs font-bold text-slate-400 block mb-1">Tekanan Darah (<?php echo $selected_bp['day']; ?>)</span>
                            <div class="flex items-baseline gap-1.5">
                                <span class="text-5xl font-black text-slate-800 tracking-tighter"><?php echo $selected_bp['sys']; ?><span class="text-3xl text-slate-300">/</span><?php echo $selected_bp['dia']; ?></span>
                                <span class="text-xs font-bold text-slate-400">mmHg</span>
                            </div>
                        </div>
                        <span class="px-3 py-1.5 rounded-xl text-xs font-extrabold border shadow-sm <?php echo $bp_eval['color']; ?>"><?php echo $bp_eval['label']; ?></span>
                    </div>
                    <p class="text-[13px] text-slate-600 leading-relaxed font-medium bg-white p-4 rounded-2xl border border-slate-100 shadow-inner"><?php echo $bp_eval['desc']; ?></p>
                </div>

                <div id="bpFormSection" class="hidden bg-white p-5 rounded-[2rem] shadow-md shadow-blue-900/5 border border-blue-50 animate-slide-up">
                    <form method="POST" class="space-y-4">
                        <h4 class="text-sm font-bold text-slate-700 text-center">Catat Tensi Hari Ini</h4>
                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <label class="text-[10px] font-bold text-slate-400 block mb-1">Tanggal</label>
                                <input type="date" name="bp_date" value="<?php echo date('Y-m-d'); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2 text-xs focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                            </div>
                            <div>
                                <label class="text-[10px] font-bold text-slate-400 block mb-1">SYS (mmHg)</label>
                                <input type="number" name="bp_sys" required placeholder="120" class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2 text-xs text-center focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                            </div>
                            <div>
                                <label class="text-[10px] font-bold text-slate-400 block mb-1">DIA (mmHg)</label>
                                <input type="number" name="bp_dia" required placeholder="80" class="w-full bg-slate-50 border border-slate-200 rounded-xl p-2 text-xs text-center focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                            </div>
                        </div>
                        <div class="flex gap-3 pt-2">
                            <button type="button" onclick="document.getElementById('bpFormSection').classList.add('hidden')" class="flex-1 py-2.5 text-xs font-bold text-slate-500 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors">Batal</button>
                            <button type="submit" name="add_bp" class="flex-1 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 shadow-md shadow-blue-500/20 rounded-xl transition-colors">Simpan</button>
                        </div>
                    </form>
                </div>

                <div class="bg-white p-5 rounded-[2rem] shadow-sm border border-slate-100 transform hover:-translate-y-1 transition-transform duration-300">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-sm font-extrabold text-slate-700 flex items-center">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="w-4 h-4 mr-2 text-blue-500"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                            Grafik 7 Hari Terakhir
                        </h3>
                        <button onclick="document.getElementById('bpFormSection').classList.remove('hidden')" class="text-xs bg-blue-50 text-blue-600 px-3 py-1.5 rounded-xl font-bold hover:bg-blue-100 hover:scale-105 transition-all">
                            + Catat BP
                        </button>
                    </div>

                    <?php if (count($bpHistory) === 0): ?>
                        <div class="text-center py-10 bg-slate-50 rounded-2xl border border-dashed border-slate-200">
                            <p class="text-xs font-medium text-slate-400">Belum ada riwayat tensi.<br>Catat yang pertama sekarang!</p>
                        </div>
                    <?php else: ?>
                    <div class="relative h-[180px] flex items-end justify-between pl-7 pr-2 mt-4 pb-2">
                        <div class="absolute left-0 top-0 bottom-6 flex flex-col justify-between text-[10px] text-slate-400 font-bold">
                            <span>160</span><span>110</span><span>60</span>
                        </div>
                        <div class="absolute left-6 right-2 top-2 h-px bg-slate-100"></div>
                        <div class="absolute left-6 right-2 top-1/2 h-px bg-slate-100"></div>
                        <div class="absolute left-6 right-2 bottom-6 h-px bg-slate-100"></div>

                        <?php
                        $maxSys = 160; $minDia = 60; $range = $maxSys - $minDia;
                        foreach ($bpHistory as $index => $data):
                            $sysHeight = max(0, min(100, (($data['sys'] - $minDia) / $range) * 100));
                            $diaHeight = max(0, min(100, (($data['dia'] - $minDia) / $range) * 100));
                            $isHigh = isBPHigh($data['sys'], $data['dia']);
                            $isSelected = ($index === $selected_idx);
                        ?>
                            <div onclick="window.location.href='index.php?tab=dashboard&bp_idx=<?php echo $index; ?>'" class="relative flex flex-col items-center w-10 cursor-pointer group z-10 <?php echo $isSelected ? 'scale-110' : 'hover:scale-110'; ?> transition-transform duration-300">
                                <span class="text-[9px] font-black <?php echo $isSelected ? 'text-blue-600' : 'text-slate-400 group-hover:text-slate-600'; ?> mb-1 transition-colors"><?php echo $data['sys']; ?></span>
                                <div class="relative w-3.5 h-32 flex items-end justify-center mb-2 bg-slate-50 rounded-full shadow-inner overflow-hidden">
                                    <div class="w-full rounded-full transition-all duration-700 ease-out <?php echo $isHigh ? 'bg-gradient-to-t from-red-500 to-red-400' : 'bg-gradient-to-t from-blue-600 to-blue-400'; ?>" style="height: <?php echo $sysHeight; ?>%; position: absolute; bottom: 0;"></div>
                                    <div class="w-full rounded-full transition-all duration-700 ease-out delay-100 <?php echo $isHigh ? 'bg-red-200' : 'bg-blue-200'; ?>" style="height: <?php echo $diaHeight; ?>%; position: absolute; bottom: 0;"></div>
                                </div>
                                <span class="text-[10px] font-bold <?php echo $isSelected ? 'text-blue-600 bg-blue-50 px-1.5 rounded' : 'text-slate-400'; ?> transition-all"><?php echo $data['day']; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="bg-white p-5 rounded-[2rem] border border-slate-100 shadow-sm flex flex-col transform hover:-translate-y-1 transition-transform duration-300">
                        <div class="w-10 h-10 bg-emerald-50 rounded-2xl flex items-center justify-center mb-4 text-emerald-500 shadow-sm">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="w-5 h-5"><path d="M4 16v-2.38C4 11.5 2.97 10.5 3 8c.03-2.72 1.49-6 4.5-6C9.37 2 10 3.8 10 5.5c0 3.11-2 5.66-2 8.68V16a2 2 0 1 1-4 0Z"/><path d="M20 20v-2.38c0-2.12 1.03-3.12 1-5.62-.03-2.72-1.49-6-4.5-6C14.63 6 14 7.8 14 9.5c0 3.11 2 5.66 2 8.68V20a2 2 0 1 0 4 0Z"/></svg>
                        </div>
                        <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider block">Langkah Kaki</span>
                        <span class="text-2xl font-black text-slate-800 mt-1"><?php echo number_format($u['current_steps'], 0, ',', '.'); ?></span>
                        <div class="w-full bg-slate-50 h-2 rounded-full mt-3 overflow-hidden shadow-inner">
                            <?php $stepPct = $u['step_goal'] > 0 ? min(100, ($u['current_steps'] / $u['step_goal']) * 100) : 0; ?>
                            <div class="bg-gradient-to-r from-emerald-400 to-emerald-500 h-full rounded-full transition-all duration-1000 ease-out" style="width: <?php echo $stepPct; ?>%"></div>
                        </div>
                        <span class="text-[10px] font-bold text-slate-400 mt-2">Target: <?php echo number_format($u['step_goal'], 0, ',', '.'); ?></span>
                    </div>

                    <div class="bg-white p-5 rounded-[2rem] border border-slate-100 shadow-sm flex flex-col cursor-pointer transform hover:-translate-y-1 hover:shadow-md transition-all duration-300" onclick="document.getElementById('bmiModal').classList.remove('hidden')">
                        <div class="w-10 h-10 bg-purple-50 rounded-2xl flex items-center justify-center mb-4 text-purple-500 shadow-sm">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="w-5 h-5"><path d="M7 21h10"/><path d="M12 3v18"/></svg>
                        </div>
                        <span class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider block">Indeks IMT</span>
                        <span class="text-2xl font-black text-slate-800 mt-1"><?php echo $bmi; ?></span>
                        <span class="text-[10px] font-extrabold px-2 py-1 rounded-lg border mt-3 self-start truncate max-w-full shadow-sm <?php echo $bmi_eval['color']; ?>"><?php echo $bmi_eval['label']; ?></span>
                    </div>
                </div>

                <div class="bg-gradient-to-r from-blue-600 to-indigo-600 p-6 rounded-[2rem] shadow-lg shadow-blue-500/20 text-center text-white relative overflow-hidden transform hover:-translate-y-1 transition-transform duration-300">
                    <div class="absolute -top-4 -left-4 w-20 h-20 bg-white/10 rounded-full blur-xl"></div>
                    <div class="absolute bottom-0 right-0 w-32 h-32 bg-white/10 rounded-full blur-2xl"></div>

                    <span class="text-xs font-bold text-blue-200 block mb-1 relative z-10 tracking-widest">ASUPAN AIR HARI INI</span>
                    <h2 class="text-4xl font-black mb-4 relative z-10"><?php echo number_format($u['water_intake'], 2); ?> <span class="text-lg font-bold text-blue-300">/ 3.0 L</span></h2>

                    <div class="flex justify-center gap-3 relative z-10">
                        <form method="POST"><input type="hidden" name="water_amount" value="0.25"><button type="submit" name="add_water" class="bg-white/20 hover:bg-white/30 backdrop-blur-md text-white font-extrabold px-4 py-2.5 rounded-xl text-xs transition-all shadow-sm">+ 250ml</button></form>
                        <form method="POST"><input type="hidden" name="water_amount" value="0.50"><button type="submit" name="add_water" class="bg-white text-blue-600 hover:bg-blue-50 font-extrabold px-4 py-2.5 rounded-xl text-xs transition-all shadow-md">+ 500ml</button></form>
                    </div>
                </div>
            </div>

        <?php elseif ($active_tab === 'medis'): ?>
            <div class="space-y-5 animate-fade-in">
                <div class="bg-white p-6 rounded-[2rem] border border-slate-100 shadow-sm">
                    <div class="flex justify-between items-center mb-5">
                        <h3 class="text-base font-black text-slate-800">Jadwal Minum Obat</h3>
                        <button onclick="document.getElementById('medModal').classList.remove('hidden')" class="text-xs font-bold text-white bg-blue-600 px-4 py-2 rounded-xl shadow-md shadow-blue-500/20 hover:bg-blue-700 hover:-translate-y-0.5 transition-all">+ Tambah</button>
                    </div>

                    <?php if (count($meds) === 0): ?>
                        <div class="text-center py-10 bg-slate-50 rounded-2xl border border-dashed border-slate-200">
                            <p class="text-xs font-medium text-slate-400">Belum ada resep obat terdaftar.</p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($meds as $med): ?>
                                <div class="flex items-center justify-between p-4 rounded-2xl border transition-all duration-300 <?php echo $med['taken'] ? 'bg-slate-50 border-slate-100 opacity-70 scale-[0.98]' : 'bg-white border-slate-200 shadow-sm hover:border-blue-300 hover:shadow-md'; ?>">
                                    <div class="flex items-center gap-4">
                                        <form method="POST">
                                            <input type="hidden" name="toggle_med_id" value="<?php echo $med['id']; ?>">
                                            <button type="submit" class="w-6 h-6 rounded-full border-2 flex items-center justify-center transition-colors duration-300 <?php echo $med['taken'] ? 'bg-blue-600 border-blue-600 text-white' : 'border-slate-300 hover:border-blue-400'; ?>">
                                                <?php if ($med['taken']): ?><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg><?php endif; ?>
                                            </button>
                                        </form>
                                        <div>
                                            <h4 class="text-sm font-extrabold <?php echo $med['taken'] ? 'line-through text-slate-400' : 'text-slate-800'; ?>"><?php echo htmlspecialchars($med['name']); ?></h4>
                                            <span class="text-[11px] text-slate-500 font-bold flex items-center gap-1 mt-0.5">⏰ <?php echo substr($med['jam'], 0, 5); ?> WIB</span>
                                        </div>
                                    </div>
                                    <form method="POST" onsubmit="return confirm('Hapus pengingat obat ini?');">
                                        <input type="hidden" name="delete_med_id" value="<?php echo $med['id']; ?>">
                                        <button type="submit" class="text-slate-300 hover:text-red-500 bg-slate-50 hover:bg-red-50 p-2 rounded-xl transition-colors">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($active_tab === 'edukasi'): ?>
            <div class="space-y-5 animate-fade-in">
                <h2 class="text-xl font-black text-slate-800 mb-2">Pusat Edukasi</h2>

                <div class="bg-white p-5 rounded-[2rem] border border-slate-100 shadow-sm hover:shadow-md transform hover:-translate-y-1 transition-all duration-300">
                    <span class="bg-blue-50 text-blue-600 font-extrabold text-[10px] tracking-wider px-3 py-1.5 rounded-lg">GAYA HIDUP</span>
                    <h3 class="font-black text-slate-800 text-base mt-3 mb-2">Mengenal Diet DASH untuk Hipertensi</h3>
                    <p class="text-sm text-slate-500 leading-relaxed font-medium">Diet DASH berfokus pada makanan tinggi kalium, kalsium, dan magnesium yang efektif menurunkan tekanan darah tinggi secara alami.</p>
                </div>

                <div class="bg-white p-5 rounded-[2rem] border border-slate-100 shadow-sm hover:shadow-md transform hover:-translate-y-1 transition-all duration-300">
                    <span class="bg-orange-50 text-orange-600 font-extrabold text-[10px] tracking-wider px-3 py-1.5 rounded-lg">MEDIS</span>
                    <h3 class="font-black text-slate-800 text-base mt-3 mb-2">Bahaya Tersembunyi Krisis Asimtomatik</h3>
                    <p class="text-sm text-slate-500 leading-relaxed font-medium">Sering dijuluki 'The Silent Killer', tekanan darah diatas 180 mmHg bisa memicu stroke mendadak meskipun tidak terasa pusing.</p>
                </div>

                <div class="bg-white p-5 rounded-[2rem] border border-slate-100 shadow-sm hover:shadow-md transform hover:-translate-y-1 transition-all duration-300">
                    <span class="bg-emerald-50 text-emerald-600 font-extrabold text-[10px] tracking-wider px-3 py-1.5 rounded-lg">AKTIVITAS</span>
                    <h3 class="font-black text-slate-800 text-base mt-3 mb-2">30 Menit Jalan Kaki, Turunkan Tensi</h3>
                    <p class="text-sm text-slate-500 leading-relaxed font-medium">Aktivitas fisik ringan namun rutin terbukti membantu menjaga elastisitas pembuluh darah dan menurunkan tekanan sistolik 5-8 mmHg.</p>
                </div>
            </div>

        <?php elseif ($active_tab === 'profil'): ?>
            <div class="bg-white p-6 rounded-[2rem] border border-slate-100 shadow-sm space-y-6 text-center animate-fade-in">
                <div class="relative w-28 h-28 mx-auto mt-2">
                    <img src="<?php echo $avatar_img; ?>" class="w-full h-full object-cover rounded-full border-4 border-slate-50 shadow-lg" alt="Avatar">
                    <div class="absolute bottom-1 right-1 w-6 h-6 bg-blue-500 border-2 border-white rounded-full flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="w-3 h-3 text-white"><path d="M10 8a3 3 0 100-6 3 3 0 000 6zM3.465 14.493a1.23 1.23 0 00.41 1.412A9.957 9.957 0 0010 18c2.31 0 4.438-.784 6.131-2.1.43-.333.604-.903.408-1.41a7.002 7.002 0 00-13.074.003z"/></svg>
                    </div>
                </div>
                <div>
                    <h3 class="text-xl font-black text-slate-800"><?php echo htmlspecialchars($u['name']); ?></h3>
                    <span class="text-sm text-slate-400 font-bold"><?php echo htmlspecialchars($u['email']); ?></span>
                </div>

                <div class="grid grid-cols-2 gap-3 text-left bg-slate-50 p-4 rounded-2xl text-xs font-bold text-slate-500 border border-slate-100">
                    <div class="flex flex-col">Umur <span class="text-sm font-black text-slate-800"><?php echo $u['age']; ?> Thn</span></div>
                    <div class="flex flex-col">Gender <span class="text-sm font-black text-slate-800"><?php echo htmlspecialchars($u['gender']); ?></span></div>
                    <div class="flex flex-col mt-2">Tinggi <span class="text-sm font-black text-slate-800"><?php echo $u['height']; ?> cm</span></div>
                    <div class="flex flex-col mt-2">Berat <span class="text-sm font-black text-slate-800"><?php echo $u['weight']; ?> kg</span></div>
                </div>

                <div class="pt-2 space-y-3">
                    <button onclick="document.getElementById('profileModal').classList.remove('hidden')" class="w-full py-3.5 bg-blue-50 text-blue-600 font-extrabold text-sm rounded-2xl hover:bg-blue-100 transition-colors">Ubah Profil Lengkap</button>
                    <button onclick="if(confirm('Apakah Anda yakin ingin keluar?')){ window.location.href='logout.php'; }" class="w-full py-3.5 bg-slate-100 text-red-500 font-extrabold text-sm rounded-2xl hover:bg-red-50 transition-colors">Keluar Akun</button>
                </div>
            </div>
        <?php endif; ?>

    </div>

    <div id="bmiModal" class="hidden fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-50 p-6 flex items-center justify-center animate-fade-in">
        <div class="bg-white rounded-[2rem] p-6 w-full max-w-sm shadow-2xl animate-pop-in">
            <h3 class="font-black text-slate-800 text-lg mb-4 text-center">Data Jasmani</h3>
            <form method="POST" class="space-y-4">
                <div>
                    <label class="text-[11px] font-bold text-slate-500 mb-1 block">Berat Badan (kg)</label>
                    <input type="number" step="0.1" name="weight_input" value="<?php echo $u['weight']; ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                </div>
                <div>
                    <label class="text-[11px] font-bold text-slate-500 mb-1 block">Tinggi Badan (cm)</label>
                    <input type="number" step="1" name="height_input" value="<?php echo $u['height']; ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                </div>
                <div class="flex gap-3 pt-4">
                    <button type="button" onclick="document.getElementById('bmiModal').classList.add('hidden')" class="flex-1 py-3 text-sm font-bold bg-slate-100 text-slate-600 rounded-xl hover:bg-slate-200 transition-colors">Batal</button>
                    <button type="submit" name="update_bmi" class="flex-1 py-3 text-sm bg-blue-600 text-white font-black rounded-xl hover:bg-blue-700 shadow-md shadow-blue-500/30 transition-colors">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div id="medModal" class="hidden fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-50 p-6 flex items-center justify-center animate-fade-in">
        <div class="bg-white rounded-[2rem] p-6 w-full max-w-sm shadow-2xl animate-pop-in">
            <h3 class="font-black text-slate-800 text-lg mb-4 text-center">Setel Pengingat</h3>
            <form method="POST" class="space-y-4">
                <div>
                    <label class="text-[11px] font-bold text-slate-500 mb-1 block">Nama Obat / Suplemen</label>
                    <input type="text" name="med_name" required placeholder="Cth: Amlodipine 5mg" class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                </div>
                <div>
                    <label class="text-[11px] font-bold text-slate-500 mb-1 block">Waktu Konsumsi</label>
                    <input type="time" name="med_time" required class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                </div>
                <div class="flex gap-3 pt-4">
                    <button type="button" onclick="document.getElementById('medModal').classList.add('hidden')" class="flex-1 py-3 text-sm font-bold bg-slate-100 text-slate-600 rounded-xl hover:bg-slate-200 transition-colors">Batal</button>
                    <button type="submit" name="add_med" class="flex-1 py-3 text-sm bg-blue-600 text-white font-black rounded-xl hover:bg-blue-700 shadow-md shadow-blue-500/30 transition-colors">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div id="profileModal" class="hidden fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-50 p-6 flex items-center justify-center animate-fade-in">
        <div class="bg-white rounded-[2rem] p-6 w-full max-w-sm shadow-2xl overflow-y-auto max-h-[90vh] animate-pop-in">
            <h3 class="font-black text-slate-800 text-lg mb-4 text-center">Perbarui Profil</h3>
            <form method="POST" enctype="multipart/form-data" class="space-y-4">
                <div>
                    <label class="text-[11px] font-bold text-slate-500 mb-1 block">Nama Lengkap</label>
                    <input type="text" name="prof_name" value="<?php echo htmlspecialchars($u['name']); ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 mb-1 block">Umur (Thn)</label>
                        <input type="number" name="prof_age" value="<?php echo $u['age']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                    </div>
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 mb-1 block">Gender</label>
                        <select name="prof_gender" class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                            <option value="Laki-laki" <?php echo $u['gender'] === 'Laki-laki' ? 'selected' : ''; ?>>Laki-laki</option>
                            <option value="Perempuan" <?php echo $u['gender'] === 'Perempuan' ? 'selected' : ''; ?>>Perempuan</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 mb-1 block">Target Langkah</label>
                        <input type="number" name="prof_goal" value="<?php echo $u['step_goal']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                    </div>
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 mb-1 block">Saat Ini</label>
                        <input type="number" name="prof_steps" value="<?php echo $u['current_steps']; ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3 text-sm focus:ring-2 focus:ring-blue-100 outline-none transition-all">
                    </div>
                </div>
                <div>
                    <label class="text-[11px] font-bold text-slate-500 mb-1 block">Foto Profil Baru (Opsional)</label>
                    <input type="file" name="prof_avatar" accept="image/*" class="w-full text-xs file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer text-slate-500 bg-slate-50 border border-slate-200 rounded-xl p-1.5 transition-all">
                </div>
                <div class="flex gap-3 pt-4">
                    <button type="button" onclick="document.getElementById('profileModal').classList.add('hidden')" class="flex-1 py-3 text-sm font-bold bg-slate-100 text-slate-600 rounded-xl hover:bg-slate-200 transition-colors">Batal</button>
                    <button type="submit" name="update_profile" class="flex-1 py-3 text-sm bg-blue-600 text-white font-black rounded-xl hover:bg-blue-700 shadow-md shadow-blue-500/30 transition-colors">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="fixed bottom-0 left-0 right-0 bg-white/80 backdrop-blur-xl border-t border-slate-200/60 pb-safe z-40">
        <div class="max-w-md mx-auto flex justify-between items-center px-6 py-3">

            <a href="index.php?tab=dashboard" class="relative flex flex-col items-center gap-1 w-14 transition-all duration-300 <?php echo $active_tab === 'dashboard' ? 'text-blue-600 scale-110' : 'text-slate-400 hover:text-slate-600'; ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="w-6 h-6"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                <span class="text-[10px] font-black">Monitor</span>
                <?php if($active_tab === 'dashboard'): ?><span class="absolute -bottom-2 w-1 h-1 bg-blue-600 rounded-full"></span><?php endif; ?>
            </a>

            <a href="index.php?tab=medis" class="relative flex flex-col items-center gap-1 w-14 transition-all duration-300 <?php echo $active_tab === 'medis' ? 'text-blue-600 scale-110' : 'text-slate-400 hover:text-slate-600'; ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="w-6 h-6"><path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z"/><path d="m8.5 8.5 7 7"/></svg>
                <span class="text-[10px] font-black">Rencana</span>
                <?php if($active_tab === 'medis'): ?><span class="absolute -bottom-2 w-1 h-1 bg-blue-600 rounded-full"></span><?php endif; ?>
            </a>

            <a href="index.php?tab=edukasi" class="relative flex flex-col items-center gap-1 w-14 transition-all duration-300 <?php echo $active_tab === 'edukasi' ? 'text-blue-600 scale-110' : 'text-slate-400 hover:text-slate-600'; ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="w-6 h-6"><path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/></svg>
                <span class="text-[10px] font-black">Edukasi</span>
                <?php if($active_tab === 'edukasi'): ?><span class="absolute -bottom-2 w-1 h-1 bg-blue-600 rounded-full"></span><?php endif; ?>
            </a>

            <a href="index.php?tab=profil" class="relative flex flex-col items-center gap-1 w-14 transition-all duration-300 <?php echo $active_tab === 'profil' ? 'text-blue-600 scale-110' : 'text-slate-400 hover:text-slate-600'; ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="w-6 h-6"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                <span class="text-[10px] font-black">Profil</span>
                <?php if($active_tab === 'profil'): ?><span class="absolute -bottom-2 w-1 h-1 bg-blue-600 rounded-full"></span><?php endif; ?>
            </a>

        </div>
    </div>

</body>
</html>