<?php
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../config/database.php';
require_role(['seller']);

$error = '';

// Ambil daftar kategori untuk pilihan di form
$categories = $conn->query(
    "SELECT id, category_name FROM categories WHERE status = 'active' ORDER BY id"
)->fetch_all(MYSQLI_ASSOC);

// Satuan yang boleh dipilih
$units = ['kg', 'gram', 'ikat', 'buah', 'paket', 'karung', 'liter', 'ekor', 'batang', 'polybag', 'kemasan'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name        = trim($_POST['product_name'] ?? '');
    $category_id = (int) ($_POST['category_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $price       = (float) ($_POST['price'] ?? 0);
    $stock       = (int) ($_POST['stock'] ?? -1);
    $unit        = $_POST['unit'] ?? '';
    $condition   = trim($_POST['product_condition'] ?? '');

    $valid_category_ids = array_map('intval', array_column($categories, 'id'));
    $file = $_FILES['image'] ?? null;

    if ($name === '' || $description === '') {
        $error = 'Nama produk dan deskripsi wajib diisi.';
    } elseif (!in_array($category_id, $valid_category_ids, true)) {
        $error = 'Pilih kategori yang valid.';
    } elseif ($price <= 0) {
        $error = 'Harga harus lebih dari 0.';
    } elseif ($stock < 0) {
        $error = 'Stok tidak boleh kosong atau minus.';
    } elseif (!in_array($unit, $units, true)) {
        $error = 'Pilih satuan yang valid.';
    } elseif (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Foto produk wajib diupload.';
    } elseif ($file['size'] > 2 * 1024 * 1024) {
        $error = 'Ukuran foto maksimal 2 MB.';
    } else {
        // Cek jenis file yang sebenarnya (bukan cuma dari nama file)
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];

        if (!isset($allowed[$mime])) {
            $error = 'Foto harus berformat JPG, PNG, atau WEBP.';
        } else {
            // Nama file diacak supaya aman dan tidak bentrok
            $filename = bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
            $target   = __DIR__ . '/../uploads/' . $filename;

            if (!move_uploaded_file($file['tmp_name'], $target)) {
                $error = 'Gagal menyimpan foto.';
            } else {
                $slug   = make_slug($name) . '-' . bin2hex(random_bytes(3));
                $status = $stock > 0 ? 'available' : 'out_of_stock';
                $seller_id = $_SESSION['user_id'];

                $stmt = $conn->prepare(
                    'INSERT INTO products
                     (seller_id, category_id, product_name, slug, description, price, stock, unit, image, product_condition, availability_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param(
                    'iisssdissss',
                    $seller_id, $category_id, $name, $slug, $description,
                    $price, $stock, $unit, $filename, $condition, $status
                );
                $stmt->execute();

                header('Location: products.php?added=1');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tambah Produk - ARKASLOKA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 640px;">
    <h2 class="mb-4">Tambah Produk</h2>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="card card-body shadow-sm">
        <div class="mb-3">
            <label class="form-label">Nama produk</label>
            <input type="text" name="product_name" class="form-control" required
                   value="<?= htmlspecialchars($_POST['product_name'] ?? '') ?>">
        </div>

        <div class="mb-3">
            <label class="form-label">Kategori</label>
            <select name="category_id" class="form-select" required>
                <option value="">-- Pilih kategori --</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= ((int)($_POST['category_id'] ?? 0) === (int)$c['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['category_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label">Deskripsi</label>
            <textarea name="description" rows="4" class="form-control" required><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
        </div>

        <div class="row">
            <div class="col-md-4 mb-3">
                <label class="form-label">Harga (Rp)</label>
                <input type="number" name="price" min="1" step="any" class="form-control" required
                       value="<?= htmlspecialchars($_POST['price'] ?? '') ?>">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label">Stok</label>
                <input type="number" name="stock" min="0" class="form-control" required
                       value="<?= htmlspecialchars($_POST['stock'] ?? '') ?>">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label">Satuan</label>
                <select name="unit" class="form-select" required>
                    <?php foreach ($units as $u): ?>
                        <option value="<?= $u ?>" <?= (($_POST['unit'] ?? '') === $u) ? 'selected' : '' ?>><?= $u ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Kondisi produk (opsional)</label>
            <input type="text" name="product_condition" class="form-control"
                   placeholder="Contoh: Segar, baru dipanen"
                   value="<?= htmlspecialchars($_POST['product_condition'] ?? '') ?>">
        </div>

        <div class="mb-3">
            <label class="form-label">Foto produk (JPG/PNG/WEBP, maks 2 MB)</label>
            <input type="file" name="image" class="form-control" accept=".jpg,.jpeg,.png,.webp" required>
        </div>

        <button type="submit" class="btn btn-success">Simpan Produk</button>
        <a href="products.php" class="btn btn-link">Batal</a>
    </form>
</div>
</body>
</html>