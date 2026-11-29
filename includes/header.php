<?php
// ARKASLOKA - Kepala halaman bersama (Tailwind + font + CSS)
// Cara pakai di halaman: set $page_title dulu, lalu require file ini.
require_once __DIR__ . '/auth.php';
$page_title = $page_title ?? 'ARKASLOKA';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> - ARKASLOKA</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="<?= BASE_URL ?>/assets/js/tailwind-config.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/css/arkasloka.css" rel="stylesheet">
</head>
<body class="bg-surface font-body text-on-surface">