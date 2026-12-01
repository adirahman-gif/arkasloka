<?php
// ARKASLOKA - Navbar bersama (berubah sesuai status login dan role)
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/database.php';

$nav_logged_in = isset($_SESSION['user_id']);
$nav_role      = $_SESSION['role'] ?? null;

// Kategori untuk dropdown pencarian
$nav_categories = $conn->query(
    "SELECT category_name, slug FROM categories WHERE status = 'active' ORDER BY id"
)->fetch_all(MYSQLI_ASSOC);
$nav_selected = $_GET['kategori'] ?? '';

// Jumlah item di keranjang (hanya untuk buyer)
$nav_cart_count = 0;
if ($nav_logged_in && $nav_role === 'buyer') {
    $stmt = $conn->prepare(
        'SELECT COUNT(*) FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ?'
    );
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $stmt->bind_result($nav_cart_count);
    $stmt->fetch();
    $stmt->close();
}

// Tujuan tombol dashboard sesuai role
$nav_dashboard = null;
if ($nav_role === 'admin')  { $nav_dashboard = BASE_URL . '/admin/dashboard.php'; }
if ($nav_role === 'seller') { $nav_dashboard = BASE_URL . '/seller/dashboard.php'; }
?>
<header class="fixed top-0 w-full z-50 bg-surface/90 backdrop-blur-xl shadow-[0_1px_8px_rgba(0,0,0,0.04)]">
    <div class="h-20 max-w-7xl mx-auto px-gutter flex items-center justify-between gap-space-lg">

        <a href="<?= BASE_URL ?>/index.php" class="flex items-center gap-space-sm">
            <span class="w-9 h-9 rounded-lg bg-primary-container flex items-center justify-center">
                <span class="material-symbols-outlined text-secondary-fixed text-[22px]">eco</span>
            </span>
            <span class="font-headline-md text-primary tracking-tight">ARKASLOKA</span>
        </a>

        <form method="get" action="<?= BASE_URL ?>/index.php#katalog"
              class="hidden lg:flex items-center flex-1 max-w-xl mx-space-lg">
            <div class="flex w-full bg-surface-container-low rounded-xl overflow-hidden border border-outline-variant/30 focus-within:border-secondary transition-all">
                <select name="kategori"
                        class="bg-transparent px-space-md py-space-sm text-body-sm text-on-surface-variant outline-none border-r border-outline-variant/30">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($nav_categories as $c): ?>
                        <option value="<?= htmlspecialchars($c['slug']) ?>" <?= $nav_selected === $c['slug'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['category_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="relative flex-1 flex items-center">
                    <input type="text" name="q" value="<?= htmlspecialchars($_GET['q'] ?? '') ?>"
                           class="w-full bg-transparent px-space-md py-space-sm text-body-sm text-on-surface outline-none"
                           placeholder="Cari hasil tani, bibit, kebutuhan budidaya...">
                    <button type="submit" class="pr-space-md text-outline hover:text-primary" aria-label="Cari">
                        <span class="material-symbols-outlined">search</span>
                    </button>
                </div>
            </div>
        </form>

        <div class="flex items-center gap-space-md">
            <?php if (!$nav_logged_in || $nav_role === 'buyer'): ?>
                <a href="<?= BASE_URL ?>/buyer/cart.php"
                   class="relative p-space-sm flex items-center justify-center text-on-surface-variant hover:text-on-surface transition-colors"
                   aria-label="Keranjang">
                    <span class="material-symbols-outlined text-[24px]">shopping_cart</span>
                    <?php if ($nav_cart_count > 0): ?>
                        <span class="absolute top-0 right-0 bg-secondary text-on-secondary text-label-sm font-bold w-5 h-5 rounded-full flex items-center justify-center">
                            <?= (int) $nav_cart_count ?>
                        </span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>

            <div class="flex items-center gap-space-sm">
                <?php if ($nav_logged_in): ?>
                    <span class="hidden md:inline text-label-md text-on-surface-variant">
                        <?= htmlspecialchars($_SESSION['name']) ?>
                    </span>
                    <?php if ($nav_role === 'buyer'): ?>
                        <a href="<?= BASE_URL ?>/buyer/orders.php"
                           class="px-space-md py-space-sm text-label-md font-bold text-primary hover:text-secondary transition-colors">Pesanan</a>
                    <?php endif; ?>
                    <?php if ($nav_dashboard): ?>
                        <a href="<?= $nav_dashboard ?>"
                           class="px-space-md py-space-sm text-label-md font-bold text-primary hover:text-secondary transition-colors">Dashboard</a>
                    <?php endif; ?>
                    <a href="<?= BASE_URL ?>/logout.php"
                       class="px-space-md py-space-sm bg-primary text-on-primary rounded-lg text-label-md font-bold hover:bg-secondary transition-colors">Keluar</a>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>/login.php"
                       class="px-space-md py-space-sm text-label-md font-bold text-primary hover:text-secondary transition-colors">Masuk</a>
                    <a href="<?= BASE_URL ?>/register.php"
                       class="px-space-md py-space-sm bg-primary text-on-primary rounded-lg text-label-md font-bold hover:bg-secondary transition-colors">Daftar</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>