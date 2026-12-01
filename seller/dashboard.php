<?php
// ARKASLOKA - Dashboard Mitra Penjual
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../config/database.php';

require_role(['seller']);

$seller_id = (int) $_SESSION['user_id'];

// Helper escaping output HTML
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// 1. Ambil profil toko penjual (fallback ke nama akun dan "Menunggu Verifikasi" jika belum ada)
$stmt = $conn->prepare(
    'SELECT store_name, verification_status, city, province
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

// 2. KPI 1 (Produk Aktif) & KPI 4 (Produk Stok Menipis/Habis)
$stmt = $conn->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN availability_status = 'available' THEN 1 ELSE 0 END), 0) AS active_products,
        COALESCE(SUM(CASE WHEN availability_status != 'inactive' AND stock <= 5 THEN 1 ELSE 0 END), 0) AS low_stock_products
     FROM products
     WHERE seller_id = ?"
);
$stmt->bind_param('i', $seller_id);
$stmt->execute();
$product_kpi = $stmt->get_result()->fetch_assoc();
$stmt->close();

$active_products    = (int) ($product_kpi['active_products'] ?? 0);
$low_stock_products = (int) ($product_kpi['low_stock_products'] ?? 0);

// 3. KPI 2 (Pesanan Perlu Diproses) & KPI 3 (Total Pendapatan Selesai)
$stmt = $conn->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN order_status IN ('pending', 'confirmed', 'processing') THEN 1 ELSE 0 END), 0) AS pending_orders,
        COALESCE(SUM(CASE WHEN order_status = 'completed' THEN total_price ELSE 0 END), 0) AS completed_revenue
     FROM orders
     WHERE seller_id = ?"
);
$stmt->bind_param('i', $seller_id);
$stmt->execute();
$order_kpi = $stmt->get_result()->fetch_assoc();
$stmt->close();

$pending_orders    = (int) ($order_kpi['pending_orders'] ?? 0);
$completed_revenue = (float) ($order_kpi['completed_revenue'] ?? 0);

// 4. Daftar ringkasan produk milik seller ini
$stmt = $conn->prepare(
    'SELECT p.id, p.product_name, p.price, p.stock, p.unit, p.image, p.availability_status, c.category_name
     FROM products p
     JOIN categories c ON c.id = p.category_id
     WHERE p.seller_id = ?
     ORDER BY p.created_at DESC'
);
$stmt->bind_param('i', $seller_id);
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Mapping status produk dalam bahasa Indonesia
$status_map = [
    'available'    => ['label' => 'Aktif',      'class' => 'bg-secondary-fixed/80 text-on-secondary-fixed'],
    'out_of_stock' => ['label' => 'Stok habis', 'class' => 'bg-tertiary-fixed text-on-tertiary-fixed'],
    'inactive'     => ['label' => 'Nonaktif',   'class' => 'bg-surface-container-high text-on-surface-variant'],
];

$page_title = 'Dashboard Mitra';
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
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-secondary text-on-secondary font-label-md font-semibold shadow-sm transition-colors">
                    <span class="material-symbols-outlined text-[20px]">dashboard</span>
                    <span>Ringkasan</span>
                </a>

                <a href="<?= BASE_URL ?>/seller/products.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                    <span class="material-symbols-outlined text-[20px]">inventory_2</span>
                    <span>Produk Saya</span>
                </a>

                <a href="<?= BASE_URL ?>/seller/add-product.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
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
            <a href="<?= BASE_URL ?>/seller/add-product.php"
               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-secondary text-on-secondary text-label-sm font-bold shrink-0">
                <span class="material-symbols-outlined text-[16px]">add</span>
                <span>Produk</span>
            </a>
        </header>

        <main class="flex-1 px-4 sm:px-6 lg:px-8 py-6 lg:py-8 max-w-7xl w-full mx-auto space-y-6 lg:space-y-8">

            <!-- Judul Halaman & Tombol Aksi -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <p class="text-label-sm uppercase tracking-wider font-semibold text-secondary">
                        Dashboard Penjual
                    </p>
                    <h1 class="font-headline-lg text-on-surface mt-0.5">
                        Ringkasan Toko
                    </h1>
                    <p class="font-body-sm text-on-surface-variant mt-1">
                        Halo, <span class="font-semibold text-on-surface"><?= $e($_SESSION['name'] ?? $store_name) ?></span>. Pantau produk dan pesanan toko Anda secara langsung.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="<?= BASE_URL ?>/seller/orders.php"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-surface-container-lowest border border-outline-variant/50 text-on-surface hover:bg-surface-container-low font-label-md font-semibold transition-colors">
                        <span class="material-symbols-outlined text-[18px] text-primary">shopping_bag</span>
                        <span>Pesanan Masuk</span>
                    </a>
                    <a href="<?= BASE_URL ?>/seller/add-product.php"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary text-on-primary hover:bg-secondary font-label-md font-semibold shadow-sm transition-colors">
                        <span class="material-symbols-outlined text-[18px]">add</span>
                        <span>Tambah Produk</span>
                    </a>
                </div>
            </div>

            <!-- Pemberitahuan jika profil toko belum diisi -->
            <?php if (!$profile): ?>
                <div class="rounded-2xl bg-tertiary-fixed/50 border border-tertiary-fixed-dim p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-on-tertiary-fixed text-[22px] shrink-0 mt-0.5">info</span>
                        <div class="font-body-sm text-on-tertiary-fixed">
                            <p class="font-semibold">Profil toko belum dilengkapi</p>
                            <p class="text-on-tertiary-fixed-variant">
                                Saat ini nama akun pribadi Anda digunakan sebagai nama toko. Lengkapi profil toko agar pembeli lebih mudah mengenali usaha Anda.
                            </p>
                        </div>
                    </div>
                    <a href="<?= BASE_URL ?>/seller/profile.php"
                       class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-tertiary text-on-tertiary text-label-sm font-semibold hover:bg-tertiary-container transition-colors shrink-0">
                        <span>Lengkapi Profil</span>
                        <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                    </a>
                </div>
            <?php endif; ?>

            <!-- Kartu KPI -->
            <section aria-label="Ringkasan Kinerja Toko" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 lg:gap-6">

                <!-- KPI 1: Produk Aktif -->
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-label-sm text-on-surface-variant">Produk Aktif</p>
                            <p class="font-headline-lg text-on-surface mt-1.5"><?= $active_products ?></p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-primary-fixed/50 text-primary flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">inventory_2</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-4 pt-3 border-t border-outline-variant/20">
                        Produk berstatus tersedia di katalog
                    </p>
                </div>

                <!-- KPI 2: Pesanan Perlu Diproses -->
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-label-sm text-on-surface-variant">Pesanan Perlu Diproses</p>
                            <p class="font-headline-lg text-on-surface mt-1.5"><?= $pending_orders ?></p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-secondary-fixed/60 text-on-secondary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">pending_actions</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-4 pt-3 border-t border-outline-variant/20">
                        Menunggu konfirmasi atau pengiriman
                    </p>
                </div>

                <!-- KPI 3: Total Pendapatan Selesai -->
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-label-sm text-on-surface-variant">Pendapatan Selesai</p>
                            <p class="font-headline-md text-primary mt-2 truncate" title="<?= $e(rupiah($completed_revenue)) ?>">
                                <?= $e(rupiah($completed_revenue)) ?>
                            </p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-primary-container text-secondary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">payments</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-4 pt-3 border-t border-outline-variant/20">
                        Total nilai pesanan selesai
                    </p>
                </div>

                <!-- KPI 4: Produk Stok Menipis/Habis -->
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-label-sm text-on-surface-variant">Stok Menipis / Habis</p>
                            <p class="font-headline-lg <?= $low_stock_products > 0 ? 'text-error' : 'text-on-surface' ?> mt-1.5">
                                <?= $low_stock_products ?>
                            </p>
                        </div>
                        <div class="w-11 h-11 rounded-xl <?= $low_stock_products > 0 ? 'bg-error-container text-on-error-container' : 'bg-surface-container text-on-surface-variant' ?> flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">warning</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-4 pt-3 border-t border-outline-variant/20">
                        Produk aktif dengan stok &le; 5
                    </p>
                </div>

            </section>

            <!-- Tabel Ringkasan Produk Milik Seller -->
            <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
                <div class="px-5 sm:px-6 py-4 border-b border-outline-variant/20 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <h2 class="font-headline-sm text-on-surface">Ringkasan Produk Saya</h2>
                        <span class="px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant text-label-sm font-semibold">
                            <?= count($products) ?> produk
                        </span>
                    </div>
                    <div class="flex items-center gap-3">
                        <a href="<?= BASE_URL ?>/seller/products.php"
                           class="inline-flex items-center gap-1 text-label-md font-semibold text-primary hover:text-secondary transition-colors">
                            <span>Kelola Semua</span>
                            <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                        </a>
                    </div>
                </div>

                <?php if (empty($products)): ?>
                    <div class="px-6 py-12 text-center">
                        <div class="w-14 h-14 mx-auto rounded-2xl bg-surface-container flex items-center justify-center text-outline mb-3">
                            <span class="material-symbols-outlined text-[30px]">inventory_2</span>
                        </div>
                        <h3 class="font-headline-sm text-on-surface">Belum ada produk</h3>
                        <p class="font-body-sm text-on-surface-variant mt-1 max-w-md mx-auto">
                            Mulai tambahkan produk pertanian, perikanan, peternakan, atau sarana budi daya Anda agar tampil di katalog ARKASLOKA.
                        </p>
                        <a href="<?= BASE_URL ?>/seller/add-product.php"
                           class="inline-flex items-center gap-2 mt-5 px-5 py-2.5 rounded-xl bg-primary text-on-primary hover:bg-secondary font-label-md font-semibold transition-colors">
                            <span class="material-symbols-outlined text-[18px]">add</span>
                            <span>Tambah Produk Pertama</span>
                        </a>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-surface-container-low border-b border-outline-variant/20 text-label-sm uppercase tracking-wider text-on-surface-variant">
                                    <th class="py-3.5 px-5 font-semibold">Produk</th>
                                    <th class="py-3.5 px-4 font-semibold">Kategori</th>
                                    <th class="py-3.5 px-4 font-semibold">Harga</th>
                                    <th class="py-3.5 px-4 font-semibold">Stok</th>
                                    <th class="py-3.5 px-4 font-semibold">Status</th>
                                    <th class="py-3.5 px-5 font-semibold text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-outline-variant/20 font-body-sm">
                                <?php foreach ($products as $p):
                                    $st = $status_map[$p['availability_status']] ?? [
                                        'label' => $p['availability_status'],
                                        'class' => 'bg-surface-container-high text-on-surface-variant',
                                    ];
                                    $stok = (int) $p['stock'];
                                    $stok_rendah = ($p['availability_status'] !== 'inactive' && $stok <= 5);
                                ?>
                                    <tr class="hover:bg-surface-container-low/60 transition-colors">
                                        <td class="py-3.5 px-5">
                                            <div class="flex items-center gap-3.5 min-w-[200px]">
                                                <?php if (!empty($p['image'])): ?>
                                                    <img src="<?= BASE_URL ?>/uploads/<?= $e($p['image']) ?>"
                                                         alt="<?= $e($p['product_name']) ?>"
                                                         class="w-12 h-12 rounded-xl object-cover bg-surface-container shrink-0 border border-outline-variant/20">
                                                <?php else: ?>
                                                    <div class="w-12 h-12 rounded-xl bg-surface-container flex items-center justify-center text-outline shrink-0">
                                                        <span class="material-symbols-outlined text-[22px]">image</span>
                                                    </div>
                                                <?php endif; ?>
                                                <div class="min-w-0">
                                                    <p class="font-label-md font-semibold text-on-surface line-clamp-1">
                                                        <?= $e($p['product_name']) ?>
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-3.5 px-4 text-on-surface-variant whitespace-nowrap">
                                            <?= $e($p['category_name']) ?>
                                        </td>
                                        <td class="py-3.5 px-4 whitespace-nowrap">
                                            <span class="font-semibold text-on-surface"><?= $e(rupiah($p['price'])) ?></span>
                                            <span class="text-on-surface-variant">/ <?= $e($p['unit']) ?></span>
                                        </td>
                                        <td class="py-3.5 px-4 whitespace-nowrap">
                                            <span class="font-semibold <?= $stok_rendah ? 'text-error' : 'text-on-surface' ?>">
                                                <?= $stok ?>
                                            </span>
                                            <span class="text-on-surface-variant text-label-sm">
                                                <?= $e($p['unit']) ?>
                                            </span>
                                        </td>
                                        <td class="py-3.5 px-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-label-sm font-semibold <?= $st['class'] ?>">
                                                <?= $e($st['label']) ?>
                                            </span>
                                        </td>
                                        <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                            <a href="<?= BASE_URL ?>/seller/product-edit.php?id=<?= (int) $p['id'] ?>"
                                               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-outline-variant/60 text-primary hover:bg-primary hover:text-on-primary hover:border-primary text-label-sm font-semibold transition-colors">
                                                <span class="material-symbols-outlined text-[16px]">edit</span>
                                                <span>Edit</span>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

        </main>
    </div>
</div>

<script>
(function () {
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
})();
</script>
</body>
</html>
