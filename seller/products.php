<?php
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../config/database.php';
require_role(['seller']);

// Hanya produk milik seller ini
$stmt = $conn->prepare(
    'SELECT p.id, p.product_name, p.price, p.stock, p.unit, p.image, p.availability_status, c.category_name
     FROM products p
     JOIN categories c ON c.id = p.category_id
     WHERE p.seller_id = ?
     ORDER BY p.created_at DESC'
);
$stmt->bind_param('i', $_SESSION['user_id']);
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Label status dalam bahasa Indonesia
$label_status = [
    'available'    => ['Aktif', 'success'],
    'out_of_stock' => ['Stok habis', 'warning'],
    'inactive'     => ['Nonaktif', 'secondary'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Produk Saya - ARKASLOKA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="mb-0">Produk Saya</h2>
        <div>
            <a href="dashboard.php" class="btn btn-outline-secondary">Dashboard</a>
            <a href="add-product.php" class="btn btn-success">+ Tambah Produk</a>
        </div>
    </div>

    <?php if (isset($_GET['added'])): ?>
        <div class="alert alert-success">Produk berhasil ditambahkan.</div>
    <?php endif; ?>
    <?php if (isset($_GET['updated'])): ?>
        <div class="alert alert-success">Produk berhasil diperbarui.</div>
    <?php endif; ?>

    <?php if (empty($products)): ?>
        <div class="alert alert-info">Belum ada produk. Klik "Tambah Produk" untuk mulai berjualan.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered align-middle bg-white">
                <thead class="table-light">
                    <tr>
                        <th>Foto</th>
                        <th>Nama</th>
                        <th>Kategori</th>
                        <th>Harga</th>
                        <th>Stok</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($products as $p): ?>
                    <?php $st = $label_status[$p['availability_status']] ?? [$p['availability_status'], 'secondary']; ?>
                    <tr>
                        <td>
                            <img src="<?= BASE_URL ?>/uploads/<?= htmlspecialchars($p['image']) ?>"
                                 width="60" height="60" style="object-fit: cover;" alt="">
                        </td>
                        <td><?= htmlspecialchars($p['product_name']) ?></td>
                        <td><?= htmlspecialchars($p['category_name']) ?></td>
                        <td><?= rupiah($p['price']) ?> / <?= htmlspecialchars($p['unit']) ?></td>
                        <td><?= (int) $p['stock'] ?></td>
                        <td><span class="badge text-bg-<?= htmlspecialchars($st[1]) ?>"><?= htmlspecialchars($st[0]) ?></span></td>
                        <td>
                            <a href="product-edit.php?id=<?= (int) $p['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
</body>
</html>