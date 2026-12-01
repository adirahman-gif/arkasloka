<?php
// seller/product-edit.php - Edit produk milik seller (harga, stok, foto, aktif/nonaktif)
// Query selalu disaring dengan seller_id, jadi seller lain tidak bisa mengubah produk ini.

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/database.php';
require_role(['seller']);

$seller_id = (int) $_SESSION['user_id'];
$id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));

// Ambil produk, hanya kalau milik seller ini
$stmt = $conn->prepare('SELECT * FROM products WHERE id = ? AND seller_id = ?');
$stmt->bind_param('ii', $id, $seller_id);
$stmt->execute();
$produk = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$produk) {
    http_response_code(404);
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Produk tidak ditemukan - ARKASLOKA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 640px;">
    <div class="alert alert-warning">Produk tidak ditemukan atau bukan milik tokomu.</div>
    <a href="products.php" class="btn btn-success">Kembali ke Produk Saya</a>
</div>
</body>
</html>
    <?php
    exit;
}

$error = '';

// Daftar kategori aktif
$categories = $conn->query(
    "SELECT id, category_name FROM categories WHERE status = 'active' ORDER BY id"
)->fetch_all(MYSQLI_ASSOC);

// Satuan yang boleh dipilih (sama dengan add-product.php)
$units = ['kg', 'gram', 'ikat', 'buah', 'paket', 'karung', 'liter', 'ekor', 'batang', 'polybag', 'kemasan'];
if (!in_array($produk['unit'], $units, true)) {
    $units[] = $produk['unit']; // jaga-jaga kalau satuan lama tidak ada di daftar
}

// Nilai awal form = data produk saat ini
$v = [
    'product_name'      => $produk['product_name'],
    'category_id'       => (int) $produk['category_id'],
    'description'       => $produk['description'],
    'price'             => $produk['price'],
    'stock'             => $produk['stock'],
    'unit'              => $produk['unit'],
    'product_condition' => (string) $produk['product_condition'],
    'aktif'             => ($produk['availability_status'] !== 'inactive'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $v['product_name']      = trim($_POST['product_name'] ?? '');
    $v['category_id']       = (int) ($_POST['category_id'] ?? 0);
    $v['description']       = trim($_POST['description'] ?? '');
    $v['price']             = (float) ($_POST['price'] ?? 0);
    $v['stock']             = (int) ($_POST['stock'] ?? -1);
    $v['unit']              = $_POST['unit'] ?? '';
    $v['product_condition'] = trim($_POST['product_condition'] ?? '');
    $v['aktif']             = (($_POST['aktif'] ?? '1') === '1');

    $valid_category_ids = array_map('intval', array_column($categories, 'id'));
    $file     = $_FILES['image'] ?? null;
    $ada_foto = $file && $file['error'] !== UPLOAD_ERR_NO_FILE;
    $ext      = '';

    if ($v['product_name'] === '' || $v['description'] === '') {
        $error = 'Nama produk dan deskripsi wajib diisi.';
    } elseif (!in_array($v['category_id'], $valid_category_ids, true)) {
        $error = 'Pilih kategori yang valid.';
    } elseif ($v['price'] <= 0) {
        $error = 'Harga harus lebih dari 0.';
    } elseif ($v['stock'] < 0) {
        $error = 'Stok tidak boleh kosong atau minus.';
    } elseif (!in_array($v['unit'], $units, true)) {
        $error = 'Pilih satuan yang valid.';
    } elseif ($ada_foto) {
        // Foto baru bersifat opsional. Kalau ada, cek dulu.
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Foto gagal diupload. Coba lagi.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $error = 'Ukuran foto maksimal 2 MB.';
        } else {
            $finfo   = new finfo(FILEINFO_MIME_TYPE);
            $mime    = $finfo->file($file['tmp_name']);
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($allowed[$mime])) {
                $error = 'Foto harus berformat JPG, PNG, atau WEBP.';
            } else {
                $ext = $allowed[$mime];
            }
        }
    }

    if ($error === '') {
        // Status ditentukan di server: nonaktif, stok habis, atau tersedia
        if (!$v['aktif']) {
            $status = 'inactive';
        } else {
            $status = $v['stock'] > 0 ? 'available' : 'out_of_stock';
        }

        $foto_baru = null;
        if ($ada_foto) {
            $foto_baru = bin2hex(random_bytes(8)) . '.' . $ext;
            if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../uploads/' . $foto_baru)) {
                $error = 'Gagal menyimpan foto.';
            }
        }

        if ($error === '') {
            if ($foto_baru !== null) {
                $stmt = $conn->prepare(
                    'UPDATE products
                     SET category_id = ?, product_name = ?, description = ?, price = ?, stock = ?,
                         unit = ?, product_condition = ?, availability_status = ?, image = ?
                     WHERE id = ? AND seller_id = ?'
                );
                $stmt->bind_param(
                    'issdissssii',
                    $v['category_id'], $v['product_name'], $v['description'], $v['price'], $v['stock'],
                    $v['unit'], $v['product_condition'], $status, $foto_baru, $id, $seller_id
                );
            } else {
                $stmt = $conn->prepare(
                    'UPDATE products
                     SET category_id = ?, product_name = ?, description = ?, price = ?, stock = ?,
                         unit = ?, product_condition = ?, availability_status = ?
                     WHERE id = ? AND seller_id = ?'
                );
                $stmt->bind_param(
                    'issdisssii',
                    $v['category_id'], $v['product_name'], $v['description'], $v['price'], $v['stock'],
                    $v['unit'], $v['product_condition'], $status, $id, $seller_id
                );
            }
            $stmt->execute();
            $stmt->close();

            // Foto lama dihapus dari disk setelah foto baru berhasil tersimpan di database
            if ($foto_baru !== null && !empty($produk['image'])) {
                $lama = __DIR__ . '/../uploads/' . basename($produk['image']);
                if (is_file($lama)) {
                    @unlink($lama);
                }
            }

            header('Location: products.php?updated=1');
            exit;
        }
    }
}

$h = function ($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Produk - ARKASLOKA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 640px;">
    <h2 class="mb-4">Edit Produk</h2>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= $h($error) ?></div>
    <?php endif; ?>

    <form method="post" action="product-edit.php?id=<?= (int) $id ?>" enctype="multipart/form-data" class="card card-body shadow-sm">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">

        <div class="mb-3">
            <label class="form-label">Nama produk</label>
            <input type="text" name="product_name" class="form-control" required
                   value="<?= $h($v['product_name']) ?>">
        </div>

        <div class="mb-3">
            <label class="form-label">Kategori</label>
            <select name="category_id" class="form-select" required>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= ((int) $v['category_id'] === (int) $c['id']) ? 'selected' : '' ?>>
                        <?= $h($c['category_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label">Deskripsi</label>
            <textarea name="description" rows="4" class="form-control" required><?= $h($v['description']) ?></textarea>
        </div>

        <div class="row">
            <div class="col-md-4 mb-3">
                <label class="form-label">Harga (Rp)</label>
                <input type="number" name="price" min="1" step="any" class="form-control" required
                       value="<?= $h($v['price']) ?>">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label">Stok</label>
                <input type="number" name="stock" min="0" class="form-control" required
                       value="<?= $h($v['stock']) ?>">
            </div>
            <div class="col-md-4 mb-3">
                <label class="form-label">Satuan</label>
                <select name="unit" class="form-select" required>
                    <?php foreach ($units as $u): ?>
                        <option value="<?= $h($u) ?>" <?= ($v['unit'] === $u) ? 'selected' : '' ?>><?= $h($u) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Kondisi produk (opsional)</label>
            <input type="text" name="product_condition" class="form-control"
                   placeholder="Contoh: Segar, baru dipanen"
                   value="<?= $h($v['product_condition']) ?>">
        </div>

        <div class="mb-3">
            <label class="form-label">Status produk</label>
            <select name="aktif" class="form-select">
                <option value="1" <?= $v['aktif'] ? 'selected' : '' ?>>Aktif (tampil di katalog)</option>
                <option value="0" <?= !$v['aktif'] ? 'selected' : '' ?>>Nonaktif (disembunyikan dari katalog)</option>
            </select>
            <div class="form-text">Kalau Aktif dan stok 0, statusnya otomatis menjadi "Stok habis".</div>
        </div>

        <div class="mb-3">
            <label class="form-label">Foto produk</label>
            <?php if (!empty($produk['image'])): ?>
                <div class="mb-2">
                    <img src="<?= $h(BASE_URL) ?>/uploads/<?= $h($produk['image']) ?>"
                         width="96" height="96" style="object-fit: cover;" alt="">
                </div>
            <?php endif; ?>
            <input type="file" name="image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
            <div class="form-text">Kosongkan kalau tidak mau mengganti foto. JPG/PNG/WEBP, maks 2 MB.</div>
        </div>

        <button type="submit" class="btn btn-success">Simpan Perubahan</button>
        <a href="products.php" class="btn btn-link">Batal</a>
    </form>
</div>
</body>
</html>