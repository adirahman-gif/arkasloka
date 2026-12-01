<?php
require __DIR__ . '/../includes/auth.php';
require_role(['seller']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Penjual - ARKASLOKA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <h2>Dashboard Penjual</h2>
    <p>Halo, <strong><?= htmlspecialchars($_SESSION['name']) ?></strong>.</p>
    <a href="<?= BASE_URL ?>/seller/products.php" class="btn btn-success">Produk Saya</a>
    <a href="<?= BASE_URL ?>/seller/orders.php" class="btn btn-primary">Pesanan Masuk</a>
    <a href="<?= BASE_URL ?>/logout.php" class="btn btn-outline-danger">Keluar</a>
</div>
</body>
</html>