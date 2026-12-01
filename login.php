<?php
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/csrf.php';
require __DIR__ . '/config/database.php';

// Kalau sudah login, arahkan sesuai role
if (isset($_SESSION['user_id'])) {
    redirect_by_role($_SESSION['role']);
}

$error = '';
$info  = isset($_GET['registered']) ? 'Pendaftaran berhasil. Silakan masuk.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Cari akun berdasarkan email
    $stmt = $conn->prepare('SELECT id, name, password, role FROM users WHERE email = ?');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    // Cocokkan password yang diketik dengan password acak di database
    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true); // ganti ID session demi keamanan
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['name']    = $user['name'];
        $_SESSION['role']    = $user['role'];
        redirect_by_role($user['role']);
    } else {
        $error = 'Email atau password salah.';
    }
}

$page_title = 'Masuk';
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
                        <a href="login.php" class="py-2.5 rounded-md font-label-md bg-surface-container-lowest text-primary shadow-sm font-bold text-center">Masuk</a>
                        <a href="register.php" class="py-2.5 rounded-md font-label-md text-on-surface-variant text-center hover:text-primary transition-all">Daftar Akun</a>
                    </div>

                    <?php if ($error): ?>
                        <div class="rounded-lg bg-error-container text-on-error-container px-space-md py-space-sm font-body-sm">
                            <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($info): ?>
                        <div class="rounded-lg bg-secondary-container text-on-secondary-container px-space-md py-space-sm font-body-sm">
                            <?= htmlspecialchars($info) ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="login.php" class="flex flex-col gap-space-md">
                        <?= csrf_field() ?>
                        <div class="flex flex-col gap-space-xs">
                            <label for="email" class="font-label-md text-on-surface">Alamat Email</label>
                            <input id="email" type="email" name="email" required autofocus
                                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                placeholder="nama@email.com"
                                class="w-full bg-surface px-space-md py-3 rounded-lg text-body-md text-on-surface outline-none focus:ring-2 focus:ring-secondary/50 transition-all">
                        </div>
                        <div class="flex flex-col gap-space-xs">
                            <label for="password" class="font-label-md text-on-surface">Kata Sandi</label>
                            <input id="password" type="password" name="password" required
                                placeholder="Masukkan kata sandi"
                                class="w-full bg-surface px-space-md py-3 rounded-lg text-body-md text-on-surface outline-none focus:ring-2 focus:ring-secondary/50 transition-all">
                        </div>

                        <button type="submit"
                            class="w-full mt-space-sm bg-primary text-on-primary py-3.5 rounded-lg font-label-md font-bold hover:bg-secondary transition-all shadow-sm">
                            Masuk
                        </button>

                        <div class="text-center mt-space-sm">
                            <span class="font-body-sm text-on-surface-variant">Belum punya akun? </span>
                            <a href="register.php" class="font-label-md text-primary font-bold hover:underline">Daftar di sini</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>