<?php
// ARKASLOKA - Halaman Profil Toko Penjual
require_once __DIR__ . '/../includes/auth.php';
require_role(['seller']);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/csrf.php';

$seller_id = (int) $_SESSION['user_id'];
$errors    = [];

// Ambil data profil toko yang sudah ada (jika ada)
$stmt = $conn->prepare('SELECT * FROM seller_profiles WHERE user_id = ? LIMIT 1');
$stmt->bind_param('i', $seller_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Nilai default form (ambil dari database, atau fallback nama akun jika baru pertama kali)
$form = [
    'store_name'  => $profile['store_name'] ?? ($_SESSION['name'] ?? ''),
    'phone'       => $profile['phone'] ?? '',
    'city'        => $profile['city'] ?? '',
    'province'    => $profile['province'] ?? '',
    'address'     => $profile['address'] ?? '',
    'description' => $profile['description'] ?? '',
];

// Proses simpan perubahan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $form['store_name']  = trim($_POST['store_name'] ?? '');
    $form['phone']       = trim($_POST['phone'] ?? '');
    $form['city']        = trim($_POST['city'] ?? '');
    $form['province']    = trim($_POST['province'] ?? '');
    $form['address']     = trim($_POST['address'] ?? '');
    $form['description'] = trim($_POST['description'] ?? '');

    if ($form['store_name'] === '') {
        $errors[] = 'Nama toko wajib diisi.';
    } elseif (mb_strlen($form['store_name']) > 150) {
        $errors[] = 'Nama toko maksimal 150 karakter.';
    }

    if ($form['phone'] !== '' && mb_strlen($form['phone']) > 20) {
        $errors[] = 'Nomor telepon/WhatsApp maksimal 20 karakter.';
    }

    if ($form['city'] === '') {
        $errors[] = 'Kota/Kabupaten lokasi toko wajib diisi.';
    }

    if (empty($errors)) {
        if ($profile) {
            // Update profil toko yang sudah ada
            $stmt = $conn->prepare(
                'UPDATE seller_profiles
                 SET store_name = ?, description = ?, address = ?, city = ?, province = ?, phone = ?
                 WHERE user_id = ?'
            );
            $stmt->bind_param(
                'ssssssi',
                $form['store_name'],
                $form['description'],
                $form['address'],
                $form['city'],
                $form['province'],
                $form['phone'],
                $seller_id
            );
            $ok = $stmt->execute();
            $stmt->close();
        } else {
            // Buat baris baru di seller_profiles (1 seller = 1 profil toko)
            $stmt = $conn->prepare(
                'INSERT INTO seller_profiles (user_id, store_name, description, address, city, province, phone)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param(
                'issssss',
                $seller_id,
                $form['store_name'],
                $form['description'],
                $form['address'],
                $form['city'],
                $form['province'],
                $form['phone']
            );
            $ok = $stmt->execute();
            $stmt->close();
        }

        if ($ok) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Profil toko berhasil disimpan.'];
            header('Location: ' . BASE_URL . '/seller/profile.php');
            exit;
        } else {
            $errors[] = 'Gagal menyimpan profil toko. Silakan coba lagi.';
        }
    }
}

$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Label status verifikasi toko
$ver_status = $profile['verification_status'] ?? 'pending';
$ver_badge = match ($ver_status) {
    'verified' => ['label' => 'Terverifikasi', 'class' => 'bg-emerald-100 text-emerald-800 border-emerald-200', 'icon' => 'verified'],
    'rejected' => ['label' => 'Ditolak', 'class' => 'bg-red-100 text-red-800 border-red-200', 'icon' => 'cancel'],
    default    => ['label' => 'Menunggu Verifikasi', 'class' => 'bg-amber-100 text-amber-800 border-amber-200', 'icon' => 'schedule'],
};

$page_title = 'Profil Toko';
require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar.php';
?>

<main class="w-full pt-20 pb-space-2xl min-h-screen bg-surface">
    <div class="max-w-3xl mx-auto px-gutter py-space-xl">

        <!-- Navigasi Kembali & Judul -->
        <div class="mb-space-lg">
            <a href="<?= BASE_URL ?>/seller/dashboard.php"
               class="inline-flex items-center gap-1 text-label-md font-semibold text-primary hover:text-secondary mb-space-sm transition-colors">
                <span class="material-symbols-outlined text-[18px]">arrow_back</span>
                Kembali ke Dashboard Penjual
            </a>
            <div class="flex flex-wrap items-center justify-between gap-space-md">
                <div>
                    <h1 class="font-headline-lg text-on-surface">Profil Toko</h1>
                    <p class="text-body-md text-on-surface-variant mt-1">
                        Informasi ini tampil kepada pembeli di katalog dan halaman detail produk Anda.
                    </p>
                </div>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-label-sm font-bold border <?= $ver_badge['class'] ?>">
                    <span class="material-symbols-outlined text-[16px]"><?= $ver_badge['icon'] ?></span>
                    <?= $e($ver_badge['label']) ?>
                </span>
            </div>
        </div>

        <!-- Flash Message -->
        <?php if ($flash): ?>
            <div class="mb-space-lg p-space-md rounded-xl border <?= $flash['type'] === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-red-50 border-red-200 text-red-900' ?> text-body-sm font-medium">
                <?= $e($flash['msg']) ?>
            </div>
        <?php endif; ?>

        <!-- Pesan Error Validasi -->
        <?php if (!empty($errors)): ?>
            <div class="mb-space-lg p-space-md rounded-xl bg-red-50 border border-red-200 text-red-900 text-body-sm">
                <ul class="list-disc pl-5 space-y-1">
                    <?php foreach ($errors as $err): ?>
                        <li><?= $e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Info jika profil belum pernah disimpan -->
        <?php if (!$profile): ?>
            <div class="mb-space-lg p-space-md rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-body-sm">
                Profil toko Anda belum dilengkapi. Saat ini sistem menampilkan nama akun pribadi Anda sebagai nama toko. Silakan simpan profil toko di bawah ini.
            </div>
        <?php endif; ?>

        <!-- Form Profil Toko -->
        <form method="post" class="bg-surface-container-lowest rounded-2xl border border-outline-variant/30 p-space-lg md:p-space-xl shadow-sm space-y-space-lg">
            <?= csrf_field() ?>

            <div>
                <label for="store_name" class="block text-label-md font-bold text-on-surface mb-1.5">
                    Nama Toko / Kebun / Usaha Tani <span class="text-red-600">*</span>
                </label>
                <input type="text" id="store_name" name="store_name" required maxlength="150"
                       value="<?= $e($form['store_name']) ?>"
                       placeholder="Contoh: Petani Berkah Jaya"
                       class="w-full px-space-md py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/40 text-body-md text-on-surface focus:border-primary focus:outline-none">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
                <div>
                    <label for="city" class="block text-label-md font-bold text-on-surface mb-1.5">
                        Kota / Kabupaten <span class="text-red-600">*</span>
                    </label>
                    <input type="text" id="city" name="city" required maxlength="100"
                           value="<?= $e($form['city']) ?>"
                           placeholder="Contoh: Kab. Bandung"
                           class="w-full px-space-md py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/40 text-body-md text-on-surface focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label for="province" class="block text-label-md font-bold text-on-surface mb-1.5">
                        Provinsi
                    </label>
                    <input type="text" id="province" name="province" maxlength="100"
                           value="<?= $e($form['province']) ?>"
                           placeholder="Contoh: Jawa Barat"
                           class="w-full px-space-md py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/40 text-body-md text-on-surface focus:border-primary focus:outline-none">
                </div>
            </div>

            <div>
                <label for="phone" class="block text-label-md font-bold text-on-surface mb-1.5">
                    Nomor Telepon / WhatsApp Toko
                </label>
                <input type="text" id="phone" name="phone" maxlength="20"
                       value="<?= $e($form['phone']) ?>"
                       placeholder="Contoh: 081234567890"
                       class="w-full px-space-md py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/40 text-body-md text-on-surface focus:border-primary focus:outline-none">
            </div>

            <div>
                <label for="address" class="block text-label-md font-bold text-on-surface mb-1.5">
                    Alamat Lengkap Lokasi / Gudang
                </label>
                <textarea id="address" name="address" rows="3"
                          placeholder="Nama jalan, desa/kelurahan, kecamatan..."
                          class="w-full px-space-md py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/40 text-body-md text-on-surface focus:border-primary focus:outline-none"><?= $e($form['address']) ?></textarea>
            </div>

            <div>
                <label for="description" class="block text-label-md font-bold text-on-surface mb-1.5">
                    Deskripsi Singkat Toko
                </label>
                <textarea id="description" name="description" rows="4"
                          placeholder="Ceritakan komoditas unggulan atau latar belakang usaha tani Anda..."
                          class="w-full px-space-md py-2.5 rounded-xl bg-surface-container-low border border-outline-variant/40 text-body-md text-on-surface focus:border-primary focus:outline-none"><?= $e($form['description']) ?></textarea>
            </div>

            <div class="pt-space-sm flex items-center justify-end gap-space-md border-t border-outline-variant/20">
                <a href="<?= BASE_URL ?>/seller/dashboard.php"
                   class="px-space-lg py-2.5 rounded-xl text-label-md font-bold text-on-surface-variant hover:text-on-surface transition-colors">
                    Batal
                </a>
                <button type="submit"
                        class="px-space-xl py-2.5 rounded-xl bg-primary text-on-primary text-label-md font-bold hover:bg-secondary transition-colors cursor-pointer">
                    Simpan Profil Toko
                </button>
            </div>
        </form>

    </div>
</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>