<?php
// ARKASLOKA - Verifikasi Toko Mitra Penjual (Admin Panel)
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/database.php';

require_role(['admin']);

// Helper escaping output HTML
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$allowed_statuses = ['', 'pending', 'verified', 'rejected'];

// Aksi POST: setujui atau tolak verifikasi toko
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $profile_id     = (int) ($_POST['profile_id'] ?? 0);
    $decision       = $_POST['decision'] ?? '';
    $current_status = $_POST['current_status'] ?? '';
    if (!in_array($current_status, $allowed_statuses, true)) {
        $current_status = '';
    }

    if ($profile_id <= 0 || !in_array($decision, ['verified', 'rejected'], true)) {
        $_SESSION['flash'] = [
            'type' => 'error',
            'msg'  => 'Permintaan verifikasi toko tidak valid.',
        ];
    } else {
        $stmt = $conn->prepare('SELECT id, store_name FROM seller_profiles WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $profile_id);
        $stmt->execute();
        $target = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$target) {
            $_SESSION['flash'] = [
                'type' => 'error',
                'msg'  => 'Profil toko tidak ditemukan atau penjual belum mengisi profil toko.',
            ];
        } else {
            $stmt = $conn->prepare('UPDATE seller_profiles SET verification_status = ? WHERE id = ?');
            $stmt->bind_param('si', $decision, $profile_id);
            $ok = $stmt->execute();
            $stmt->close();

            if ($ok) {
                $status_text = ($decision === 'verified') ? 'Terverifikasi' : 'Ditolak';
                $_SESSION['flash'] = [
                    'type' => 'success',
                    'msg'  => 'Status verifikasi toko "' . $target['store_name'] . '" berhasil diubah menjadi ' . $status_text . '.',
                ];
            } else {
                $_SESSION['flash'] = [
                    'type' => 'error',
                    'msg'  => 'Gagal memperbarui status verifikasi toko. Silakan coba lagi.',
                ];
            }
        }
    }

    $qs = $current_status !== '' ? '?status=' . urlencode($current_status) : '';
    header('Location: ' . BASE_URL . '/admin/sellers.php' . $qs);
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Filter status dari query string
$status_filter = $_GET['status'] ?? '';
if (!in_array($status_filter, $allowed_statuses, true)) {
    $status_filter = '';
}

// Hitung jumlah tiap status untuk tab filter dan badge sidebar
$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS total_sellers,
        COALESCE(SUM(CASE WHEN sp.verification_status = 'pending' THEN 1 ELSE 0 END), 0) AS count_pending,
        COALESCE(SUM(CASE WHEN sp.verification_status = 'verified' THEN 1 ELSE 0 END), 0) AS count_verified,
        COALESCE(SUM(CASE WHEN sp.verification_status = 'rejected' THEN 1 ELSE 0 END), 0) AS count_rejected
     FROM users u
     LEFT JOIN seller_profiles sp ON sp.user_id = u.id
     WHERE u.role = 'seller'"
);
$stmt->execute();
$counts = $stmt->get_result()->fetch_assoc();
$stmt->close();

$total_sellers   = (int) ($counts['total_sellers'] ?? 0);
$pending_sellers = (int) ($counts['count_pending'] ?? 0);
$verified_count  = (int) ($counts['count_verified'] ?? 0);
$rejected_count  = (int) ($counts['count_rejected'] ?? 0);

// Ambil daftar mitra penjual (LEFT JOIN users -> seller_profiles)
$sql = "SELECT
            u.id AS user_id,
            u.name AS owner_name,
            u.email,
            u.phone AS user_phone,
            u.created_at AS user_created_at,
            sp.id AS profile_id,
            sp.store_name,
            sp.description,
            sp.address,
            sp.city,
            sp.province,
            sp.phone AS store_phone,
            sp.verification_status,
            (SELECT COUNT(*) FROM products p WHERE p.seller_id = u.id) AS product_count
        FROM users u
        LEFT JOIN seller_profiles sp ON sp.user_id = u.id
        WHERE u.role = 'seller'";

if ($status_filter !== '') {
    $sql .= ' AND sp.verification_status = ?';
}
$sql .= " ORDER BY (sp.verification_status = 'pending') DESC, (sp.id IS NULL) ASC, u.created_at DESC";

$stmt = $conn->prepare($sql);
if ($status_filter !== '') {
    $stmt->bind_param('s', $status_filter);
}
$stmt->execute();
$sellers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$filter_tabs = [
    ''         => ['label' => 'Semua',               'count' => $total_sellers],
    'pending'  => ['label' => 'Menunggu Verifikasi', 'count' => $pending_sellers],
    'verified' => ['label' => 'Terverifikasi',       'count' => $verified_count],
    'rejected' => ['label' => 'Ditolak',             'count' => $rejected_count],
];

$admin_name = $_SESSION['name'] ?? 'Administrator';

$page_title = 'Verifikasi Toko';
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
                   class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl bg-secondary text-on-secondary font-label-md font-semibold shadow-sm transition-colors">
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
                    <div class="text-label-sm text-secondary-fixed truncate">Verifikasi Toko</div>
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
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <p class="text-label-sm uppercase tracking-wider font-semibold text-secondary">
                        ARKASLOKA - Admin Panel
                    </p>
                    <h1 class="font-headline-lg text-on-surface mt-0.5">
                        Verifikasi Toko
                    </h1>
                    <p class="font-body-sm text-on-surface-variant mt-1">
                        Kelola persetujuan verifikasi seluruh mitra penjual yang terdaftar di ARKASLOKA.
                    </p>
                </div>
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

            <!-- Tab Filter Status -->
            <div class="flex items-center gap-2.5 overflow-x-auto pb-1">
                <?php foreach ($filter_tabs as $key => $tab):
                    $active = ($status_filter === $key);
                    $href   = BASE_URL . '/admin/sellers.php' . ($key !== '' ? '?status=' . urlencode($key) : '');
                ?>
                    <a href="<?= $href ?>"
                       class="inline-flex items-center gap-2 px-4 py-2 rounded-full text-label-md font-semibold whitespace-nowrap transition-colors <?= $active ? 'bg-primary text-on-primary shadow-sm' : 'bg-surface-container-lowest border border-outline-variant/40 text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface' ?>">
                        <span><?= $e($tab['label']) ?></span>
                        <span class="px-2 py-0.5 rounded-full text-label-sm font-bold <?= $active ? 'bg-primary-fixed/20 text-primary-fixed' : 'bg-surface-container text-on-surface-variant' ?>">
                            <?= $tab['count'] ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Daftar Mitra Penjual -->
            <?php if (empty($sellers)): ?>
                <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 px-6 py-12 text-center shadow-sm">
                    <div class="w-14 h-14 mx-auto rounded-2xl bg-surface-container flex items-center justify-center text-outline mb-3">
                        <span class="material-symbols-outlined text-[30px]">storefront</span>
                    </div>
                    <h2 class="font-headline-sm text-on-surface">Tidak ada data mitra penjual</h2>
                    <p class="font-body-sm text-on-surface-variant mt-1 max-w-md mx-auto">
                        <?= $status_filter !== '' ? 'Belum ada toko dengan status verifikasi yang dipilih.' : 'Belum ada akun penjual yang terdaftar di sistem.' ?>
                    </p>
                </div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($sellers as $s):
                        $has_profile = !empty($s['profile_id']);
                        $ver_status  = $s['verification_status'] ?? '';

                        if (!$has_profile) {
                            $badge = [
                                'label' => 'Belum Mengisi Profil',
                                'class' => 'bg-surface-container-high text-on-surface-variant',
                                'icon'  => 'person_alert',
                            ];
                        } else {
                            $badge = match ($ver_status) {
                                'verified' => [
                                    'label' => 'Terverifikasi',
                                    'class' => 'bg-secondary-fixed/80 text-on-secondary-fixed',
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
                        }

                        $store_title = ($has_profile && trim((string) $s['store_name']) !== '')
                            ? $s['store_name']
                            : 'Belum Mengisi Profil';

                        $phone_display = trim((string) ($s['store_phone'] ?? '')) !== ''
                            ? $s['store_phone']
                            : ($s['user_phone'] ?? '');

                        $lokasi_parts = array_filter([
                            trim((string) ($s['city'] ?? '')),
                            trim((string) ($s['province'] ?? '')),
                        ], static fn(string $v): bool => $v !== '');
                        $lokasi_display = implode(', ', $lokasi_parts);
                    ?>
                        <article class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 sm:p-6 shadow-sm space-y-4">
                            <!-- Header Kartu Toko -->
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-4 border-b border-outline-variant/20">
                                <div class="flex items-start gap-3.5 min-w-0">
                                    <div class="w-11 h-11 rounded-xl <?= $has_profile ? 'bg-primary-fixed/50 text-primary' : 'bg-surface-container text-outline' ?> flex items-center justify-center shrink-0">
                                        <span class="material-symbols-outlined text-[24px]">storefront</span>
                                    </div>
                                    <div class="min-w-0">
                                        <h2 class="font-headline-sm text-on-surface break-words">
                                            <?= $e($store_title) ?>
                                        </h2>
                                        <p class="font-body-sm text-on-surface-variant mt-0.5 break-all">
                                            Pemilik: <span class="font-semibold text-on-surface"><?= $e($s['owner_name']) ?></span>
                                            &bull; <?= $e($s['email']) ?>
                                        </p>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-surface-container text-on-surface-variant text-label-sm font-semibold">
                                        <span class="material-symbols-outlined text-[15px]">inventory_2</span>
                                        <span><?= (int) $s['product_count'] ?> produk</span>
                                    </span>
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-label-sm font-semibold <?= $badge['class'] ?>">
                                        <span class="material-symbols-outlined text-[15px]"><?= $e($badge['icon']) ?></span>
                                        <span><?= $e($badge['label']) ?></span>
                                    </span>
                                </div>
                            </div>

                            <!-- Detail Informasi Toko -->
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 font-body-sm">
                                <div>
                                    <p class="font-label-sm text-on-surface-variant">Nomor Telepon</p>
                                    <p class="font-medium text-on-surface mt-0.5">
                                        <?= $phone_display !== '' ? $e($phone_display) : '-' ?>
                                    </p>
                                </div>

                                <div>
                                    <p class="font-label-sm text-on-surface-variant">Kota / Provinsi</p>
                                    <p class="font-medium text-on-surface mt-0.5">
                                        <?= $lokasi_display !== '' ? $e($lokasi_display) : '-' ?>
                                    </p>
                                </div>

                                <div>
                                    <p class="font-label-sm text-on-surface-variant">Alamat Lokasi / Gudang</p>
                                    <p class="font-medium text-on-surface mt-0.5 break-words">
                                        <?= trim((string) ($s['address'] ?? '')) !== '' ? $e($s['address']) : '-' ?>
                                    </p>
                                </div>
                            </div>

                            <div class="rounded-xl bg-surface-container-low px-4 py-3 font-body-sm">
                                <p class="font-label-sm text-on-surface-variant mb-1">Deskripsi Toko</p>
                                <p class="text-on-surface leading-relaxed">
                                    <?= trim((string) ($s['description'] ?? '')) !== '' ? nl2br($e($s['description'])) : 'Belum ada deskripsi toko.' ?>
                                </p>
                            </div>

                            <!-- Aksi Verifikasi -->
                            <div class="pt-2 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <?php if ($has_profile): ?>
                                    <p class="font-label-sm text-on-surface-variant">
                                        Tentukan status verifikasi toko mitra ini.
                                    </p>
                                    <form method="post" action="<?= BASE_URL ?>/admin/sellers.php" class="flex flex-wrap items-center gap-2.5">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="profile_id" value="<?= (int) $s['profile_id'] ?>">
                                        <input type="hidden" name="current_status" value="<?= $e($status_filter) ?>">

                                        <?php if ($ver_status !== 'verified'): ?>
                                            <button type="submit" name="decision" value="verified"
                                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-primary text-on-primary hover:bg-secondary text-label-sm font-semibold shadow-sm transition-colors cursor-pointer">
                                                <span class="material-symbols-outlined text-[16px]">verified</span>
                                                <span>Setujui (Verifikasi)</span>
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($ver_status !== 'rejected'): ?>
                                            <button type="submit" name="decision" value="rejected"
                                                    onclick="return confirm('Tolak verifikasi toko ini?');"
                                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-error/50 text-error hover:bg-error hover:text-on-error hover:border-error text-label-sm font-semibold transition-colors cursor-pointer">
                                                <span class="material-symbols-outlined text-[16px]">cancel</span>
                                                <span>Tolak</span>
                                            </button>
                                        <?php endif; ?>
                                    </form>
                                <?php else: ?>
                                    <p class="font-label-sm text-on-surface-variant">
                                        Penjual ini belum mengisi profil toko di halaman Profil Toko sehingga belum dapat diverifikasi.
                                    </p>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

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
