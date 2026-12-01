<?php
// ARKASLOKA - Kelola Kategori (Admin Panel)
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/database.php';

require_role(['admin']);

// Helper escaping output HTML
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// Helper membuat slug kategori unik (mengecek tabel categories)
$generate_unique_slug = static function (mysqli $conn, string $name, int $exclude_id = 0): string {
    $base = make_slug($name);
    if ($base === '') {
        $base = 'kategori';
    }
    $base   = substr($base, 0, 110);
    $slug   = $base;
    $suffix = 2;

    while (true) {
        if ($exclude_id > 0) {
            $stmt = $conn->prepare('SELECT id FROM categories WHERE slug = ? AND id != ? LIMIT 1');
            $stmt->bind_param('si', $slug, $exclude_id);
        } else {
            $stmt = $conn->prepare('SELECT id FROM categories WHERE slug = ? LIMIT 1');
            $stmt->bind_param('s', $slug);
        }
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$exists) {
            return $slug;
        }
        $slug = $base . '-' . $suffix;
        $suffix++;
    }
};

// Proses form POST: tambah, edit, atau ubah status kategori
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $category_name = trim((string) ($_POST['category_name'] ?? ''));
        $description   = trim((string) ($_POST['description'] ?? ''));

        if ($category_name === '') {
            $_SESSION['flash']   = ['type' => 'error', 'msg' => 'Nama kategori wajib diisi.'];
            $_SESSION['old_cat'] = ['category_name' => $category_name, 'description' => $description];
        } elseif (mb_strlen($category_name) > 100) {
            $_SESSION['flash']   = ['type' => 'error', 'msg' => 'Nama kategori maksimal 100 karakter.'];
            $_SESSION['old_cat'] = ['category_name' => $category_name, 'description' => $description];
        } else {
            // Cek duplikat nama kategori
            $stmt = $conn->prepare('SELECT id FROM categories WHERE LOWER(category_name) = LOWER(?) LIMIT 1');
            $stmt->bind_param('s', $category_name);
            $stmt->execute();
            $duplicate = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($duplicate) {
                $_SESSION['flash']   = ['type' => 'error', 'msg' => 'Kategori "' . $category_name . '" sudah terdaftar.'];
                $_SESSION['old_cat'] = ['category_name' => $category_name, 'description' => $description];
            } else {
                $slug   = $generate_unique_slug($conn, $category_name);
                $status = 'active';
                $desc   = ($description !== '') ? $description : null;

                $stmt = $conn->prepare(
                    'INSERT INTO categories (category_name, slug, description, status) VALUES (?, ?, ?, ?)'
                );
                $stmt->bind_param('ssss', $category_name, $slug, $desc, $status);
                $ok = $stmt->execute();
                $stmt->close();

                if ($ok) {
                    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Kategori "' . $category_name . '" berhasil ditambahkan.'];
                } else {
                    $_SESSION['flash']   = ['type' => 'error', 'msg' => 'Gagal menyimpan kategori baru.'];
                    $_SESSION['old_cat'] = ['category_name' => $category_name, 'description' => $description];
                }
            }
        }
    } elseif ($action === 'edit') {
        $cat_id        = (int) ($_POST['category_id'] ?? 0);
        $category_name = trim((string) ($_POST['category_name'] ?? ''));
        $description   = trim((string) ($_POST['description'] ?? ''));

        if ($cat_id <= 0 || $category_name === '') {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Nama kategori wajib diisi.'];
        } elseif (mb_strlen($category_name) > 100) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Nama kategori maksimal 100 karakter.'];
        } else {
            $stmt = $conn->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $cat_id);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$exists) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Kategori tidak ditemukan.'];
            } else {
                $stmt = $conn->prepare('SELECT id FROM categories WHERE LOWER(category_name) = LOWER(?) AND id != ? LIMIT 1');
                $stmt->bind_param('si', $category_name, $cat_id);
                $stmt->execute();
                $duplicate = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($duplicate) {
                    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Nama kategori "' . $category_name . '" sudah digunakan kategori lain.'];
                } else {
                    $slug = $generate_unique_slug($conn, $category_name, $cat_id);
                    $desc = ($description !== '') ? $description : null;

                    $stmt = $conn->prepare(
                        'UPDATE categories SET category_name = ?, slug = ?, description = ? WHERE id = ?'
                    );
                    $stmt->bind_param('sssi', $category_name, $slug, $desc, $cat_id);
                    $ok = $stmt->execute();
                    $stmt->close();

                    $_SESSION['flash'] = $ok
                        ? ['type' => 'success', 'msg' => 'Kategori berhasil diperbarui menjadi "' . $category_name . '".']
                        : ['type' => 'error', 'msg' => 'Gagal memperbarui kategori.'];
                }
            }
        }
    } elseif ($action === 'toggle_status') {
        $cat_id = (int) ($_POST['category_id'] ?? 0);

        if ($cat_id <= 0) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Kategori tidak valid.'];
        } else {
            $stmt = $conn->prepare('SELECT id, category_name, status FROM categories WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $cat_id);
            $stmt->execute();
            $target = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$target) {
                $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Kategori tidak ditemukan.'];
            } else {
                $new_status = ($target['status'] === 'active') ? 'inactive' : 'active';
                $stmt = $conn->prepare('UPDATE categories SET status = ? WHERE id = ?');
                $stmt->bind_param('si', $new_status, $cat_id);
                $ok = $stmt->execute();
                $stmt->close();

                if ($ok) {
                    $label_status = ($new_status === 'active') ? 'diaktifkan' : 'dinonaktifkan';
                    $_SESSION['flash'] = [
                        'type' => 'success',
                        'msg'  => 'Kategori "' . $target['category_name'] . '" berhasil ' . $label_status . '.',
                    ];
                } else {
                    $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Gagal mengubah status kategori.'];
                }
            }
        }
    }

    header('Location: ' . BASE_URL . '/admin/categories.php');
    exit;
}

$flash   = $_SESSION['flash'] ?? null;
$old_cat = $_SESSION['old_cat'] ?? ['category_name' => '', 'description' => ''];
unset($_SESSION['flash'], $_SESSION['old_cat']);

// Hitung toko menunggu verifikasi untuk badge sidebar
$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM seller_profiles WHERE verification_status = 'pending'");
$stmt->execute();
$pending_sellers = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
$stmt->close();

// Ambil seluruh kategori beserta jumlah produk (LEFT JOIN products)
$stmt = $conn->prepare(
    'SELECT c.id, c.category_name, c.slug, c.description, c.status, c.created_at,
            COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id
     GROUP BY c.id, c.category_name, c.slug, c.description, c.status, c.created_at
     ORDER BY c.id ASC'
);
$stmt->execute();
$categories = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$admin_name = $_SESSION['name'] ?? 'Administrator';

$page_title = 'Kelola Kategori';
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
                   class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-secondary text-on-secondary font-label-md font-semibold shadow-sm transition-colors">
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
                    <div class="text-label-sm text-secondary-fixed truncate">Kelola Kategori</div>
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
                    Kelola Kategori
                </h1>
                <p class="font-body-sm text-on-surface-variant mt-1">
                    Tambahkan kategori komoditas baru, ubah nama kategori, atau nonaktifkan kategori tanpa menghapus relasi produk yang sudah ada.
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

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

                <!-- Form Tambah Kategori Baru -->
                <section class="lg:col-span-4 bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-5 sm:p-6 shadow-sm space-y-4">
                    <div class="flex items-center gap-3 pb-3 border-b border-outline-variant/20">
                        <div class="w-9 h-9 rounded-xl bg-primary-fixed/50 text-primary flex items-center justify-center shrink-0">
                            <span class="material-symbols-outlined text-[20px]">add_circle</span>
                        </div>
                        <div>
                            <h2 class="font-headline-sm text-on-surface">Tambah Kategori Baru</h2>
                            <p class="font-body-sm text-on-surface-variant">Kategori baru langsung berstatus Aktif.</p>
                        </div>
                    </div>

                    <form method="post" action="<?= BASE_URL ?>/admin/categories.php" class="space-y-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add">

                        <div>
                            <label for="add_category_name" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Nama Kategori <span class="text-error">*</span>
                            </label>
                            <input type="text" id="add_category_name" name="category_name" required maxlength="100"
                                   value="<?= $e($old_cat['category_name']) ?>"
                                   placeholder="Contoh: Tanaman Hias"
                                   class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
                        </div>

                        <div>
                            <label for="add_description" class="block font-label-md font-semibold text-on-surface mb-1.5">
                                Deskripsi (Opsional)
                            </label>
                            <textarea id="add_description" name="description" rows="3"
                                      placeholder="Ringkasan jenis komoditas pada kategori ini..."
                                      class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none"><?= $e($old_cat['description']) ?></textarea>
                        </div>

                        <button type="submit"
                                class="w-full inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-primary text-on-primary hover:bg-secondary font-label-md font-semibold shadow-sm transition-colors cursor-pointer">
                            <span class="material-symbols-outlined text-[18px]">save</span>
                            <span>Simpan Kategori</span>
                        </button>
                    </form>
                </section>

                <!-- Daftar Kategori -->
                <section class="lg:col-span-8 bg-surface-container-lowest rounded-2xl border border-outline-variant/30 shadow-sm overflow-hidden">
                    <div class="px-5 sm:px-6 py-4 border-b border-outline-variant/20 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <h2 class="font-headline-sm text-on-surface">Daftar Kategori</h2>
                            <span class="px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant text-label-sm font-semibold">
                                <?= count($categories) ?> kategori
                            </span>
                        </div>
                    </div>

                    <?php if (empty($categories)): ?>
                        <div class="px-6 py-12 text-center">
                            <div class="w-14 h-14 mx-auto rounded-2xl bg-surface-container flex items-center justify-center text-outline mb-3">
                                <span class="material-symbols-outlined text-[30px]">category</span>
                            </div>
                            <h3 class="font-headline-sm text-on-surface">Belum ada kategori</h3>
                            <p class="font-body-sm text-on-surface-variant mt-1">
                                Tambahkan kategori pertama melalui formulir di samping.
                            </p>
                        </div>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-surface-container-low border-b border-outline-variant/20 text-label-sm uppercase tracking-wider text-on-surface-variant">
                                        <th class="py-3.5 px-5 font-semibold">Kategori</th>
                                        <th class="py-3.5 px-4 font-semibold">Produk</th>
                                        <th class="py-3.5 px-4 font-semibold">Status</th>
                                        <th class="py-3.5 px-5 font-semibold text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-outline-variant/20 font-body-sm">
                                    <?php foreach ($categories as $c):
                                        $is_active = ($c['status'] === 'active');
                                    ?>
                                        <tr class="hover:bg-surface-container-low/60 transition-colors">
                                            <td class="py-3.5 px-5">
                                                <div class="min-w-[180px]">
                                                    <p class="font-label-md font-semibold text-on-surface">
                                                        <?= $e($c['category_name']) ?>
                                                    </p>
                                                    <p class="text-label-sm text-outline">
                                                        Slug: <?= $e($c['slug']) ?>
                                                    </p>
                                                    <?php if (!empty($c['description'])): ?>
                                                        <p class="text-body-sm text-on-surface-variant mt-1 line-clamp-2">
                                                            <?= $e($c['description']) ?>
                                                        </p>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="py-3.5 px-4 whitespace-nowrap">
                                                <span class="font-semibold text-on-surface"><?= (int) $c['product_count'] ?></span>
                                                <span class="text-on-surface-variant text-label-sm">produk</span>
                                            </td>
                                            <td class="py-3.5 px-4 whitespace-nowrap">
                                                <?php if ($is_active): ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-label-sm font-semibold bg-secondary-fixed/80 text-on-secondary-fixed">
                                                        Aktif
                                                    </span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-label-sm font-semibold bg-surface-container-high text-on-surface-variant">
                                                        Nonaktif
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                                <div class="inline-flex items-center justify-end gap-2">
                                                    <button type="button"
                                                            class="open-edit-btn inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-outline-variant/60 text-primary hover:bg-primary hover:text-on-primary hover:border-primary text-label-sm font-semibold transition-colors cursor-pointer"
                                                            data-id="<?= (int) $c['id'] ?>"
                                                            data-name="<?= $e($c['category_name']) ?>"
                                                            data-description="<?= $e($c['description'] ?? '') ?>">
                                                        <span class="material-symbols-outlined text-[16px]">edit</span>
                                                        <span>Edit</span>
                                                    </button>

                                                    <form method="post" action="<?= BASE_URL ?>/admin/categories.php" class="inline">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="category_id" value="<?= (int) $c['id'] ?>">
                                                        <?php if ($is_active): ?>
                                                            <button type="submit"
                                                                    onclick="return confirm('Nonaktifkan kategori ini?');"
                                                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-error/40 text-error hover:bg-error hover:text-on-error hover:border-error text-label-sm font-semibold transition-colors cursor-pointer">
                                                                <span class="material-symbols-outlined text-[16px]">visibility_off</span>
                                                                <span>Nonaktifkan</span>
                                                            </button>
                                                        <?php else: ?>
                                                            <button type="submit"
                                                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-secondary/50 text-secondary hover:bg-secondary hover:text-on-secondary text-label-sm font-semibold transition-colors cursor-pointer">
                                                                <span class="material-symbols-outlined text-[16px]">visibility</span>
                                                                <span>Aktifkan</span>
                                                            </button>
                                                        <?php endif; ?>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

            </div>

        </main>
    </div>
</div>

<!-- Modal Edit Kategori -->
<div id="edit-category-modal"
     class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-primary/50 backdrop-blur-sm"
     role="dialog" aria-modal="true" aria-labelledby="edit-modal-title">
    <div class="w-full max-w-md bg-surface-container-lowest rounded-2xl border border-outline-variant/40 shadow-xl overflow-hidden">
        <div class="px-6 py-4 border-b border-outline-variant/20 flex items-center justify-between">
            <h3 id="edit-modal-title" class="font-headline-sm text-on-surface">Edit Kategori</h3>
            <button type="button" id="edit-modal-close"
                    class="p-1.5 rounded-lg text-outline hover:text-on-surface hover:bg-surface-container transition-colors cursor-pointer"
                    aria-label="Tutup modal">
                <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
        </div>

        <form method="post" action="<?= BASE_URL ?>/admin/categories.php" class="p-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="category_id" id="edit_category_id" value="">

            <div>
                <label for="edit_category_name" class="block font-label-md font-semibold text-on-surface mb-1.5">
                    Nama Kategori <span class="text-error">*</span>
                </label>
                <input type="text" id="edit_category_name" name="category_name" required maxlength="100"
                       class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-md text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none">
            </div>

            <div>
                <label for="edit_description" class="block font-label-md font-semibold text-on-surface mb-1.5">
                    Deskripsi (Opsional)
                </label>
                <textarea id="edit_description" name="description" rows="3"
                          class="w-full px-4 py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/50 text-body-sm text-on-surface focus:border-primary focus:bg-surface-container-lowest focus:outline-none"></textarea>
            </div>

            <div class="pt-2 flex items-center justify-end gap-2.5">
                <button type="button" id="edit-modal-cancel"
                        class="px-4 py-2.5 rounded-xl border border-outline-variant/60 text-on-surface hover:bg-surface-container-low font-label-md font-semibold transition-colors cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-primary text-on-primary hover:bg-secondary font-label-md font-semibold transition-colors cursor-pointer">
                    <span class="material-symbols-outlined text-[18px]">save</span>
                    <span>Simpan Perubahan</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    // Kontrol sidebar mobile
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

    // Kontrol modal edit kategori
    const editModal   = document.getElementById('edit-category-modal');
    const editId      = document.getElementById('edit_category_id');
    const editName    = document.getElementById('edit_category_name');
    const editDesc    = document.getElementById('edit_description');
    const editClose   = document.getElementById('edit-modal-close');
    const editCancel  = document.getElementById('edit-modal-cancel');

    function openEditModal(id, name, desc) {
        if (!editModal || !editId || !editName || !editDesc) return;
        editId.value   = id;
        editName.value = name;
        editDesc.value = desc;
        editModal.classList.remove('hidden');
        editModal.classList.add('flex');
        editName.focus();
    }

    function closeEditModal() {
        if (!editModal) return;
        editModal.classList.add('hidden');
        editModal.classList.remove('flex');
    }

    document.querySelectorAll('.open-edit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            openEditModal(
                btn.getAttribute('data-id') || '',
                btn.getAttribute('data-name') || '',
                btn.getAttribute('data-description') || ''
            );
        });
    });

    if (editClose) editClose.addEventListener('click', closeEditModal);
    if (editCancel) editCancel.addEventListener('click', closeEditModal);
    if (editModal) {
        editModal.addEventListener('click', function (event) {
            if (event.target === editModal) {
                closeEditModal();
            }
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeSidebar();
            closeEditModal();
        }
    });
})();
</script>
</body>
</html>
