# STEP MASTER – English Proficiency Practice

> **"Practice Smarter, Improve Your English, Achieve Your Target Score."**

Platform latihan mandiri berbasis web untuk persiapan ujian **Soedirman Test of English Proficiency (STEP) UNSOED**, dibangun menggunakan **PHP Native (PDO)**, **MySQL**, **Bootstrap 5**, **Chart.js**, dan **Web Speech API**.

---

## Fitur Utama

1. **Autentikasi Pengguna**: Register, Login, Logout (`password_hash()` / `password_verify()`, session regeneration, CSRF protection).
2. **270 Soal Lengkap dalam 3 Paket (Masing-masing 90 Soal)**:
   - **Paket 1** (90 soal asli Practice Booklet), **Paket 2** (90 soal), dan **Paket 3** (90 soal), dengan penanda paket aktif saat memilih latihan maupun saat mengerjakan ujian.
   - **Section I – Listening Comprehension (1–30)**: Part A Short Conversations (1–15), Part B Extended Conversations (16–22), Part C Long Talks & Monologues (23–30), lengkap dengan skrip percakapan dan fitur bantu **Text-to-Speech (Web Speech API)** *(catatan: simulasi suara browser, bukan rekaman audio resmi ujian STEP)*.
   - **Section II – Structure & Written Expression (31–60)**: Part A Sentence Completion (31–45) & Part B Error Identification (46–60) dengan penandaan kata/frasa bergaris bawah A, B, C, D.
   - **Section III – Reading Comprehension (61–90)**: 3 Teks Akademis (masing-masing 10 soal) dengan tampilan split-pane.
3. **Dua Mode Latihan**:
   - **Practice Mode**: Pilih kategori atau sub-bagian, cek pembahasan per soal atau setelah selesai.
   - **Exam Simulation (90 Soal)**: Urutan Listening → Structure → Reading, timer 120 menit, panel navigasi soal, *Mark for Review*, auto-save jawaban ke database, konfirmasi submit, dan auto-submit saat waktu habis. Kunci jawaban dan pembahasan disembunyikan selama simulasi berlangsung.
4. **Penilaian Otomatis Server-Side & Review Pembahasan**:
   - Dihitung di server PHP (`(Jumlah Benar / Total Soal) × 100`), soal kosong tidak dihitung benar.
   - Breakdown skor per kategori, grafik Chart.js, interpretasi nilai latihan pribadi, pembahasan akademis setiap soal, serta fitur **Retry Incorrect Questions**.
5. **Practice History & Learning Progress**:
   - Riwayat seluruh sesi beserta tombol *View Result* & *Review*.
   - Analisis akurasi rata-rata Listening, Structure, Reading, skill terbaik, skill paling sering salah, grafik perkembangan nilai, dan rekomendasi latihan.

---

## Cara Instalasi di Laragon / XAMPP

### 1. Penempatan Folder Project

- **Laragon**: Letakkan folder project di `D:\laragon\www\STEP` (akses via `http://localhost/STEP/`).
- **XAMPP**: Salin folder project ke `C:\xampp\htdocs\step-master` (akses via `http://localhost/step-master/`).

> `BASE_URL` terdeteksi otomatis oleh `config/database.php`, sehingga project berjalan di nama folder apa pun.

### 2. Menjalankan Apache & MySQL

- **Laragon**: Buka Laragon → klik **Start All** (pastikan Apache dan MySQL aktif).
- **XAMPP**: Buka XAMPP Control Panel → klik **Start** pada **Apache** dan **MySQL**.

### 3. Membuat Database & Impor File SQL

Anda dapat mengimpor file `database/step_practice_db.sql` melalui salah satu cara berikut:

- **Via phpMyAdmin**:
  1. Buka `http://localhost/phpmyadmin`.
  2. Klik tab **Import** → pilih file `database/step_practice_db.sql` → klik **Go** / **Import**.
  *(File SQL sudah menyertakan `CREATE DATABASE IF NOT EXISTS step_practice_db` dan `USE step_practice_db`.)*

- **Via Terminal / Command Prompt**:
  ```bash
  mysql -u root < database/step_practice_db.sql
  mysql -u root < database/add_paket_2_3.sql
  ```

### 4. Konfigurasi Koneksi Database (Opsional)

Buka `config/database.php` jika username/password/port MySQL Anda berbeda dari default (`host: 127.0.0.1`, `port: 3306`, `user: root`, `pass: ''`, `dbname: step_practice_db`).

### 5. Menjalankan Website & Akun Uji Coba

Buka browser dan kunjungi:
- Laragon: `http://localhost/STEP/`
- XAMPP: `http://localhost/step-master/`

Anda bisa mendaftar akun baru melalui halaman **Register**, atau langsung login menggunakan akun demo bawaan:
- **Email**: `student@unsoed.ac.id`
- **Password**: `stepmaster123`
