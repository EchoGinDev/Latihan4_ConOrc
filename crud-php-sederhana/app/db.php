<?php
$host = getenv('DB_HOST') ?: 'db';
$name = getenv('DB_NAME') ?: 'crud_db';
$user = getenv('DB_USER') ?: 'crud_user';
$pass = getenv('DB_PASSWORD');

// Tidak ada password bawaan: jika variabel tidak diset, aplikasi berhenti.
if ($pass === false || $pass === '') {
    error_log('DB_PASSWORD belum diset');
    http_response_code(500);
    exit('Konfigurasi aplikasi belum lengkap.');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $db = new mysqli($host, $user, $pass, $name);
    $db->set_charset('utf8mb4');

    $db->query("CREATE TABLE IF NOT EXISTS operators (
        id INT AUTO_INCREMENT PRIMARY KEY,
        codename VARCHAR(100) NOT NULL,
        class VARCHAR(50) NOT NULL,
        elite_level TINYINT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
} catch (mysqli_sql_exception $e) {
    error_log('Koneksi database gagal: ' . $e->getMessage());
    http_response_code(503);
    exit('Database belum siap. Silakan muat ulang halaman beberapa saat lagi.');
}