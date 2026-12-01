<?php
// ARKASLOKA - Data Pengguna (Admin Panel)
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/database.php';

require_role(['admin']);

// Helper escaping output HTML
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// Helper format tanggal dalam bahasa Indonesia
$format_tanggal = static function (?string $datetime): string {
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

// Parameter pencarian & filter role (GET)
$q           = trim((string) ($_GET['q'] ?? ''));
$role_filter = $_GET['role'] ?? '';
if (!in_array($role_filter, ['', 'buyer', 'seller', 'admin'], true)) {
    $role_filter = '';
}

// Hitung ringkasan jumlah pengguna per role
$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total_users,
        COALESCE(SUM(CASE WHEN role = 'buyer' THEN 1 ELSE 0 END), 0) AS count_buyer,
        COALESCE(SUM(CASE WHEN role = 'seller' THEN 1 ELSE 0 END), 0) AS count_seller,
        COALESCE(SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END), 0) AS count_admin
     FROM users"
);
$stmt->execute();
$role_counts = $stmt->get_result()->fetch_assoc();
$stmt->close();

$total_users  = (int) ($role_counts['total_users'] ?? 0);
$count_buyer  = (int) ($role_counts['count_buyer'] ?? 0);
$count_seller = (int) ($role_counts['count_seller'] ?? 0);
$count_admin  = (int) ($role_counts['count_admin'] ?? 0);

// Hitung toko menunggu verifikasi untuk badge sidebar
$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM seller_profiles WHERE verification_status = 'pending'");
$stmt->execute();
$pending_sellers = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

// Ambil daftar pengguna (tanpa kolom password) dengan LEFT JOIN seller_profiles
$sql = "SELECT u.id, u.name, u.email, u.phone AS user_phone, u.role, u.created_at,
               sp.id AS profile_id, sp.store_name, sp.phone AS store_phone, sp.verification_status
        FROM users u
        LEFT JOIN seller_profiles sp ON sp.user_id = u.id
        WHERE 1=1";
$types  = '';
$params = [];

if ($q !== '') {
    $sql .= ' AND (u.name LIKE ? OR u.email LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
if ($role_filter !== '') {
    $sql .= ' AND u.role = ?';
    $types .= 's';
    $params[] = $role_filter;
}

$sql .= ' ORDER BY u.created_at DESC, u.id DESC';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Mapping label badge role
$role_map = [
    'buyer'  => ['label' => 'Pembeli',       'class' => 'bg-primary-fixed/60 text-on-primary-fixed'],
    'seller' => ['label' => 'Penjual',       'class' => 'bg-secondary-fixed/80 text-on-secondary-fixed'],
    'admin'  => ['label' => 'Administrator', 'class' => 'bg-tertiary-fixed text-on-tertiary-fixed'],
];

// Mapping status verifikasi toko
$ver_map = [
    'verified' => ['label' => 'Terverifikasi',       'class' => 'bg-secondary-fixed/80 text-on-secondary-fixed'],
    'rejected' => ['label' => 'Ditolak',             'class' => 'bg-error-container text-on-error-container'],
    'pending'  => ['label' => 'Menunggu Verifikasi', 'class' => 'bg-tertiary-fixed text-on-tertiary-fixed'],
];

$admin_name = $_SESSION['name'] ?? 'Administrator';
$current_id = (int) ($_SESSION['user_id'] ?? 0);

$page_title = 'Data Pengguna';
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
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-secondary text-on-secondary font-label-md font-semibold shadow-sm transition-colors">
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
                    <div class="text-label-sm text-secondary-fixed truncate">Data Pengguna</div>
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
                    Data Pengguna
                </h1>
                <p class="font-body-sm text-on-surface-variant mt-1">
                    Pantau akun pembeli, mitra penjual beserta status profil tokonya, serta administrator sistem.
                </p>
            </div>

            <!-- Ringkasan Jumlah Pengguna per Role -->
            <section aria-label="Ringkasan Jumlah Pengguna" class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-4 sm:p-5 shadow-sm flex items-center justify-between gap-3">
                    <div>
                        <p class="font-label-sm text-on-surface-variant">Total Pengguna</p>
                        <p class="font-headline-md sm:font-headline-lg text-on-surface mt-1"><?= $total_users ?></p>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-primary-container text-secondary-fixed flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-[22px]">group</span>
                    </div>
                </div>

                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-4 sm:p-5 shadow-sm flex items-center justify-between gap-3">
                    <div>
                        <p class="font-label-sm text-on-surface-variant">Pembeli</p>
                        <p class="font-headline-md sm:font-headline-lg text-on-surface mt-1"><?= $count_buyer ?></p>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-primary-fixed/60 text-on-primary-fixed flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-[22px]">person</span>
                    </div>
                </div>

                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-4 sm:p-5 shadow-sm flex items-center justify-between gap-3">
                    <div>
                        <p class="font-label-sm text-on-surface-variant">Penjual</p>
                        <p class="font-headline-md sm:font-headline-lg text-on-surface mt-1"><?= $count_seller ?></p>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-secondary-fixed/70 text-on-secondary-fixed flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-[22px]">storefront</span>
                    </div>
                </div>

                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-4 sm:p-5 shadow-sm flex items-center justify-between gap-3">
                    <div>
                        <p class="font-label-sm text-on-surface-variant">Admin</p>
                        <p class="font-headline-md sm:font-headline-lg text-on-surface mt-1"><?= $count_admin ?></p>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-tertiary-fixed/80 text-on-tertiary-fixed flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-[22px]">shield_person</span>
                    </div>
                </div>
            </section>

            <!-- Form Pencarian & Filter Role (GET) -->
            <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-4 sm:p-5 shadow-sm">
                <form method="get" action="<?= BASE_URL ?>/admin/users.php" class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-end">
                    <div class="md:col-span-6">
                        <label for="q" class="block font-label-sm font-semibold text-on-surface-variant mb-1.5">
                            Cari Nama atau Email Pengguna
                        </label>
                        <div class="relative">
                            <span class="material-symbols-outlined text-[18px] text-outline absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none">search</span>
                            <input type="text" id="q" name="q"
                                   value="<?= $e($q) ?>"
                                   placeholder="Nama lengkap atau alamat email..."
                                   class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
                        </div>
                    </div>

                    <div class="md:col-span-4">
                        <label for="role" class="block font-label-sm font-semibold text-on-surface-variant mb-1.5">
                            Filter Role
                        </label>
                        <select id="role" name="role"
                                class="w-full px-3.5 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
                            <option value="" <?= $role_filter === '' ? 'selected' : '' ?>>Semua Role</option>
                            <option value="buyer" <?= $role_filter === 'buyer' ? 'selected' : '' ?>>Pembeli</option>
                            <option value="seller" <?= $role_filter === 'seller' ? 'selected' : '' ?>>Penjual</option>
                            <option value="admin" <?= $role_filter === 'admin' ? 'selected' : '' ?>>Administrator</option>
                        </select>
                    </div>

                    <div class="md:col-span-2 flex items-center gap-2">
                        <button type="submit"
                                class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-primary text-on-primary hover:bg-secondary font-label-md font-semibold transition-colors cursor-pointer">
                            <span class="material-symbols-outlined text-[18px]">filter_list</span>
                            <span>Filter</span>
                        </button>
                        <?php if ($q !== '' || $role_filter !== ''): ?>
                            <a href="<?= BASE_URL ?>/admin/users.php"
                               title="Reset filter"
                               class="p-2.5 rounded-xl border border-outline-variant/60 text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface transition-colors">
                                <span class="material-symbols-outlined text-[18px]">restart_alt</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <!-- Tabel Daftar Pengguna -->
            <section class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
                <div class="px-5 sm:px-6 py-4 border-b border-outline-variant/20 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <h2 class="font-headline-sm text-on-surface">Daftar Pengguna</h2>
                        <span class="px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant text-label-sm font-semibold">
                            <?= count($users) ?> pengguna
                        </span>
                    </div>
                </div>

                <?php if (empty($users)): ?>
                    <div class="px-6 py-12 text-center">
                        <div class="w-14 h-14 mx-auto rounded-2xl bg-surface-container flex items-center justify-center text-outline mb-3">
                            <span class="material-symbols-outlined text-[30px]">person_search</span>
                        </div>
                        <h3 class="font-headline-sm text-on-surface">Pengguna tidak ditemukan</h3>
                        <p class="font-body-sm text-on-surface-variant mt-1 max-w-md mx-auto">
                            <?= ($q !== '' || $role_filter !== '') ? 'Coba ubah kata kunci pencarian atau filter role.' : 'Belum ada akun pengguna terdaftar di sistem.' ?>
                        </p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-surface-container-low border-b border-outline-variant/20 text-label-sm uppercase tracking-wider text-on-surface-variant">
                                    <th class="py-3.5 px-5 font-semibold">ID &amp; Nama Lengkap</th>
                                    <th class="py-3.5 px-4 font-semibold">Email &amp; Telepon</th>
                                    <th class="py-3.5 px-4 font-semibold">Role</th>
                                    <th class="py-3.5 px-4 font-semibold">Info Toko (Penjual)</th>
                                    <th class="py-3.5 px-5 font-semibold whitespace-nowrap">Tanggal Bergabung</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-outline-variant/20 font-body-sm">
                                <?php foreach ($users as $u):
                                    $rm = $role_map[$u['role']] ?? [
                                        'label' => $u['role'],
                                        'class' => 'bg-surface-container-high text-on-surface-variant',
                                    ];
                                    $phone_display = trim((string) ($u['user_phone'] ?? '')) !== ''
                                        ? $u['user_phone']
                                        : ($u['store_phone'] ?? '');
                                    $is_seller   = ($u['role'] === 'seller');
                                    $has_profile = !empty($u['profile_id']);
                                ?>
                                    <tr class="hover:bg-surface-container-low/60 transition-colors">
                                        <td class="py-3.5 px-5">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="text-label-sm font-semibold text-outline">#<?= (int) $u['id'] ?></span>
                                                <span class="font-label-md font-semibold text-on-surface">
                                                    <?= $e($u['name']) ?>
                                                </span>
                                                <?php if ((int) $u['id'] === $current_id): ?>
                                                    <span class="px-2 py-0.5 rounded-full bg-surface-container text-on-surface-variant text-label-sm font-medium">
                                                        Akun Anda
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="py-3.5 px-4">
                                            <p class="text-on-surface break-all"><?= $e($u['email']) ?></p>
                                            <p class="text-label-sm text-on-surface-variant mt-0.5">
                                                Telp: <?= trim((string) $phone_display) !== '' ? $e($phone_display) : '-' ?>
                                            </p>
                                        </td>
                                        <td class="py-3.5 px-4 whitespace-nowrap">
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-label-sm font-semibold <?= $rm['class'] ?>">
                                                <?= $e($rm['label']) ?>
                                            </span>
                                        </td>
                                        <td class="py-3.5 px-4">
                                            <?php if ($is_seller): ?>
                                                <?php if ($has_profile):
                                                    $vm = $ver_map[$u['verification_status'] ?? 'pending'] ?? $ver_map['pending'];
                                                ?>
                                                    <div class="space-y-1">
                                                        <p class="font-label-md font-semibold text-on-surface">
                                                            <?= $e($u['store_name']) ?>
                                                        </p>
                                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-label-sm font-semibold <?= $vm['class'] ?>">
                                                            <?= $e($vm['label']) ?>
                                                        </span>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-label-sm font-medium bg-surface-container-high text-on-surface-variant">
                                                        Belum isi profil toko
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-outline">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3.5 px-5 text-on-surface-variant whitespace-nowrap">
                                            <?= $e($format_tanggal($u['created_at'])) ?>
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
