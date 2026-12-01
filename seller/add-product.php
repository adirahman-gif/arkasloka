<?php
// ARKASLOKA - Tambah Produk Mitra Penjual
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/database.php';

require_role(['seller']);

$seller_id = (int) $_SESSION['user_id'];
$error     = '';

// Helper escaping output HTML
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// Ambil daftar kategori aktif untuk pilihan di form
$stmt = $conn->prepare("SELECT id, category_name FROM categories WHERE status = 'active' ORDER BY id");
$stmt->execute();
$categories = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Satuan penjualan yang diizinkan
$units = ['kg', 'gram', 'ikat', 'buah', 'paket', 'karung', 'liter', 'ekor', 'batang', 'polybag', 'kemasan'];

// Nilai input spesifikasi opsional (dipertahankan jika validasi gagal)
$spec_shelf_life    = '';
$spec_weight_volume = '';
$spec_origin        = '';
$custom_attrs       = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $name        = trim($_POST['product_name'] ?? '');
    $category_id = (int) ($_POST['category_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $price       = (float) ($_POST['price'] ?? 0);
    $stock_raw   = trim((string) ($_POST['stock'] ?? ''));
    $stock       = ($stock_raw !== '' && is_numeric($stock_raw)) ? (int) $stock_raw : -1;
    $unit        = $_POST['unit'] ?? '';
    $condition   = trim($_POST['product_condition'] ?? '');

    $spec_shelf_life    = trim($_POST['spec_shelf_life'] ?? '');
    $spec_weight_volume = trim($_POST['spec_weight_volume'] ?? '');
    $spec_origin        = trim($_POST['spec_origin'] ?? '');

    $raw_attr_names  = is_array($_POST['attr_name'] ?? null) ? $_POST['attr_name'] : [];
    $raw_attr_values = is_array($_POST['attr_value'] ?? null) ? $_POST['attr_value'] : [];
    $max_custom      = max(count($raw_attr_names), count($raw_attr_values));
    for ($i = 0; $i < $max_custom; $i++) {
        $k = trim((string) ($raw_attr_names[$i] ?? ''));
        $v = trim((string) ($raw_attr_values[$i] ?? ''));
        if ($k !== '' || $v !== '') {
            $custom_attrs[] = ['name' => $k, 'value' => $v];
        }
    }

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
        // Cek jenis file yang sebenarnya (bukan hanya dari nama file)
        $finfo   = new finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($file['tmp_name']);
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];

        if (!isset($allowed[$mime])) {
            $error = 'Foto harus berformat JPG, PNG, atau WEBP.';
        } else {
            // Nama file diacak agar aman dan tidak bentrok
            $filename = bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
            $target   = __DIR__ . '/../uploads/' . $filename;

            if (!move_uploaded_file($file['tmp_name'], $target)) {
                $error = 'Gagal menyimpan foto.';
            } else {
                $base_slug = make_slug($name);
                $slug      = ($base_slug !== '' ? $base_slug : 'produk') . '-' . bin2hex(random_bytes(3));
                $status    = $stock > 0 ? 'available' : 'out_of_stock';

                // Kumpulkan spesifikasi non-kosong untuk tabel product_details
                $detail_rows = [];
                if ($spec_shelf_life !== '') {
                    $detail_rows[] = ['Masa Simpan', mb_substr($spec_shelf_life, 0, 255)];
                }
                if ($spec_weight_volume !== '') {
                    $detail_rows[] = ['Berat / Volume per Satuan', mb_substr($spec_weight_volume, 0, 255)];
                }
                if ($spec_origin !== '') {
                    $detail_rows[] = ['Lokasi Asal Pengiriman', mb_substr($spec_origin, 0, 255)];
                }
                foreach ($custom_attrs as $ca) {
                    if ($ca['name'] !== '' && $ca['value'] !== '') {
                        $detail_rows[] = [mb_substr($ca['name'], 0, 100), mb_substr($ca['value'], 0, 255)];
                    }
                }

                $conn->begin_transaction();
                try {
                    $stmt = $conn->prepare(
                        'INSERT INTO products
                         (seller_id, category_id, product_name, slug, description, price, stock, unit, image, product_condition, availability_status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    if (!$stmt) {
                        throw new RuntimeException('Gagal menyiapkan query produk.');
                    }
                    $stmt->bind_param(
                        'iisssdissss',
                        $seller_id, $category_id, $name, $slug, $description,
                        $price, $stock, $unit, $filename, $condition, $status
                    );
                    if (!$stmt->execute()) {
                        throw new RuntimeException('Gagal menyimpan produk.');
                    }
                    $new_product_id = (int) $conn->insert_id;
                    $stmt->close();

                    if (!empty($detail_rows)) {
                        $stmt_detail = $conn->prepare(
                            'INSERT INTO product_details (product_id, attribute_name, attribute_value)
                             VALUES (?, ?, ?)'
                        );
                        if (!$stmt_detail) {
                            throw new RuntimeException('Gagal menyiapkan query spesifikasi produk.');
                        }
                        foreach ($detail_rows as [$attr_name, $attr_value]) {
                            $stmt_detail->bind_param('iss', $new_product_id, $attr_name, $attr_value);
                            if (!$stmt_detail->execute()) {
                                throw new RuntimeException('Gagal menyimpan spesifikasi produk.');
                            }
                        }
                        $stmt_detail->close();
                    }

                    $conn->commit();
                    header('Location: ' . BASE_URL . '/seller/products.php?added=1');
                    exit;
                } catch (Throwable $ex) {
                    $conn->rollback();
                    if (is_file($target)) {
                        @unlink($target);
                    }
                    $error = 'Terjadi kesalahan saat menyimpan produk. Silakan coba lagi.';
                }
            }
        }
    }
}

// Ambil profil toko penjual untuk sidebar
$stmt = $conn->prepare(
    'SELECT store_name, verification_status
     FROM seller_profiles
     WHERE user_id = ?
     LIMIT 1'
);
$stmt->bind_param('i', $seller_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

$store_name = ($profile && trim((string) $profile['store_name']) !== '')
    ? $profile['store_name']
    : ($_SESSION['name'] ?? 'Mitra Penjual');

$ver_status = $profile['verification_status'] ?? 'pending';
$ver_badge = match ($ver_status) {
    'verified' => [
        'label' => 'Terverifikasi',
        'class' => 'bg-secondary-fixed text-on-secondary-fixed',
        'icon'  => 'verified',
    ],
    'rejected' => [
        'label' => 'Ditolak',
        'class' => 'bg-error-container text-on-error-container',
        'icon'  => 'cancel',
    ],
    default => [
        'label' => 'Menunggu Verifikasi',
        'class' => 'bg-tertiary-fixed text-on-tertiary-fixed',
        'icon'  => 'schedule',
    ],
};

// Hitung pesanan yang perlu diproses untuk badge sidebar
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM orders
     WHERE seller_id = ? AND order_status IN ('pending', 'confirmed', 'processing')"
);
$stmt->bind_param('i', $seller_id);
$stmt->execute();
$pending_orders = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

$page_title = 'Tambah Produk';
require __DIR__ . '/../includes/header.php';
?>

<div class="min-h-screen flex flex-col lg:flex-row bg-surface text-on-surface">

    <!-- Backdrop Sidebar Mobile -->
    <div id="sidebar-backdrop"
         class="fixed inset-0 z-40 bg-primary/50 backdrop-blur-sm hidden lg:hidden"
         aria-hidden="true"></div>

    <!-- Sidebar Kiri (ARKASLOKA Mitra) -->
    <aside id="seller-sidebar"
           class="fixed inset-y-0 left-0 z-50 w-72 bg-primary-container text-on-primary flex flex-col justify-between transform -translate-x-full lg:translate-x-0 lg:sticky lg:top-0 lg:h-screen transition-transform duration-200 ease-in-out shadow-xl lg:shadow-none">

        <div class="flex flex-col flex-1 overflow-y-auto">
            <!-- Brand Header -->
            <div class="px-6 py-5 flex items-center justify-between border-b border-on-primary-container/20">
                <a href="<?= BASE_URL ?>/seller/dashboard.php" class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-secondary flex items-center justify-center text-on-secondary shrink-0 shadow-sm">
                        <span class="material-symbols-outlined text-[22px]">eco</span>
                    </div>
                    <div class="min-w-0">
                        <div class="font-headline-sm text-on-primary tracking-tight leading-tight truncate">
                            ARKASLOKA
                        </div>
                        <div class="text-label-sm text-secondary-fixed font-semibold tracking-wide uppercase">
                            Mitra Penjual
                        </div>
                    </div>
                </a>
                <button type="button" id="sidebar-close-btn"
                        class="lg:hidden p-1.5 rounded-lg text-on-primary-container hover:text-on-primary hover:bg-primary/50 transition-colors"
                        aria-label="Tutup menu">
                    <span class="material-symbols-outlined text-[22px]">close</span>
                </button>
            </div>

            <!-- Info Toko & Status Verifikasi -->
            <div class="px-5 pt-5 pb-4">
                <div class="rounded-xl bg-primary/60 border border-on-primary-container/20 p-4 space-y-2.5">
                    <div class="flex items-start gap-2.5">
                        <div class="w-9 h-9 rounded-lg bg-primary-fixed/20 text-primary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[20px]">storefront</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-label-sm text-on-primary-container">Nama Toko</p>
                            <p class="font-label-md font-bold text-on-primary truncate" title="<?= $e($store_name) ?>">
                                <?= $e($store_name) ?>
                            </p>
                        </div>
                    </div>
                    <div class="pt-1">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-label-sm font-semibold <?= $ver_badge['class'] ?>">
                            <span class="material-symbols-outlined text-[15px]"><?= $e($ver_badge['icon']) ?></span>
                            <?= $e($ver_badge['label']) ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Menu Navigasi Utama -->
            <nav class="px-4 py-2 space-y-1 flex-1" aria-label="Navigasi Mitra">
                <p class="px-3 pb-1 text-label-sm uppercase tracking-wider text-on-primary-container/80 font-semibold">
                    Menu Utama
                </p>

                <a href="<?= BASE_URL ?>/seller/dashboard.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                    <span class="material-symbols-outlined text-[20px]">dashboard</span>
                    <span>Ringkasan</span>
                </a>

                <a href="<?= BASE_URL ?>/seller/products.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                    <span class="material-symbols-outlined text-[20px]">inventory_2</span>
                    <span>Produk Saya</span>
                </a>

                <a href="<?= BASE_URL ?>/seller/add-product.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-secondary text-on-secondary font-label-md font-semibold shadow-sm transition-colors">
                    <span class="material-symbols-outlined text-[20px]">add_box</span>
                    <span>Tambah Produk</span>
                </a>

                <a href="<?= BASE_URL ?>/seller/orders.php"
                   class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                    <span class="flex items-center gap-3">
                        <span class="material-symbols-outlined text-[20px]">shopping_bag</span>
                        <span>Pesanan Masuk</span>
                    </span>
                    <?php if ($pending_orders > 0): ?>
                        <span class="px-2 py-0.5 rounded-full bg-secondary-fixed text-on-secondary-fixed text-label-sm font-bold">
                            <?= $pending_orders ?>
                        </span>
                    <?php endif; ?>
                </a>

                <a href="<?= BASE_URL ?>/seller/profile.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                    <span class="material-symbols-outlined text-[20px]">store</span>
                    <span>Profil Toko</span>
                </a>
            </nav>
        </div>

        <!-- Menu Bawah Sidebar -->
        <div class="p-4 border-t border-on-primary-container/20 space-y-1">
            <a href="<?= BASE_URL ?>/index.php"
               class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary-container hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                <span class="material-symbols-outlined text-[20px]">public</span>
                <span>Lihat Katalog</span>
            </a>

            <a href="<?= BASE_URL ?>/logout.php"
               class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-error-container hover:bg-error/20 hover:text-on-primary font-label-md transition-colors">
                <span class="material-symbols-outlined text-[20px]">logout</span>
                <span>Keluar</span>
            </a>
        </div>
    </aside>

    <!-- Konten Utama -->
    <div class="flex-1 min-w-0 flex flex-col">

        <!-- Header Top Bar Mobile -->
        <header class="lg:hidden sticky top-0 z-30 bg-primary-container text-on-primary px-4 py-3.5 flex items-center justify-between shadow-sm">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" id="sidebar-open-btn"
                        class="p-2 -ml-1 rounded-lg hover:bg-primary/50 text-on-primary transition-colors"
                        aria-label="Buka menu navigasi">
                    <span class="material-symbols-outlined text-[24px]">menu</span>
                </button>
                <div class="min-w-0">
                    <div class="font-label-md font-bold text-on-primary leading-tight">ARKASLOKA Mitra</div>
                    <div class="text-label-sm text-secondary-fixed truncate"><?= $e($store_name) ?></div>
                </div>
            </div>
            <a href="<?= BASE_URL ?>/seller/products.php"
               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-primary/70 text-on-primary text-label-sm font-semibold shrink-0">
                <span class="material-symbols-outlined text-[16px]">inventory_2</span>
                <span>Produk</span>
            </a>
        </header>

        <main class="flex-1 px-4 sm:px-6 lg:px-8 py-6 lg:py-8 max-w-4xl w-full mx-auto space-y-6">

            <!-- Navigasi Kembali & Judul Halaman -->
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
                <div>
                    <a href="<?= BASE_URL ?>/seller/products.php"
                       class="inline-flex items-center gap-1 text-label-md font-semibold text-primary hover:text-secondary mb-2 transition-colors">
                        <span class="material-symbols-outlined text-[18px]">arrow_back</span>
                        <span>Kembali ke Produk Saya</span>
                    </a>
                    <h1 class="font-headline-lg text-on-surface">
                        Tambah Produk Baru
                    </h1>
                    <p class="font-body-sm text-on-surface-variant mt-1">
                        Lengkapi informasi komoditas atau sarana budi daya agar pembeli dapat memahami kualitas produk Anda.
                    </p>
                </div>
            </div>

            <!-- Pesan Error Validasi -->
            <?php if ($error !== ''): ?>
                <div class="rounded-2xl bg-error-container border border-error/30 px-4 py-3.5 flex items-start gap-3 text-on-error-container">
                    <span class="material-symbols-outlined text-[20px] shrink-0 mt-0.5">error</span>
                    <span class="font-body-sm font-medium"><?= $e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post"
                  action="<?= BASE_URL ?>/seller/add-product.php"
                  enctype="multipart/form-data"
                  class="space-y-6">
                <?= csrf_field() ?>

                <!-- Kartu 1: Informasi Utama -->
                <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 sm:p-6 shadow-sm space-y-5">
                    <div class="flex items-center gap-3 pb-3 border-b border-outline-variant/20">
                        <div class="w-9 h-9 rounded-xl bg-primary-fixed/50 text-primary flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[20px]">article</span>
                        </div>
                        <div>
                            <h2 class="font-headline-sm text-on-surface">Informasi Utama</h2>
                            <p class="font-body-sm text-on-surface-variant">Nama, kategori, dan deskripsi lengkap produk.</p>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <label for="product_name" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Nama Produk <span class="text-error">*</span>
                            </label>
                            <input type="text" id="product_name" name="product_name" required maxlength="200"
                                   value="<?= $e($_POST['product_name'] ?? '') ?>"
                                   placeholder="Contoh: Beras Organik Pandan Wangi"
                                   class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none transition-colors">
                        </div>

                        <div>
                            <label for="category_id" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Kategori <span class="text-error">*</span>
                            </label>
                            <select id="category_id" name="category_id" required
                                    class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none transition-colors">
                                <option value="">-- Pilih kategori --</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>"
                                            <?= ((int) ($_POST['category_id'] ?? 0) === (int) $c['id']) ? 'selected' : '' ?>>
                                        <?= $e($c['category_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="description" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Deskripsi Produk <span class="text-error">*</span>
                            </label>
                            <textarea id="description" name="description" rows="4" required
                                      placeholder="Jelaskan kualitas, proses panen atau budi daya, serta cara pengemasan produk..."
                                      class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none transition-colors"><?= $e($_POST['description'] ?? '') ?></textarea>
                        </div>
                    </div>
                </section>

                <!-- Kartu 2: Harga & Ketersediaan Stok -->
                <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 sm:p-6 shadow-sm space-y-5">
                    <div class="flex items-center gap-3 pb-3 border-b border-outline-variant/20">
                        <div class="w-9 h-9 rounded-xl bg-secondary-fixed/60 text-on-secondary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[20px]">payments</span>
                        </div>
                        <div>
                            <h2 class="font-headline-sm text-on-surface">Harga &amp; Ketersediaan Stok</h2>
                            <p class="font-body-sm text-on-surface-variant">Tentukan harga jual, satuan, dan jumlah stok tersedia.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="price" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Harga Satuan (Rp) <span class="text-error">*</span>
                            </label>
                            <input type="number" id="price" name="price" min="1" step="any" required
                                   value="<?= $e($_POST['price'] ?? '') ?>"
                                   placeholder="Contoh: 18000"
                                   class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none transition-colors">
                        </div>

                        <div>
                            <label for="unit" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Satuan Penjualan <span class="text-error">*</span>
                            </label>
                            <select id="unit" name="unit" required
                                    class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none transition-colors">
                                <?php foreach ($units as $u): ?>
                                    <option value="<?= $e($u) ?>" <?= (($_POST['unit'] ?? '') === $u) ? 'selected' : '' ?>>
                                        <?= $e($u) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="stock" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Jumlah Stok <span class="text-error">*</span>
                            </label>
                            <input type="number" id="stock" name="stock" min="0" step="1" required
                                   value="<?= $e($_POST['stock'] ?? '') ?>"
                                   placeholder="Contoh: 50"
                                   class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none transition-colors">
                            <p class="font-label-sm text-on-surface-variant mt-1">
                                Stok 0 akan otomatis berstatus &ldquo;Stok habis&rdquo;.
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Kartu 3: Spesifikasi Komoditas (Opsional) -->
                <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 sm:p-6 shadow-sm space-y-5">
                    <div class="flex items-center gap-3 pb-3 border-b border-outline-variant/20">
                        <div class="w-9 h-9 rounded-xl bg-tertiary-fixed/70 text-on-tertiary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[20px]">tune</span>
                        </div>
                        <div>
                            <h2 class="font-headline-sm text-on-surface">Spesifikasi Komoditas (Opsional)</h2>
                            <p class="font-body-sm text-on-surface-variant">Informasi tambahan untuk membantu pembeli membandingkan detail produk.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="product_condition" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Kondisi Produk
                            </label>
                            <input type="text" id="product_condition" name="product_condition" maxlength="100"
                                   value="<?= $e($_POST['product_condition'] ?? '') ?>"
                                   placeholder="Contoh: Segar, baru dipanen"
                                   class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none transition-colors">
                        </div>

                        <div>
                            <label for="spec_shelf_life" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Masa Simpan
                            </label>
                            <input type="text" id="spec_shelf_life" name="spec_shelf_life" maxlength="255"
                                   value="<?= $e($spec_shelf_life) ?>"
                                   placeholder="Contoh: 3–4 Hari"
                                   class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none transition-colors">
                        </div>

                        <div>
                            <label for="spec_weight_volume" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Berat / Volume per Satuan
                            </label>
                            <input type="text" id="spec_weight_volume" name="spec_weight_volume" maxlength="255"
                                   value="<?= $e($spec_weight_volume) ?>"
                                   placeholder="Contoh: 1.000 gram"
                                   class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none transition-colors">
                        </div>

                        <div>
                            <label for="spec_origin" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Lokasi Asal Pengiriman
                            </label>
                            <input type="text" id="spec_origin" name="spec_origin" maxlength="255"
                                   value="<?= $e($spec_origin) ?>"
                                   placeholder="Contoh: Kab. Bandung"
                                   class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none transition-colors">
                        </div>
                    </div>

                    <!-- Spesifikasi Kustom Tambahan -->
                    <div class="pt-3 border-t border-outline-variant/20 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-label-md font-semibold text-on-surface">Spesifikasi Lainnya</p>
                            <button type="button" id="add-spec-btn"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-primary-fixed/40 text-primary hover:bg-primary-fixed text-label-sm font-semibold transition-colors cursor-pointer">
                                <span class="material-symbols-outlined text-[16px]">playlist_add</span>
                                <span>+ Tambah Spesifikasi Lain</span>
                            </button>
                        </div>

                        <div id="custom-specs-list" class="space-y-2.5">
                            <?php foreach ($custom_attrs as $ca): ?>
                                <div class="custom-spec-row grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center">
                                    <div class="sm:col-span-5">
                                        <input type="text" name="attr_name[]" maxlength="100"
                                               value="<?= $e($ca['name']) ?>"
                                               placeholder="Nama spesifikasi (misal: Varietas)"
                                               class="w-full px-3.5 py-2 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
                                    </div>
                                    <div class="sm:col-span-6">
                                        <input type="text" name="attr_value[]" maxlength="255"
                                               value="<?= $e($ca['value']) ?>"
                                               placeholder="Nilai spesifikasi (misal: Mentik Wangi)"
                                               class="w-full px-3.5 py-2 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
                                    </div>
                                    <div class="sm:col-span-1 flex justify-end">
                                        <button type="button"
                                                class="remove-spec-btn p-2 rounded-lg text-outline hover:text-error hover:bg-error-container/40 transition-colors cursor-pointer"
                                                aria-label="Hapus spesifikasi">
                                            <span class="material-symbols-outlined text-[18px]">delete</span>
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>

                <!-- Kartu 4: Foto Produk -->
                <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 sm:p-6 shadow-sm space-y-5">
                    <div class="flex items-center gap-3 pb-3 border-b border-outline-variant/20">
                        <div class="w-9 h-9 rounded-xl bg-primary-container text-secondary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[20px]">photo_camera</span>
                        </div>
                        <div>
                            <h2 class="font-headline-sm text-on-surface">Foto Produk <span class="text-error">*</span></h2>
                            <p class="font-body-sm text-on-surface-variant">Format JPG, PNG, atau WEBP dengan ukuran maksimal 2 MB.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-5 items-center">
                        <!-- Preview Foto -->
                        <div class="sm:col-span-5">
                            <div id="image-preview-box"
                                 class="w-full aspect-[4/3] rounded-2xl border border-outline-variant/40 bg-surface-container-low overflow-hidden flex flex-col items-center justify-center text-outline">
                                <img id="image-preview" src="" alt="Pratinjau foto produk" class="hidden w-full h-full object-cover">
                                <div id="image-placeholder" class="flex flex-col items-center text-center p-4">
                                    <span class="material-symbols-outlined text-[40px] mb-1.5">image</span>
                                    <span class="font-label-sm">Pratinjau foto akan tampil di sini</span>
                                </div>
                            </div>
                        </div>

                        <!-- Area Unggah -->
                        <div class="sm:col-span-7">
                            <label for="image"
                                   class="relative flex flex-col items-center justify-center w-full rounded-2xl border-2 border-dashed border-outline-variant hover:border-primary bg-surface-container-low/60 hover:bg-surface-container-low px-5 py-7 text-center cursor-pointer transition-colors">
                                <div class="w-12 h-12 rounded-full bg-primary-fixed/50 text-primary flex items-center justify-center mb-3">
                                    <span class="material-symbols-outlined text-[24px]">cloud_upload</span>
                                </div>
                                <span class="font-label-md font-semibold text-on-surface">
                                    Pilih Foto Produk
                                </span>
                                <span id="image-filename" class="font-body-sm text-on-surface-variant mt-1 break-all">
                                    Klik untuk memilih file JPG, PNG, atau WEBP (maks. 2 MB)
                                </span>
                                <input type="file" id="image" name="image" accept=".jpg,.jpeg,.png,.webp" required
                                       class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                            </label>
                        </div>
                    </div>
                </section>

                <!-- Tombol Simpan & Batal -->
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3 pt-2">
                    <a href="<?= BASE_URL ?>/seller/products.php"
                       class="inline-flex items-center justify-center px-5 py-3 rounded-xl border border-outline-variant/60 bg-surface-container-lowest text-on-surface hover:bg-surface-container-low font-label-md font-semibold transition-colors">
                        Batal
                    </a>
                    <button type="submit"
                            class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-primary text-on-primary hover:bg-secondary font-label-md font-semibold shadow-sm transition-colors cursor-pointer">
                        <span class="material-symbols-outlined text-[20px]">save</span>
                        <span>Simpan Produk</span>
                    </button>
                </div>
            </form>

        </main>
    </div>
</div>

<script>
(function () {
    // Kontrol sidebar mobile
    const sidebar  = document.getElementById('seller-sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');
    const openBtn  = document.getElementById('sidebar-open-btn');
    const closeBtn = document.getElementById('sidebar-close-btn');

    function openSidebar() {
        if (!sidebar || !backdrop) return;
        sidebar.classList.remove('-translate-x-full');
        backdrop.classList.remove('hidden');
    }

    function closeSidebar() {
        if (!sidebar || !backdrop) return;
        sidebar.classList.add('-translate-x-full');
        backdrop.classList.add('hidden');
    }

    if (openBtn) openBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (backdrop) backdrop.addEventListener('click', closeSidebar);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
        }
    });

    // Tambah / hapus baris spesifikasi kustom
    const specsList  = document.getElementById('custom-specs-list');
    const addSpecBtn = document.getElementById('add-spec-btn');

    function createSpecRow() {
        const row = document.createElement('div');
        row.className = 'custom-spec-row grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center';
        row.innerHTML =
            '<div class="sm:col-span-5">' +
                '<input type="text" name="attr_name[]" maxlength="100" ' +
                       'placeholder="Nama spesifikasi (misal: Varietas)" ' +
                       'class="w-full px-3.5 py-2 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">' +
            '</div>' +
            '<div class="sm:col-span-6">' +
                '<input type="text" name="attr_value[]" maxlength="255" ' +
                       'placeholder="Nilai spesifikasi (misal: Mentik Wangi)" ' +
                       'class="w-full px-3.5 py-2 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">' +
            '</div>' +
            '<div class="sm:col-span-1 flex justify-end">' +
                '<button type="button" class="remove-spec-btn p-2 rounded-lg text-outline hover:text-error hover:bg-error-container/40 transition-colors cursor-pointer" aria-label="Hapus spesifikasi">' +
                    '<span class="material-symbols-outlined text-[18px]">delete</span>' +
                '</button>' +
            '</div>';
        return row;
    }

    if (addSpecBtn && specsList) {
        addSpecBtn.addEventListener('click', function () {
            specsList.appendChild(createSpecRow());
        });

        specsList.addEventListener('click', function (event) {
            const removeBtn = event.target.closest('.remove-spec-btn');
            if (removeBtn) {
                const row = removeBtn.closest('.custom-spec-row');
                if (row) row.remove();
            }
        });
    }

    // Pratinjau foto produk sebelum submit
    const imageInput       = document.getElementById('image');
    const imagePreview     = document.getElementById('image-preview');
    const imagePlaceholder = document.getElementById('image-placeholder');
    const imageFilename    = document.getElementById('image-filename');

    if (imageInput && imagePreview && imagePlaceholder && imageFilename) {
        imageInput.addEventListener('change', function () {
            const file = imageInput.files && imageInput.files[0];
            if (!file) {
                imagePreview.src = '';
                imagePreview.classList.add('hidden');
                imagePlaceholder.classList.remove('hidden');
                imageFilename.textContent = 'Klik untuk memilih file JPG, PNG, atau WEBP (maks. 2 MB)';
                return;
            }

            imageFilename.textContent = file.name;
            const reader = new FileReader();
            reader.onload = function (e) {
                imagePreview.src = e.target.result;
                imagePreview.classList.remove('hidden');
                imagePlaceholder.classList.add('hidden');
            };
            reader.readAsDataURL(file);
        });
    }
})();
</script>
</body>
</html>
