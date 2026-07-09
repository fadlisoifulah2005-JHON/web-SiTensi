# SiTensi — Pemantau Tekanan Darah Cerdas Indonesia

Versi ini adalah perbaikan penuh dari kode sebelumnya, dengan **database sungguhan (MySQL)**
menggantikan "database palsu" yang sebelumnya hanya disimpan di `$_SESSION`.

## 🐞 Bug yang diperbaiki dari kode lama
1. `config.php` — `strtotime("-" . (6 - index) . " days")` memakai konstanta `index` tanpa
   tanda `$`, menyebabkan **Fatal Error: Undefined constant "index"**. Diganti dengan `$index`
   dan sekarang tanggal dihitung otomatis dari kolom `tanggal` di database.
2. `index.php` — ada `<?php endphp; ?>` (bukan `endforeach;`) di dropdown hari pada form BP,
   menyebabkan halaman dashboard **blank/error**.
3. `index.php` & `login.php` — ada sisa teks `$_POST` yang salah tempel di dalam atribut
   `class="w-full $_POST py-3 ..."` pada tombol, merusak style tombol.
4. `login.php` — atribut HTML tidak valid `<label die for="agreeTerms">` (kata "die" nyasar).
5. Seluruh "database" sebenarnya cuma **array PHP di `$_SESSION['users_db']`** — hilang total
   begitu session berakhir/browser ditutup. Sekarang diganti MySQL asli lewat PDO.
6. Password disimpan **plain text** (`password123`). Sekarang di-hash dengan `password_hash()`
   dan diverifikasi dengan `password_verify()`.
7. Avatar disimpan sebagai **base64 raksasa** di dalam session/array (boros memori). Sekarang
   disimpan sebagai file fisik di folder `uploads/` dan hanya path-nya yang disimpan di DB.
8. Folder `components/` pada kode lama (`auth.php`, `dashboard.php`, `edukasi.php`, `profil.php`)
   ternyata **tidak pernah di-include** oleh `index.php`/`login.php` manapun — kode mati yang
   membingungkan. Fitur edukasi sekarang benar-benar terpasang sebagai tab "Edukasi".
9. Query rawan disuntik (SQL Injection) sekarang tidak relevan lagi karena versi lama tidak
   pakai SQL sama sekali; versi baru ini 100% menggunakan **prepared statements**.

## 📦 Struktur folder
```
sitensi/
├── config.php        # Koneksi database (PDO) + helper functions
├── index.php          # Halaman utama (dashboard, medis, edukasi, profil)
├── login.php          # Halaman login & registrasi
├── logout.php         # Logout
├── database.sql       # Skema + data awal (seed) database
├── uploads/           # Folder penyimpanan foto profil (avatar)
└── README.md
```

## 🚀 Cara Instalasi (XAMPP / Laragon / server lokal lain)

1. **Salin folder** `sitensi/` ke dalam folder web server Anda, misalnya:
   - XAMPP: `C:/xampp/htdocs/sitensi`
   - Laragon: `C:/laragon/www/sitensi`

2. **Buat database** dengan mengimpor `database.sql`:
   - Buka phpMyAdmin → tab **Import** → pilih file `database.sql` → klik **Go**.
   - Atau lewat terminal:
     ```bash
     mysql -u root -p < database.sql
     ```
   Ini akan otomatis membuat database `sitensi_db`, seluruh tabel, dan 1 akun demo.

3. **Sesuaikan kredensial database** (jika perlu) di `config.php`:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'sitensi_db');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   ```

4. Pastikan folder **`uploads/`** dapat ditulis oleh web server (permission 755/775).

5. Buka di browser: `http://localhost/sitensi/login.php`

## 🔑 Akun Demo
- Email: `budi@email.com`
- Password: `password123`

Atau silakan mendaftar akun baru lewat halaman Register.

## 🗄️ Struktur Database
- **users** — data akun & profil pengguna (nama, umur, gender, target langkah, BB/TB, avatar, dll.)
- **bp_history** — riwayat tekanan darah per tanggal (unik per user+tanggal, upsert otomatis)
- **meds** — daftar pengingat obat beserta status "sudah diminum" atau belum

## ⚙️ Kebutuhan Server
- PHP 8.0+ dengan ekstensi `pdo_mysql`
- MySQL 5.7+ / MariaDB 10.3+
