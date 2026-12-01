<?php
// ARKASLOKA - Laporan Pesanan (Admin Panel)
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/database.php';

require_role(['admin']);

// Helper escaping output HTML
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// Helper format tanggal & waktu dalam bahasa Indonesia
$format_waktu = static function (?string $datetime): string {
    if ($datetime === null || $datetime === '') {
        return '-';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '-';
    }
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $m = (int) date('n', $ts);
    return date('d', $ts) . ' ' . ($bulan[$m] ?? date('M', $ts)) . ' ' . date('Y', $ts) . ', ' . date('H:i', $ts);
};

// Mapping badge status pesanan
$status_map = [
    'pending'    => ['label' => 'Menunggu Konfirmasi', 'class' => 'bg-tertiary-fixed text-on-tertiary-fixed'],
    'confirmed'  => ['label' => 'Dikonfirmasi',        'class' => 'bg-secondary-fixed text-on-secondary-fixed'],
    'processing' => ['label' => 'Diproses',            'class' => 'bg-secondary-container text-on-secondary-container'],
    'shipped'    => ['label' => 'Dikirim',             'class' => 'bg-primary-fixed text-on-primary-fixed'],
    'completed'  => ['label' => 'Selesai',             'class' => 'bg-primary-container text-on-primary'],
    'cancelled'  => ['label' => 'Dibatalkan',          'class' => 'bg-error-container text-on-error-container'],
];

// Parameter pencarian & filter status (GET)
$q             = trim((string) ($_GET['q'] ?? ''));
$status_filter = $_GET['status'] ?? '';
if ($status_filter !== '' && !isset($status_map[$status_filter])) {
    $status_filter = '';
}

// 1. 4 Ringkasan metrik nyata dari tabel orders
$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(CASE WHEN order_status IN ('pending', 'confirmed', 'processing', 'shipped') THEN 1 ELSE 0 END), 0) AS active_orders,
        COALESCE(SUM(CASE WHEN order_status = 'completed' THEN 1 ELSE 0 END), 0) AS completed_orders,
        COALESCE(SUM(CASE WHEN order_status = 'completed' THEN total_price ELSE 0 END), 0) AS completed_value
     FROM orders"
);
$stmt->execute();
$order_kpi = $stmt->get_result()->fetch_assoc();
$stmt->close();

$total_orders     = (int) ($order_kpi['total_orders'] ?? 0);
$active_orders    = (int) ($order_kpi['active_orders'] ?? 0);
$completed_orders = (int) ($order_kpi['completed_orders'] ?? 0);
$completed_value  = (float) ($order_kpi['completed_value'] ?? 0);

// Hitung toko menunggu verifikasi untuk badge sidebar
$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM seller_profiles WHERE verification_status = 'pending'");
$stmt->execute();
$pending_sellers = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

// 2. Ambil daftar pesanan (JOIN buyer, JOIN seller, LEFT JOIN seller_profiles)
$sql = "SELECT o.id, o.order_number, o.total_price, o.shipping_address, o.order_status, o.created_at,
               buyer.name AS buyer_name, buyer.phone AS buyer_phone,
               COALESCE(NULLIF(sp.store_name, ''), seller.name) AS store_name
        FROM orders o
        JOIN users buyer ON buyer.id = o.buyer_id
        JOIN users seller ON seller.id = o.seller_id
        LEFT JOIN seller_profiles sp ON sp.user_id = o.seller_id
        WHERE 1=1";
$types  = '';
$params = [];

if ($q !== '') {
    $sql .= " AND (o.order_number LIKE ? OR buyer.name LIKE ? OR COALESCE(NULLIF(sp.store_name, ''), seller.name) LIKE ?)";
    $like = '%' . $q . '%';
    $types .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($status_filter !== '') {
    $sql .= ' AND o.order_status = ?';
    $types .= 's';
    $params[] = $status_filter;
}

$sql .= ' ORDER BY o.created_at DESC, o.id DESC';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// 3. Ambil snapshot item pesanan dari order_items
$items_by_order = [];
if (!empty($orders)) {
    $order_ids    = array_map(static fn(array $row): int => (int) $row['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($order_ids), '?'));
    $item_types   = str_repeat('i', count($order_ids));

    $stmt = $conn->prepare(
        "SELECT order_id, product_name, price, quantity, unit
         FROM order_items
         WHERE order_id IN ($placeholders)
         ORDER BY id ASC"
    );
    $stmt->bind_param($item_types, ...$order_ids);
    $stmt->execute();
    $all_items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($all_items as $it) {
        $items_by_order[(int) $it['order_id']][] = $it;
    }
}

$admin_name = $_SESSION['name'] ?? 'Administrator';

$page_title = 'Laporan Pesanan';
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
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-on-primary/90 hover:bg-primary/50 hover:text-on-primary font-label-md transition-colors">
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
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-secondary text-on-secondary font-label-md font-semibold shadow-sm transition-colors">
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
                    <div class="text-label-sm text-secondary-fixed truncate">Laporan Pesanan</div>
                </div>
            </div>
            <a href="<?= BASE_URL ?>/admin/dashboard.php"
               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-primary/70 text-on-primary text-label-sm font-semibold shrink-0">
                <span class="material-symbols-outlined text-[16px]">dashboard</span>
                <span>Ringkasan</span>
            </a>
        </header>

        <main class="flex-1 px-4 sm:px-6 lg:px-8 py-6 lg:py-8 max-w-7xl w-full mx-auto space-y-6">

            <!-- Judul Halaman -->
            <div>
                <p class="text-label-sm uppercase tracking-wider font-semibold text-secondary">
                    ARKASLOKA - Admin Panel
                </p>
                <h1 class="font-headline-lg text-on-surface mt-0.5">
                    Laporan Pesanan
                </h1>
                <p class="font-body-sm text-on-surface-variant mt-1">
                    Pantau seluruh transaksi pemesanan antara pembeli dan mitra penjual di ARKASLOKA.
                </p>
            </div>

            <!-- 4 Metrik Nyata dari Database -->
            <section aria-label="Ringkasan Metrik Pesanan" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-label-sm text-on-surface-variant">Total Semua Pesanan</p>
                            <p class="font-headline-lg text-on-surface mt-1.5"><?= $total_orders ?></p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-primary-fixed/50 text-primary flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">receipt_long</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-3 pt-3 border-t border-outline-variant/20">
                        Seluruh pesanan tercatat
                    </p>
                </div>

                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-label-sm text-on-surface-variant">Pesanan Berjalan</p>
                            <p class="font-headline-lg text-on-surface mt-1.5"><?= $active_orders ?></p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-tertiary-fixed/70 text-on-tertiary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">local_shipping</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-3 pt-3 border-t border-outline-variant/20">
                        Menunggu, diproses, atau dikirim
                    </p>
                </div>

                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-label-sm text-on-surface-variant">Pesanan Selesai</p>
                            <p class="font-headline-lg text-on-surface mt-1.5"><?= $completed_orders ?></p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-secondary-fixed/60 text-on-secondary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">task_alt</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-3 pt-3 border-t border-outline-variant/20">
                        Berstatus selesai diterima
                    </p>
                </div>

                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 shadow-sm flex flex-col justify-between">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-label-sm text-on-surface-variant">Nilai Transaksi Selesai</p>
                            <p class="font-headline-md text-primary mt-2 truncate" title="<?= $e(rupiah($completed_value)) ?>">
                                <?= $e(rupiah($completed_value)) ?>
                            </p>
                        </div>
                        <div class="w-11 h-11 rounded-xl bg-primary-container text-secondary-fixed flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[24px]">payments</span>
                        </div>
                    </div>
                    <p class="font-body-sm text-on-surface-variant mt-3 pt-3 border-t border-outline-variant/20">
                        Total pesanan berstatus selesai
                    </p>
                </div>
            </section>

            <!-- Form Pencarian & Filter Status (GET) -->
            <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-4 sm:p-5 shadow-sm">
                <form method="get" action="<?= BASE_URL ?>/admin/orders.php" class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-end">
                    <div class="md:col-span-6">
                        <label for="q" class="block font-label-sm font-semibold text-on-surface-variant mb-1.5">
                            Cari Kode Pesanan, Pembeli, atau Toko
                        </label>
                        <div class="relative">
                            <span class="material-symbols-outlined text-[18px] text-outline absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none">search</span>
                            <input type="text" id="q" name="q"
                                   value="<?= $e($q) ?>"
                                   placeholder="Contoh: ARK-..., nama pembeli, atau nama toko..."
                                   class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
                        </div>
                    </div>

                    <div class="md:col-span-4">
                        <label for="status" class="block font-label-sm font-semibold text-on-surface-variant mb-1.5">
                            Status Pesanan
                        </label>
                        <select id="status" name="status"
                                class="w-full px-3.5 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
                            <option value="" <?= $status_filter === '' ? 'selected' : '' ?>>Semua Status</option>
                            <?php foreach ($status_map as $key => $info): ?>
                                <option value="<?= $e($key) ?>" <?= ($status_filter === $key) ? 'selected' : '' ?>>
                                    <?= $e($info['label']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="md:col-span-2 flex items-center gap-2">
                        <button type="submit"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-primary text-on-primary hover:bg-secondary font-label-md font-semibold transition-colors cursor-pointer">
                            <span class="material-symbols-outlined text-[18px]">filter_list</span>
                            <span>Filter</span>
                        </button>
                        <?php if ($q !== '' || $status_filter !== ''): ?>
                            <a href="<?= BASE_URL ?>/admin/orders.php"
                               title="Reset filter"
                               class="p-2.5 rounded-xl border border-outline-variant/60 text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface transition-colors">
                                <span class="material-symbols-outlined text-[18px]">restart_alt</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <!-- Tabel Daftar Pesanan -->
            <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
                <div class="px-5 sm:px-6 py-4 border-b border-outline-variant/20 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <h2 class="font-headline-sm text-on-surface">Daftar Pesanan</h2>
                        <span class="px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant text-label-sm font-semibold">
                            <?= count($orders) ?> pesanan
                        </span>
                    </div>
                </div>

                <?php if (empty($orders)): ?>
                    <div class="px-6 py-12 text-center">
                        <div class="w-14 h-14 mx-auto rounded-2xl bg-surface-container flex items-center justify-center text-outline mb-3">
                            <span class="material-symbols-outlined text-[30px]">inbox</span>
                        </div>
                        <h3 class="font-headline-sm text-on-surface">Pesanan tidak ditemukan</h3>
                        <p class="font-body-sm text-on-surface-variant mt-1 max-w-md mx-auto">
                            <?= ($q !== '' || $status_filter !== '') ? 'Coba ubah kata kunci pencarian atau filter status pesanan.' : 'Belum ada transaksi pesanan yang tercatat di sistem.' ?>
                        </p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-surface-container-low border-b border-outline-variant/20 text-label-sm uppercase tracking-wider text-on-surface-variant">
                                    <th class="py-3.5 px-5 font-semibold">Kode &amp; Waktu Pesan</th>
                                    <th class="py-3.5 px-4 font-semibold">Pembeli &amp; Pengiriman</th>
                                    <th class="py-3.5 px-4 font-semibold">Toko Penjual</th>
                                    <th class="py-3.5 px-4 font-semibold">Item Dibeli</th>
                                    <th class="py-3.5 px-4 font-semibold">Total &amp; Pembayaran</th>
                                    <th class="py-3.5 px-5 font-semibold text-right">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-outline-variant/20 font-body-sm align-top">
                                <?php foreach ($orders as $o):
                                    $st = $status_map[$o['order_status']] ?? [
                                        'label' => $o['order_status'],
                                        'class' => 'bg-surface-container-high text-on-surface-variant',
                                    ];
                                    $order_items = $items_by_order[(int) $o['id']] ?? [];
                                ?>
                                    <tr class="hover:bg-surface-container-low/60 transition-colors">
                                        <td class="py-4 px-5 whitespace-nowrap">
                                            <p class="font-label-md font-bold text-primary">
                                                <?= $e($o['order_number']) ?>
                                            </p>
                                            <p class="text-label-sm text-on-surface-variant mt-0.5">
                                                <?= $e($format_waktu($o['created_at'])) ?>
                                            </p>
                                        </td>

                                        <td class="py-4 px-4">
                                            <div class="min-w-[200px] max-w-xs space-y-1">
                                                <p class="font-label-md font-semibold text-on-surface">
                                                    <?= $e($o['buyer_name']) ?>
                                                </p>
                                                <?php if (!empty($o['buyer_phone'])): ?>
                                                    <p class="text-label-sm text-on-surface-variant">
                                                        Telp akun: <?= $e($o['buyer_phone']) ?>
                                                    </p>
                                                <?php endif; ?>
                                                <p class="text-label-sm text-on-surface-variant whitespace-pre-line break-words">
                                                    <?= $e($o['shipping_address']) ?>
                                                </p>
                                            </div>
                                        </td>

                                        <td class="py-4 px-4 whitespace-nowrap">
                                            <p class="font-label-md font-semibold text-on-surface">
                                                <?= $e($o['store_name']) ?>
                                            </p>
                                        </td>

                                        <td class="py-4 px-4">
                                            <?php if (empty($order_items)): ?>
                                                <span class="text-label-sm text-outline">Tidak ada rincian item</span>
                                            <?php else: ?>
                                                <ul class="space-y-1.5 min-w-[210px]">
                                                    <?php foreach ($order_items as $it): ?>
                                                        <li class="text-body-sm">
                                                            <span class="font-medium text-on-surface"><?= $e($it['product_name']) ?></span>
                                                            <span class="text-label-sm text-on-surface-variant block">
                                                                <?= (int) $it['quantity'] ?> <?= $e($it['unit']) ?> &times; <?= $e(rupiah($it['price'])) ?>
                                                            </span>
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </td>

                                        <td class="py-4 px-4 whitespace-nowrap">
                                            <p class="font-label-md font-bold text-primary">
                                                <?= $e(rupiah($o['total_price'])) ?>
                                            </p>
                                            <p class="text-label-sm text-on-surface-variant mt-0.5">
                                                Pembayaran langsung dengan penjual
                                            </p>
                                        </td>

                                        <td class="py-4 px-5 text-right whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-label-sm font-semibold <?= $st['class'] ?>">
                                                <?= $e($st['label']) ?>
                                            </span>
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
