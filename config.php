<?php
// ================================================================
// Konfigurasi Database - nte-nganjuk
// ================================================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'nte-nganjuk');
/** Nama singkat aplikasi (judul tab browser, menu) */
define('APP_NAME', 'Monitoring NTE KTH');
/** Brand instansi pemilik aplikasi */
define('APP_BRAND_ORG', 'Cabang Dinas Kehutanan Wilayah Nganjuk');
/** Versi singkat untuk bilah atas di layar sempit */
define('APP_BRAND_ORG_SHORT', 'CDK Kehutanan Wil. Nganjuk');
/** Induk organisasi (footer / kredit) */
define('APP_BRAND_PARENT', 'Dinas Kehutanan Provinsi Jawa Timur');
/** Logo instansi (path relatif dari root aplikasi, untuk sidebar & favicon) */
define('APP_LOGO', 'assets/logo.png');
define('APP_VERSION', '1.0');

// Zona waktu untuk "bulan / tahun berjalan" (monitoring penyuluh per bulan, dll.)
if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', 'Asia/Jakarta');
}
date_default_timezone_set(APP_TIMEZONE);

$composerAutoload = __DIR__ . '/vendor/autoload.php';
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
}

function getDB() {
    static $conn = null;
    if ($conn === null) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            die('<div class="alert alert-danger m-4"><i class="bi bi-exclamation-triangle-fill me-2"></i>Koneksi database gagal.</div>');
        }
        $conn->set_charset('utf8mb4');
    }
    return $conn;
}

function h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function parse_localized_number($value) {
    if (is_numeric($value)) {
        return (float) $value;
    }

    $str = preg_replace('/[^0-9,.\-]/', '', trim((string) $value));
    if ($str === '' || $str === '-' || $str === '.' || $str === ',') {
        return 0.0;
    }

    $hasComma = strpos($str, ',') !== false;
    $hasDot = strpos($str, '.') !== false;

    if ($hasComma && $hasDot) {
        if (strrpos($str, ',') > strrpos($str, '.')) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        } else {
            $str = str_replace(',', '', $str);
        }
    } elseif ($hasComma) {
        $str = preg_match('/^-?\d{1,3}(,\d{3})+$/', $str)
            ? str_replace(',', '', $str)
            : str_replace(',', '.', $str);
    } elseif ($hasDot && preg_match('/^-?\d{1,3}(\.\d{3})+$/', $str)) {
        $str = str_replace('.', '', $str);
    }

    return is_numeric($str) ? (float) $str : 0.0;
}

function bind_statement_params(mysqli_stmt $stmt, string $types, array &$params): void {
    if ($types === '' || !$params) {
        return;
    }

    $refs = [];
    foreach ($params as $key => &$value) {
        $refs[$key] = &$value;
    }
    array_unshift($refs, $types);
    $stmt->bind_param(...$refs);
}

function format_tanpa_pembulatan($n, $decimals = 2) {
    $factor = 10 ** $decimals;
    $truncated = $n >= 0 ? floor($n * $factor) / $factor : ceil($n * $factor) / $factor;
    $formatted = number_format($truncated, $decimals, ',', '.');
    return rtrim(rtrim($formatted, '0'), ',');
}

function rupiah($n) {
    return 'Rp ' . format_tanpa_pembulatan($n, 2);
}

function persen_tanpa_pembulatan($n, $decimals = 2) {
    return format_tanpa_pembulatan($n, $decimals) . '%';
}

