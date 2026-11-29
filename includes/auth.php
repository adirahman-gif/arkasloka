<?php
// ARKASLOKA - Fungsi pengecekan login dan role

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Nama folder project di URL. Ganti kalau nanti dipindah ke hosting.
define('BASE_URL', '/arkasloka');

// Wajib sudah login, kalau belum diarahkan ke halaman login
function require_login() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
}

// Wajib login DAN role harus termasuk dalam daftar yang boleh
function require_role(array $roles) {
    require_login();
    if (!in_array($_SESSION['role'], $roles, true)) {
        http_response_code(403);
        die('Akses ditolak. Kamu tidak punya izin untuk membuka halaman ini.');
    }
}

// Arahkan user ke halaman yang sesuai dengan rolenya
function redirect_by_role($role) {
    if ($role === 'admin') {
        header('Location: ' . BASE_URL . '/admin/dashboard.php');
    } elseif ($role === 'seller') {
        header('Location: ' . BASE_URL . '/seller/dashboard.php');
    } else {
        header('Location: ' . BASE_URL . '/index.php');
    }
    exit;
}