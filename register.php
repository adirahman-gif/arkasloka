<?php
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/csrf.php';
require __DIR__ . '/config/database.php';

// Kalau sudah login, tidak perlu daftar lagi
if (isset($_SESSION['user_id'])) {
    redirect_by_role($_SESSION['role']);
}

$error = '';

// Kode ini jalan hanya kalau form dikirim (tombol Daftar ditekan)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $role     = $_POST['role'] ?? 'buyer';

    // Role hanya boleh buyer atau seller (admin tidak bisa daftar sendiri)
    if (!in_array($role, ['buyer', 'seller'], true)) {
        $role = 'buyer';
    }

    if ($name === '' || $email === '' || $password === '') {
        $error = 'Nama, email, dan password wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (strlen($password) < 8) {
        $error = 'Password minimal 8 karakter.';
    } else {
        // Cek apakah email sudah dipakai
        $stmt = $conn->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $error = 'Email sudah terdaftar.';
        } else {
            // Acak password, lalu simpan akun baru
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare(
                'INSERT INTO users (name, email, password, phone, role) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('sssss', $name, $email, $hash, $phone, $role);
            $stmt->execute();

            header('Location: login.php?registered=1');
            exit;
        }
    }
}

$selected_role = (($_POST['role'] ?? 'buyer') === 'seller') ? 'seller' : 'buyer';

$page_title = 'Daftar Akun';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="w-full pt-20 bg-surface">
    <div class="flex flex-col w-full min-h-[calc(100vh-5rem)]">
        <div class="flex flex-col lg:flex-row w-full flex-1">

            <?php require __DIR__ . '/includes/auth_panel.php'; ?>

            <div class="w-full lg:w-[55%] bg-surface flex flex-col justify-center items-center p-gutter lg:p-16 relative">
                <div class="w-full max-w-[480px] mb-space-md flex justify-start">
                    <a href="index.php" class="inline-flex items-center gap-space-xs text-on-surface-variant hover:text-primary font-label-md transition-colors">
                        <span class="material-symbols-outlined text-[18px]">arrow_back</span>
                        Kembali ke Beranda
                    </a>
                </div>

                <div class="w-full max-w-[480px] bg-surface-container-lowest rounded-xl shadow-lg p-space-xl flex flex-col gap-space-lg">
                    <div class="grid grid-cols-2 bg-surface-container-low p-1 rounded-lg">
                        <a href="login.php" class="py-2.5 rounded-md font-label-md text-on-surface-variant text-center hover:text-primary transition-all">Masuk</a>
                        <a href="register.php" class="py-2.5 rounded-md font-label-md bg-surface-container-lowest text-primary shadow-sm font-bold text-center">Daftar Akun</a>
                    </div>

                    <?php if ($error): ?>
                        <div class="rounded-lg bg-error-container text-on-error-container px-space-md py-space-sm font-body-sm">
                            <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="register.php" class="flex flex-col gap-space-md">
                        <?= csrf_field() ?>
                        <div class="flex flex-col gap-space-xs">
                            <label for="name" class="font-label-md text-on-surface">Nama Lengkap</label>
                            <input id="name" type="text" name="name" required
                                value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
                                placeholder="Masukkan nama lengkap Anda"
                                class="w-full bg-surface px-space-md py-3 rounded-lg text-body-md text-on-surface outline-none focus:ring-2 focus:ring-secondary/50 transition-all">
                        </div>
                        <div class="flex flex-col gap-space-xs">
                            <label for="email" class="font-label-md text-on-surface">Alamat Email</label>
                            <input id="email" type="email" name="email" required
                                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                placeholder="nama@email.com"
                                class="w-full bg-surface px-space-md py-3 rounded-lg text-body-md text-on-surface outline-none focus:ring-2 focus:ring-secondary/50 transition-all">
                        </div>
                        <div class="flex flex-col gap-space-xs">
                            <label for="phone" class="font-label-md text-on-surface">Nomor WhatsApp</label>
                            <input id="phone" type="tel" name="phone" required
                                value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
                                placeholder="081234567890"
                                class="w-full bg-surface px-space-md py-3 rounded-lg text-body-md text-on-surface outline-none focus:ring-2 focus:ring-secondary/50 transition-all">
                        </div>

                        <div class="flex flex-col gap-space-xs">
                            <span class="font-label-md text-on-surface">Pilih Peran Anda</span>
                            <div class="grid grid-cols-2 gap-space-md">
                                <label class="cursor-pointer border-2 border-primary/20 hover:border-primary rounded-lg p-space-md flex flex-col gap-1 transition-all has-[:checked]:border-primary has-[:checked]:bg-primary-fixed/10">
                                    <div class="flex items-center justify-between">
                                        <span class="font-headline-sm text-on-surface">Pembeli</span>
                                        <input type="radio" name="role" value="buyer" class="accent-primary"
                                            <?= $selected_role === 'buyer' ? 'checked' : '' ?>>
                                    </div>
                                    <span class="font-body-sm text-on-surface-variant">Cari &amp; pesan hasil tani</span>
                                </label>
                                <label class="cursor-pointer border-2 border-primary/20 hover:border-primary rounded-lg p-space-md flex flex-col gap-1 transition-all has-[:checked]:border-primary has-[:checked]:bg-primary-fixed/10">
                                    <div class="flex items-center justify-between">
                                        <span class="font-headline-sm text-on-surface">Mitra Penjual</span>
                                        <input type="radio" name="role" value="seller" class="accent-primary"
                                            <?= $selected_role === 'seller' ? 'checked' : '' ?>>
                                    </div>
                                    <span class="font-body-sm text-on-surface-variant">Kelola toko &amp; jual komoditas</span>
                                </label>
                            </div>
                        </div>

                        <div class="flex flex-col gap-space-xs">
                            <label for="password" class="font-label-md text-on-surface">Kata Sandi</label>
                            <input id="password" type="password" name="password" required minlength="8"
                                placeholder="Minimal 8 karakter"
                                class="w-full bg-surface px-space-md py-3 rounded-lg text-body-md text-on-surface outline-none focus:ring-2 focus:ring-secondary/50 transition-all">
                        </div>

                        <button type="submit"
                            class="w-full mt-space-sm bg-primary text-on-primary py-3.5 rounded-lg font-label-md font-bold hover:bg-secondary transition-all shadow-sm">
                            Daftar Sekarang
                        </button>

                        <div class="text-center mt-space-sm">
                            <span class="font-body-sm text-on-surface-variant">Sudah punya akun? </span>
                            <a href="login.php" class="font-label-md text-primary font-bold hover:underline">Masuk di sini</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>