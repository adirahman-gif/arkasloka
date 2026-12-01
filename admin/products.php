<?php
// ARKASLOKA - Moderasi Produk (Admin Panel)
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/database.php';

require_role(['admin']);

// Helper escaping output HTML
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$allowed_statuses = ['', 'available', 'out_of_stock', 'inactive'];

// Aksi POST: nonaktifkan atau aktifkan kembali produk
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $product_id  = (int) ($_POST['product_id'] ?? 0);
    $action      = $_POST['action'] ?? '';
    $return_q    = trim((string) ($_POST['return_q'] ?? ''));
    $return_cat  = (int) ($_POST['return_category_id'] ?? 0);
    $return_stat = $_POST['return_status'] ?? '';
    if (!in_array($return_stat, $allowed_statuses, true)) {
        $return_stat = '';
    }

    if ($product_id <= 0 || !in_array($action, ['deactivate', 'activate'], true)) {
        $_SESSION['flash'] = [
            'type' => 'error',
            'msg'  => 'Permintaan moderasi produk tidak valid.',
        ];
    } else {
        $stmt = $conn->prepare('SELECT id, product_name, stock, availability_status FROM products WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $product_id);
        $stmt->execute();
        $target = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$target) {
            $_SESSION['flash'] = [
                'type' => 'error',
                'msg'  => 'Produk tidak ditemukan.',
            ];
        } else {
            if ($action === 'deactivate') {
                $new_status = 'inactive';
            } else {
                $new_status = ((int) $target['stock'] > 0) ? 'available' : 'out_of_stock';
            }

            $stmt = $conn->prepare('UPDATE products SET availability_status = ? WHERE id = ?');
            $stmt->bind_param('si', $new_status, $product_id);
            $ok = $stmt->execute();
            $stmt->close();

            if ($ok) {
                $msg_status = match ($new_status) {
                    'inactive'     => 'dinonaktifkan dari katalog',
                    'out_of_stock' => 'diaktifkan kembali (status Stok habis karena stok 0)',
                    default        => 'diaktifkan kembali dan tayang di katalog',
                };
                $_SESSION['flash'] = [
                    'type' => 'success',
                    'msg'  => 'Produk "' . $target['product_name'] . '" berhasil ' . $msg_status . '.',
                ];
            } else {
                $_SESSION['flash'] = [
                    'type' => 'error',
                    'msg'  => 'Gagal memperbarui status produk. Silakan coba lagi.',
                ];
            }
        }
    }

    $qs_params = [];
    if ($return_q !== '') {
        $qs_params['q'] = $return_q;
    }
    if ($return_cat > 0) {
        $qs_params['category_id'] = $return_cat;
    }
    if ($return_stat !== '') {
        $qs_params['status'] = $return_stat;
    }
    $qs = $qs_params ? '?' . http_build_query($qs_params) : '';

    header('Location: ' . BASE_URL . '/admin/products.php' . $qs);
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Parameter filter & pencarian GET
$q             = trim((string) ($_GET['q'] ?? ''));
$category_id   = (int) ($_GET['category_id'] ?? 0);
$status_filter = $_GET['status'] ?? '';
if (!in_array($status_filter, $allowed_statuses, true)) {
    $status_filter = '';
}

// Ambil daftar kategori untuk dropdown filter
$stmt = $conn->prepare('SELECT id, category_name FROM categories ORDER BY id');
$stmt->execute();
$categories = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Hitung toko menunggu verifikasi untuk badge sidebar
$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM seller_profiles WHERE verification_status = 'pending'");
$stmt->execute();
$pending_sellers = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

// Ambil daftar produk sesuai filter & pencarian
$sql = "SELECT p.id, p.slug, p.product_name, p.price, p.stock, p.unit, p.image, p.availability_status,
               c.category_name,
               COALESCE(sp.store_name, u.name) AS store_name,
               sp.city
        FROM products p
        JOIN categories c ON c.id = p.category_id
        JOIN users u ON u.id = p.seller_id
        LEFT JOIN seller_profiles sp ON sp.user_id = p.seller_id
        WHERE 1=1";
$types  = '';
$params = [];

if ($q !== '') {
    $sql .= ' AND (p.product_name LIKE ? OR COALESCE(sp.store_name, u.name) LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
if ($category_id > 0) {
    $sql .= ' AND p.category_id = ?';
    $types .= 'i';
    $params[] = $category_id;
}
if ($status_filter !== '') {
    $sql .= ' AND p.availability_status = ?';
    $types .= 's';
    $params[] = $status_filter;
}

$sql .= ' ORDER BY p.created_at DESC';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Mapping status produk
$status_map = [
    'available'    => ['label' => 'Tayang',     'class' => 'bg-secondary-fixed/80 text-on-secondary-fixed'],
    'out_of_stock' => ['label' => 'Stok habis', 'class' => 'bg-tertiary-fixed text-on-tertiary-fixed'],
    'inactive'     => ['label' => 'Nonaktif',   'class' => 'bg-surface-container-high text-on-surface-variant'],
];

$admin_name = $_SESSION['name'] ?? 'Administrator';

$page_title = 'Moderasi Produk';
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
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-secondary text-on-secondary font-label-md font-semibold shadow-sm transition-colors">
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
                    <div class="text-label-sm text-secondary-fixed truncate">Moderasi Produk</div>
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
                    Moderasi Produk
                </h1>
                <p class="font-body-sm text-on-surface-variant mt-1">
                    Pantau seluruh produk dari mitra penjual, filter berdasarkan kategori atau status, dan kelola penayangannya di katalog.
                </p>
            </div>

            <!-- Flash Message -->
            <?php if ($flash): ?>
                <div class="rounded-2xl px-4 py-3.5 border flex items-start gap-3 <?= $flash['type'] === 'success' ? 'bg-secondary-fixed/40 border-secondary/30 text-on-secondary-fixed' : 'bg-error-container border-error/30 text-on-error-container' ?>">
                    <span class="material-symbols-outlined text-[20px] shrink-0 mt-0.5">
                        <?= $flash['type'] === 'success' ? 'check_circle' : 'error' ?>
                    </span>
                    <span class="font-body-sm font-medium"><?= $e($flash['msg']) ?></span>
                </div>
            <?php endif; ?>

            <!-- Form Pencarian & Filter (GET) -->
            <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-4 sm:p-5 shadow-sm">
                <form method="get" action="<?= BASE_URL ?>/admin/products.php" class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-end">
                    <div class="md:col-span-5">
                        <label for="q" class="block font-label-sm font-semibold text-on-surface-variant mb-1.5">
                            Cari Produk atau Toko
                        </label>
                        <div class="relative">
                            <span class="material-symbols-outlined text-[18px] text-outline absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none">search</span>
                            <input type="text" id="q" name="q"
                                   value="<?= $e($q) ?>"
                                   placeholder="Nama produk atau nama toko..."
                                   class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
                        </div>
                    </div>

                    <div class="md:col-span-3">
                        <label for="category_id" class="block font-label-sm font-semibold text-on-surface-variant mb-1.5">
                            Kategori
                        </label>
                        <select id="category_id" name="category_id"
                                class="w-full px-3.5 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
                            <option value="0">Semua Kategori</option>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= ($category_id === (int) $c['id']) ? 'selected' : '' ?>>
                                    <?= $e($c['category_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label for="status" class="block font-label-sm font-semibold text-on-surface-variant mb-1.5">
                            Status
                        </label>
                        <select id="status" name="status"
                                class="w-full px-3.5 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
                            <option value="" <?= $status_filter === '' ? 'selected' : '' ?>>Semua Status</option>
                            <option value="available" <?= $status_filter === 'available' ? 'selected' : '' ?>>Tayang</option>
                            <option value="out_of_stock" <?= $status_filter === 'out_of_stock' ? 'selected' : '' ?>>Stok habis</option>
                            <option value="inactive" <?= $status_filter === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>

                    <div class="md:col-span-2 flex items-center gap-2">
                        <button type="submit"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-primary text-on-primary hover:bg-secondary font-label-md font-semibold transition-colors cursor-pointer">
                            <span class="material-symbols-outlined text-[18px]">filter_list</span>
                            <span>Filter</span>
                        </button>
                        <?php if ($q !== '' || $category_id > 0 || $status_filter !== ''): ?>
                            <a href="<?= BASE_URL ?>/admin/products.php"
                               title="Reset filter"
                               class="p-2.5 rounded-xl border border-outline-variant/60 text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface transition-colors">
                                <span class="material-symbols-outlined text-[18px]">restart_alt</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <!-- Tabel Seluruh Produk -->
            <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
                <div class="px-5 sm:px-6 py-4 border-b border-outline-variant/20 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <h2 class="font-headline-sm text-on-surface">Daftar Produk</h2>
                        <span class="px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant text-label-sm font-semibold">
                            <?= count($products) ?> produk
                        </span>
                    </div>
                </div>

                <?php if (empty($products)): ?>
                    <div class="px-6 py-12 text-center">
                        <div class="w-14 h-14 mx-auto rounded-2xl bg-surface-container flex items-center justify-center text-outline mb-3">
                            <span class="material-symbols-outlined text-[30px]">search_off</span>
                        </div>
                        <h3 class="font-headline-sm text-on-surface">Produk tidak ditemukan</h3>
                        <p class="font-body-sm text-on-surface-variant mt-1 max-w-md mx-auto">
                            <?= ($q !== '' || $category_id > 0 || $status_filter !== '') ? 'Coba ubah kata kunci pencarian atau filter kategori/status.' : 'Belum ada produk yang terdaftar di sistem.' ?>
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
                                    $is_inactive = ($p['availability_status'] === 'inactive');
                                    $stok        = (int) $p['stock'];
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
                                                    <a href="<?= BASE_URL ?>/product-detail.php?slug=<?= urlencode($p['slug']) ?>"
                                                       target="_blank" rel="noopener"
                                                       class="inline-flex items-center gap-1 text-label-sm text-primary hover:underline mt-0.5">
                                                        <span>Lihat di katalog</span>
                                                        <span class="material-symbols-outlined text-[14px]">open_in_new</span>
                                                    </a>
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
                                            <span class="font-semibold text-on-surface"><?= $stok ?></span>
                                            <span class="text-on-surface-variant text-label-sm"><?= $e($p['unit']) ?></span>
                                        </td>
                                        <td class="py-3.5 px-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-label-sm font-semibold <?= $st['class'] ?>">
                                                <?= $e($st['label']) ?>
                                            </span>
                                        </td>
                                        <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                            <form method="post" action="<?= BASE_URL ?>/admin/products.php" class="inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                                                <input type="hidden" name="return_q" value="<?= $e($q) ?>">
                                                <input type="hidden" name="return_category_id" value="<?= (int) $category_id ?>">
                                                <input type="hidden" name="return_status" value="<?= $e($status_filter) ?>">

                                                <?php if ($is_inactive): ?>
                                                    <button type="submit" name="action" value="activate"
                                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-secondary/50 text-secondary hover:bg-secondary hover:text-on-secondary text-label-sm font-semibold transition-colors cursor-pointer">
                                                        <span class="material-symbols-outlined text-[16px]">visibility</span>
                                                        <span>Aktifkan Kembali</span>
                                                    </button>
                                                <?php else: ?>
                                                    <button type="submit" name="action" value="deactivate"
                                                            onclick="return confirm('Nonaktifkan produk ini dari katalog?');"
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
