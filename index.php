<?php
session_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ARKASLOKA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <h1>ARKASLOKA</h1>
    <p class="text-muted">Hasil Tani Langsung dari Sumbernya.</p>

    <?php if (isset($_SESSION['user_id'])): ?>
        <div class="alert alert-success">
            Halo, <strong><?= htmlspecialchars($_SESSION['name']) ?></strong>
            (<?= htmlspecialchars($_SESSION['role']) ?>)
        </div>
        <a href="logout.php" class="btn btn-outline-danger">Keluar</a>
    <?php else: ?>
        <a href="login.php" class="btn btn-success">Masuk</a>
        <a href="register.php" class="btn btn-outline-success">Daftar</a>
    <?php endif; ?>
</div>
</body>
</html>