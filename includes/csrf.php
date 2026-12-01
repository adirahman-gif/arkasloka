<?php
// ARKASLOKA - Perlindungan CSRF untuk form penting
// Cara pakai: di dalam form panggil csrf_field() untuk membuat kolom token tersembunyi,
// lalu di halaman penerima panggil csrf_check().

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token()) . '">';
}

function csrf_check() {
    $kirim = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $kirim)) {
        http_response_code(403);
        die('Permintaan tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}