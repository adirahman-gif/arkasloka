<?php
// ARKASLOKA - Dashboard Admin Panel
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/database.php';

require_role(['admin']);

// Helper escaping output HTML
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// Aksi POST: ubah status produk antara inactive dan available/out_of_stock
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (($_POST['action'] ?? '') === 'toggle_product_status') {
        $product_id = (int) ($_POST['product_id'] ?? 0);
        if ($product_id > 0) {
            $stmt = $conn->prepare('SELECT stock, availability_status FROM products WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $product_id);
            $stmt->execute();
            $target = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($target) {
                if ($target['availability_status'] === 'inactive') {
                    $new_status = ((int) $target['stock'] > 0) ? 'available' : 'out_of_stock';
                } else {
                    $new_status = 'inactive';
                }

                $stmt = $conn->prepare('UPDATE products SET availability_status = ? WHERE id = ?');
                $stmt->bind_param('si', $new_status, $product_id);
                $stmt->execute();
                $stmt->close();

                $flag = ($new_status === 'inactive') ? 'deactivated' : 'activated';
                header('Location: ' . BASE_URL . '/admin/dashboard.php?status_updated=' . $flag);
                exit;
            }
        }

        header('Location: ' . BASE_URL . '/admin/dashboard.php');
        exit;
    }
}

// 1. KPI 1: Total Pengguna (rincian buyer & seller)
$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total_users,
        COALESCE(SUM(CASE WHEN role = 'buyer' THEN 1 ELSE 0 END), 0) AS total_buyers,
        COALESCE(SUM(CASE WHEN role = 'seller' THEN 1 ELSE 0 END), 0) AS total_sellers
     FROM users"
);
$stmt->execute();
$user_kpi = $stmt->get_result()->fetch_assoc();
$stmt->close();

$total_users   = (int) ($user_kpi['total_users'] ?? 0);
$total_buyers  = (int) ($user_kpi['total_buyers'] ?? 0);
$total_sellers = (int) ($user_kpi['total_sellers'] ?? 0);

// 2. KPI 2: Mitra Penjual (seller_profiles: total, verified, pending)
$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total_profiles,
        COALESCE(SUM(CASE WHEN verification_status = 'verified' THEN 1 ELSE 0 END), 0) AS verified_sellers,
        COALESCE(SUM(CASE WHEN verification_status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_sellers
     FROM seller_profiles"
);
$stmt->execute();
$seller_kpi = $stmt->get_result()->fetch_assoc();
$stmt->close();

$total_profiles   = (int) ($seller_kpi['total_profiles'] ?? 0);
$verified_sellers = (int) ($seller_kpi['verified_sellers'] ?? 0);
$pending_sellers  = (int) ($seller_kpi['pending_sellers'] ?? 0);

// 3. KPI 3: Produk Tayang (available, out_of_stock, inactive)
$stmt = $conn->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN availability_status = 'available' THEN 1 ELSE 0 END), 0) AS available_products,
        COALESCE(SUM(CASE WHEN availability_status = 'out_of_stock' THEN 1 ELSE 0 END), 0) AS out_of_stock_products,
        COALESCE(SUM(CASE WHEN availability_status = 'inactive' THEN 1 ELSE 0 END), 0) AS inactive_products
     FROM products"
);
$stmt->execute();
$product_kpi = $stmt->get_result()->fetch_assoc();
$stmt->close();

$available_products    = (int) ($product_kpi['available_products'] ?? 0);
$out_of_stock_products = (int) ($product_kpi['out_of_stock_products'] ?? 0);
$inactive_products     = (int) ($product_kpi['inactive_products'] ?? 0);

// 4. KPI 4: Kategori Aktif
$stmt = $conn->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END), 0) AS active_categories,
        COUNT(*) AS total_categories
     FROM categories"
);
$stmt->execute();
$category_kpi = $stmt->get_result()->fetch_assoc();
$stmt->close();

$active_categories = (int) ($category_kpi['active_categories'] ?? 0);
$total_categories  = (int) ($category_kpi['total_categories'] ?? 0);

// 5. Tabel Produk Terbaru (maksimal 10 produk terbaru)
$stmt = $conn->prepare(
    'SELECT p.id, p.product_name, p.price, p.stock, p.unit, p.image, p.availability_status,
            c.category_name,
            COALESCE(sp.store_name, u.name) AS store_name,
            sp.city
     FROM products p
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = p.seller_id
     LEFT JOIN seller_profiles sp ON sp.user_id = p.seller_id
     ORDER BY p.created_at DESC
     LIMIT 10'
);
$stmt->execute();
$recent_products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Mapping status produk dalam bahasa Indonesia
$status_map = [
    'available'    => ['label' => 'Tayang',     'class' => 'bg-secondary-fixed/80 text-on-secondary-fixed'],
    'out_of_stock' => ['label' => 'Stok habis', 'class' => 'bg-tertiary-fixed text-on-tertiary-fixed'],
    'inactive'     => ['label' => 'Nonaktif',   'class' => 'bg-surface-container-high text-on-surface-variant'],
];

$notice = null;
$status_updated = $_GET['status_updated'] ?? '';
if ($status_updated === 'activated') {
    $notice = 'Status produk berhasil diaktifkan kembali.';
} elseif ($status_updated === 'deactivated') {
    $notice = 'Produk berhasil dinonaktifkan dari katalog.';
}

$admin_name = $_SESSION['name'] ?? 'Administrator';

$page_title = 'Admin Panel';
require __DIR__ . '/../includes/header.php';
?>

<div class="min-h-screen flex flex-col lg:flex-row bg-surface text-on-surface">

    <!-- Backdrop Sidebar Mobile -->
    <div id="sidebar-backdrop"
         class="fixed inset-0 z-40 bg-primary/50 backdrop-blur-sm hidden lg:hidden"
         aria-hidden="true"></div>

    <!-- Sidebar Kiri (ARKASLOKA - Admin Panel) -->
    <aside id="admin-sidebar"
           class="fixed inset-y-0 left-0 z-50 w-72 bg-primary-container text-on-primary flex flex-col justify-between transform -translate-x-full lg:translate-x-0 lg:sticky lg:top-0 lg:h-screen transition-transform duration-200 ease-in-out shadow-xl lg:shadow-none">

        <div class="flex flex-col flex-1 overflow-y-auto">
            <!-- Brand Header -->
            <div class="px-6 py-5 flex items-center justify-between border-b border-on-primary-container/20">
                <a href="<?= BASE_URL ?>/admin/dashboard.php" class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-secondary flex items-center justify-center text-on-secondary shrink-0 shadow-sm">
                        <span class="material-symbols-outlined text-[22px]">admin_panel_settings</span>
                    </div>
                    <div class="min-w-0">
                        <div class="font-headline-sm text-on-primary tracking-tight leading-tight truncate">
                            ARKASLOKA
                        </div>
                        <div class="text-label-sm text-secondary-fixed font-semibold tracking-wide uppercase">
                            Admin Panel
                        </div>
                    </div>
                </a>
                <button type="button" id="sidebar-close-btn"
                        class="lg:hidden p-1.5 rounded-lg text-on-primary-container hover:text-on-primary hover:bg-primary/50 transition-colors"
                        aria-label="Tutup menu">
                    <span class="material-symbols-outlined text-[22px]">close</span>
                </button>
            </div>

            <!-- Info Akun Admin -->
            <div class="px-5 pt-5 pb-4">
                <div class="rounded-xl bg-primary/60 border border-on-primary-container/20 p-4 flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg bg-primary-fixed/20 text-primary-fixed flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-[22px]">shield_person</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-label-sm text-on-primary-container">Masuk sebagai</p>
                        <p class="font-label-md font-bold text-on-primary truncate" title="<?= $e($admin_name) ?>">
                            <?= $e($admin_name) ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Menu Navigasi Admin -->
            <nav class="px-4 py-2 space-y-1 flex-1" aria-label="Navigasi Admin">
                <p class="px-3 pb-1 text-label-sm uppercase tracking-wider text-on-primary-container/80 font-semibold">
                    Administrasi
                </p>

                <a href="<?= BASE_URL ?>/admin/dashboard.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-secondary text-on-secondary font-label-md font-semibold shadow-sm transition-colors">
                    <span class="material-symbols-outlined text-[20px]">dashboard</span>
                    <span>Ringkasan Sistem</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/sellers.php"
                   class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                    <span class="flex items-center gap-3">
                        <span class="material-symbols-outlined text-[20px]">verified_user</span>
                        <span>Verifikasi Toko</span>
                    </span>
                    <?php if ($pending_sellers > 0): ?>
                        <span class="px-2 py-0.5 rounded-full bg-tertiary-fixed text-on-tertiary-fixed text-label-sm font-bold">
                            <?= $pending_sellers ?>
                        </span>
                    <?php endif; ?>
                </a>

                <a href="<?= BASE_URL ?>/admin/products.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                    <span class="material-symbols-outlined text-[20px]">inventory_2</span>
                    <span>Moderasi Produk</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/categories.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                    <span class="material-symbols-outlined text-[20px]">category</span>
                    <span>Kelola Kategori</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/users.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                    <span class="material-symbols-outlined text-[20px]">group</span>
                    <span>Data Pengguna</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/orders.php"
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
                    <span class="material-symbols-outlined text-[20px]">receipt_long</span>
                    <span>Laporan Pesanan</span>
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
                    <div class="font-label-md font-bold text-on-primary leading-tight">ARKASLOKA - Admin Panel</div>
                    <div class="text-label-sm text-secondary-fixed truncate"><?= $e($admin_name) ?></div>
                </div>
            </div>
            <a href="<?= BASE_URL ?>/admin/sellers.php"
               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-secondary text-on-secondary text-label-sm font-bold shrink-0">
                <span class="material-symbols-outlined text-[16px]">verified_user</span>
                <span>Toko</span>
            </a>
        </header>

        <main class="flex-1 px-4 sm:px-6 lg:px-8 py-6 lg:py-8 max-w-7xl w-full mx-auto space-y-6 lg:space-y-8">

            <!-- Judul Halaman -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <p class="text-label-sm uppercase tracking-wider font-semibold text-secondary">
                        ARKASLOKA - Admin Panel
                    </p>
                    <h1 class="font-headline-lg text-on-surface mt-0.5">
                        Ringkasan Sistem
                    </h1>
                    <p class="font-body-sm text-on-surface-variant mt-1">
                        Halo, <span class="font-semibold text-on-surface"><?= $e($admin_name) ?></span>. Pantau statistik pengguna, verifikasi toko, kategori, dan moderasi produk terbaru.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="<?= BASE_URL ?>/admin/sellers.php"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-surface-container-lowest border border-outline-variant/50 text-on-surface hover:bg-surface-container-low font-label-md font-semibold transition-colors">
                        <span class="material-symbols-outlined text-[18px] text-primary">verified_user</span>
                        <span>Verifikasi Toko</span>
                    </a>
                    <a href="<?= BASE_URL ?>/admin/products.php"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary text-on-primary hover:bg-secondary font-label-md font-semibold shadow-sm transition-colors">
                        <span class="material-symbols-outlined text-[18px]">inventory_2</span>
                        <span>Moderasi Produk</span>
                    </a>
                </div>
            </div>

            <!-- Notifikasi Perubahan Status Produk -->
            <?php if ($notice !== null): ?>
                <div class="rounded-2xl bg-secondary-fixed/40 border border-secondary/30 px-4 py-3.5 flex items-center gap-3 text-on-secondary-fixed">
                    <span class="material-symbols-outlined text-[20px] text-secondary shrink-0">check_circle</span>
                    <span class="font-body-sm font-medium"><?= $e($notice) ?></span>
                </div>
            <?php endif; ?>

            <!-- 4 Kartu KPI -->
            <section aria-label="Statistik Sistem ARKASLOKA" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 lg:gap-6">

                <!-- Kartu 1: Total Pengguna -->
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-label-sm text-on-surface-variant">Total Pengguna</p>
                            <p class="font-headline-lg text-on-surface mt-1.5"><?= $total_users ?></p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-primary-fixed/50 text-primary flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">group</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-4 pt-3 border-t border-outline-variant/20">
                        <?= $total_buyers ?> pembeli &bull; <?= $total_sellers ?> penjual
                    </p>
                </div>

                <!-- Kartu 2: Mitra Penjual -->
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-label-sm text-on-surface-variant">Mitra Penjual</p>
                            <p class="font-headline-lg text-on-surface mt-1.5"><?= $total_profiles ?></p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-secondary-fixed/60 text-on-secondary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">storefront</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-4 pt-3 border-t border-outline-variant/20">
                        <?= $verified_sellers ?> terverifikasi &bull; <?= $pending_sellers ?> menunggu
                    </p>
                </div>

                <!-- Kartu 3: Produk Tayang -->
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-label-sm text-on-surface-variant">Produk Tayang</p>
                            <p class="font-headline-lg text-on-surface mt-1.5"><?= $available_products ?></p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-primary-container text-secondary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">inventory_2</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-4 pt-3 border-t border-outline-variant/20">
                        <?= $out_of_stock_products ?> stok habis &bull; <?= $inactive_products ?> nonaktif
                    </p>
                </div>

                <!-- Kartu 4: Kategori Aktif -->
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-label-sm text-on-surface-variant">Kategori Aktif</p>
                            <p class="font-headline-lg text-on-surface mt-1.5"><?= $active_categories ?></p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-tertiary-fixed/70 text-on-tertiary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">category</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-4 pt-3 border-t border-outline-variant/20">
                        Dari <?= $total_categories ?> kategori terdaftar
                    </p>
                </div>

            </section>

            <!-- Notifikasi Toko Menunggu Verifikasi -->
            <?php if ($pending_sellers > 0): ?>
                <div class="rounded-2xl bg-tertiary-fixed/60 border border-tertiary-fixed-dim p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <span class="material-symbols-outlined text-on-tertiary-fixed text-[22px] shrink-0 mt-0.5">pending_actions</span>
                        <div class="font-body-sm text-on-tertiary-fixed">
                            <p class="font-semibold">
                                Ada <?= $pending_sellers ?> toko penjual menunggu verifikasi
                            </p>
                            <p class="text-on-tertiary-fixed-variant">
                                Tinjau profil toko yang mendaftar agar mitra dapat berjualan dengan status terverifikasi.
                            </p>
                        </div>
                    </div>
                    <a href="<?= BASE_URL ?>/admin/sellers.php"
                       class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-tertiary text-on-tertiary text-label-sm font-semibold hover:bg-tertiary-container transition-colors shrink-0">
                        <span>Tinjau Toko</span>
                        <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                    </a>
                </div>
            <?php endif; ?>

            <!-- Tabel Produk Terbaru (Maksimal 10) -->
            <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
                <div class="px-5 sm:px-6 py-4 border-b border-outline-variant/20 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <h2 class="font-headline-sm text-on-surface">Produk Terbaru</h2>
                        <span class="px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant text-label-sm font-semibold">
                            <?= count($recent_products) ?> produk
                        </span>
                    </div>
                    <a href="<?= BASE_URL ?>/admin/products.php"
                       class="inline-flex items-center gap-1 text-label-md font-semibold text-primary hover:text-secondary transition-colors">
                        <span>Lihat Semua Produk</span>
                        <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                    </a>
                </div>

                <?php if (empty($recent_products)): ?>
                    <div class="px-6 py-12 text-center">
                        <div class="w-14 h-14 mx-auto rounded-2xl bg-surface-container flex items-center justify-center text-outline mb-3">
                            <span class="material-symbols-outlined text-[30px]">inventory_2</span>
                        </div>
                        <h3 class="font-headline-sm text-on-surface">Belum ada produk</h3>
                        <p class="font-body-sm text-on-surface-variant mt-1 max-w-md mx-auto">
                            Belum ada produk yang ditambahkan oleh penjual di katalog ARKASLOKA.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-surface-container-low border-b border-outline-variant/20 text-label-sm uppercase tracking-wider text-on-surface-variant">
                                    <th class="py-3.5 px-5 font-semibold">Produk</th>
                                    <th class="py-3.5 px-4 font-semibold">Toko &amp; Kota</th>
                                    <th class="py-3.5 px-4 font-semibold">Kategori</th>
                                    <th class="py-3.5 px-4 font-semibold">Harga</th>
                                    <th class="py-3.5 px-4 font-semibold">Status</th>
                                    <th class="py-3.5 px-5 font-semibold text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-outline-variant/20 font-body-sm">
                                <?php foreach ($recent_products as $p):
                                    $st = $status_map[$p['availability_status']] ?? [
                                        'label' => $p['availability_status'],
                                        'class' => 'bg-surface-container-high text-on-surface-variant',
                                    ];
                                    $is_inactive = ($p['availability_status'] === 'inactive');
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
                                                    <p class="text-label-sm text-on-surface-variant">
                                                        Stok: <?= (int) $p['stock'] ?> <?= $e($p['unit']) ?>
                                                    </p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-3.5 px-4 whitespace-nowrap">
                                            <p class="font-medium text-on-surface"><?= $e($p['store_name']) ?></p>
                                            <?php if (!empty($p['city'])): ?>
                                                <p class="text-label-sm text-on-surface-variant"><?= $e($p['city']) ?></p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3.5 px-4 text-on-surface-variant whitespace-nowrap">
                                            <?= $e($p['category_name']) ?>
                                        </td>
                                        <td class="py-3.5 px-4 whitespace-nowrap">
                                            <span class="font-semibold text-on-surface"><?= $e(rupiah($p['price'])) ?></span>
                                            <span class="text-on-surface-variant">/ <?= $e($p['unit']) ?></span>
                                        </td>
                                        <td class="py-3.5 px-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-label-sm font-semibold <?= $st['class'] ?>">
                                                <?= $e($st['label']) ?>
                                            </span>
                                        </td>
                                        <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                            <form method="post" action="<?= BASE_URL ?>/admin/dashboard.php" class="inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="toggle_product_status">
                                                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                                                <?php if ($is_inactive): ?>
                                                    <button type="submit"
                                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-secondary/50 text-secondary hover:bg-secondary hover:text-on-secondary text-label-sm font-semibold transition-colors cursor-pointer">
                                                        <span class="material-symbols-outlined text-[16px]">visibility</span>
                                                        <span>Aktifkan</span>
                                                    </button>
                                                <?php else: ?>
                                                    <button type="submit"
                                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-error/40 text-error hover:bg-error hover:text-on-error hover:border-error text-label-sm font-semibold transition-colors cursor-pointer">
                                                        <span class="material-symbols-outlined text-[16px]">visibility_off</span>
                                                        <span>Nonaktifkan</span>
                                                    </button>
                                                <?php endif; ?>
                                            </form>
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
    const sidebar  = document.getElementById('admin-sidebar');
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
