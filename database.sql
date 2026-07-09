-- =========================================================
-- SiTensi - Skema Database (MySQL / MariaDB)
-- Aplikasi Pemantau Tekanan Darah Cerdas Indonesia
-- =========================================================

CREATE DATABASE IF NOT EXISTS sitensi_db
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE sitensi_db;

-- ---------------------------------------------------------
-- Tabel: users
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email          VARCHAR(150) NOT NULL UNIQUE,
    password       VARCHAR(255) NOT NULL,
    name           VARCHAR(100) NOT NULL,
    age            SMALLINT UNSIGNED DEFAULT 30,
    gender         ENUM('Laki-laki', 'Perempuan') DEFAULT 'Laki-laki',
    step_goal      INT UNSIGNED DEFAULT 8000,
    current_steps  INT UNSIGNED DEFAULT 0,
    weight         DECIMAL(5,1) DEFAULT 60.0,
    height         DECIMAL(5,1) DEFAULT 165.0,
    water_intake   DECIMAL(3,2) DEFAULT 0.00,
    avatar_url     VARCHAR(255) DEFAULT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- Tabel: bp_history (riwayat tekanan darah)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS bp_history (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    tanggal     DATE NOT NULL,
    sistolik    SMALLINT UNSIGNED NOT NULL,
    diastolik   SMALLINT UNSIGNED NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_tanggal (user_id, tanggal),
    CONSTRAINT fk_bp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- Tabel: meds (pengingat obat)
-- ---------------------------------------------------------
CREATE TABLE IF NOT EXISTS meds (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    name        VARCHAR(150) NOT NULL,
    jam         TIME NOT NULL,
    taken       TINYINT(1) NOT NULL DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_meds_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- Seed data: akun demo budi@email.com / password123
-- (password sudah di-hash dengan bcrypt / password_hash PHP)
-- ---------------------------------------------------------
INSERT INTO users
    (email, password, name, age, gender, step_goal, current_steps, weight, height, water_intake, avatar_url)
VALUES
    ('budi@email.com',
     '$2b$12$qjXl2jer2/Fc8it2a4wvAOJk/ahSwNGEXBh64WseKPPQ21so3detG',
     'Budi Utomo', 45, 'Laki-laki', 8000, 6430, 65.0, 166.0, 1.50, NULL);

-- Riwayat tensi 7 hari terakhir untuk akun demo (id user = 1)
INSERT INTO bp_history (user_id, tanggal, sistolik, diastolik) VALUES
    (1, CURDATE() - INTERVAL 6 DAY, 120, 80),
    (1, CURDATE() - INTERVAL 5 DAY, 125, 82),
    (1, CURDATE() - INTERVAL 4 DAY, 145, 92),
    (1, CURDATE() - INTERVAL 3 DAY, 130, 85),
    (1, CURDATE() - INTERVAL 2 DAY, 118, 78),
    (1, CURDATE() - INTERVAL 1 DAY, 138, 88),
    (1, CURDATE(),                 122, 80);

-- Jadwal obat contoh untuk akun demo
INSERT INTO meds (user_id, name, jam, taken) VALUES
    (1, 'Amlodipine 5mg', '08:00:00', 1),
    (1, 'Lisinopril 10mg', '20:00:00', 0);
