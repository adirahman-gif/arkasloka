<?php
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/config/database.php';

$kategori = trim($_GET['kategori'] ?? '');
$q        = trim($_GET['q'] ?? '');

// Daftar kategori (untuk tombol filter dan angka di hero)
$categories = $conn->query(
    "SELECT category_name, slug FROM categories WHERE status = 'active' ORDER BY id"
)->fetch_all(MYSQLI_ASSOC);

// Query dasar produk: gabung kategori, penjual, dan profil toko
$select = "SELECT p.id, p.slug, p.product_name, p.price, p.stock, p.unit, p.image,
                  p.availability_status, c.category_name,
                  COALESCE(sp.store_name, u.name) AS store_name,
                  sp.city, sp.province
           FROM products p
           JOIN categories c ON c.id = p.category_id
           JOIN users u ON u.id = p.seller_id
           LEFT JOIN seller_profiles sp ON sp.user_id = p.seller_id";

// Produk di katalog (ikut filter kategori dan pencarian)
$sql    = $select . " WHERE p.availability_status <> 'inactive'";
$types  = '';
$params = [];
if ($kategori !== '') {
    $sql .= ' AND c.slug = ?';
    $types .= 's';
    $params[] = $kategori;
}
if ($q !== '') {
    $sql .= ' AND (p.product_name LIKE ? OR p.description LIKE ?)';
    $like = '%' . $q . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY p.created_at DESC LIMIT 12';

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Produk unggulan di hero: produk tersedia terbaru (tanpa filter)
$featured = $conn->query(
    $select . " WHERE p.availability_status = 'available' ORDER BY p.created_at DESC LIMIT 1"
)->fetch_assoc();

// Bikin alamat tombol filter kategori (membawa kata pencarian kalau ada)
function home_link($slug, $q) {
    $p = [];
    if ($slug !== '') { $p['kategori'] = $slug; }
    if ($q !== '')    { $p['q'] = $q; }
    return BASE_URL . '/index.php' . ($p ? '?' . http_build_query($p) : '') . '#katalog';
}

$role = $_SESSION['role'] ?? null;

$page_title = 'Beranda';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="w-full pt-20 bg-surface">
    <div class="flex flex-col w-full">

        <!-- Hero -->
        <section class="relative w-full bg-primary-container text-on-primary-container overflow-hidden pt-space-xl pb-28 mb-16">
            <div class="absolute inset-0 opacity-10 bg-[radial-gradient(#92f7c3_1px,transparent_1px)] [background-size:16px_16px]"></div>
            <div class="max-w-7xl mx-auto px-gutter relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-center">

                <div class="lg:col-span-7 flex flex-col items-start">
                    <div class="inline-flex items-center gap-space-xs px-space-md py-space-xs bg-primary-fixed/20 text-primary-fixed rounded-full text-label-sm font-bold mb-space-md">
                        <span class="material-symbols-outlined text-[16px]">verified</span>
                        <span>Platform Agribisnis Terpercaya</span>
                    </div>
                    <h1 class="font-headline-xl text-on-primary mb-space-md tracking-tight">
                        Hasil Tani &amp; Budi Daya Langsung dari Sumbernya
                    </h1>
                    <p class="font-body-lg text-on-primary-container mb-space-xl max-w-2xl">
                        Platform katalog dan pemesanan hasil pertanian, perikanan, peternakan, serta sarana budi daya secara langsung dari penjual.
                    </p>

                    <div class="flex flex-wrap items-center gap-space-md mb-space-xl">
                        <a href="#katalog"
                           class="px-space-xl py-space-md bg-secondary text-on-secondary rounded-lg font-bold text-label-md hover:bg-secondary-fixed hover:text-on-secondary-fixed transition-colors shadow-lg">
                            Jelajahi Katalog
                        </a>
                        <?php if ($role === 'seller'): ?>
                            <a href="<?= BASE_URL ?>/seller/add-product.php"
                               class="px-space-xl py-space-md bg-transparent text-on-primary border border-primary-fixed/40 rounded-lg font-bold text-label-md hover:bg-primary/40 transition-colors">
                                Tambah Produk
                            </a>
                        <?php elseif ($role === null): ?>
                            <a href="<?= BASE_URL ?>/register.php"
                               class="px-space-xl py-space-md bg-transparent text-on-primary border border-primary-fixed/40 rounded-lg font-bold text-label-md hover:bg-primary/40 transition-colors">
                                Daftar Jadi Mitra Penjual
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="grid grid-cols-3 gap-space-lg pt-space-lg border-t border-outline-variant/20 w-full">
                        <div class="flex items-center gap-space-sm">
                            <div class="w-10 h-10 rounded-full bg-surface-container-low flex items-center justify-center text-primary">
                                <span class="material-symbols-outlined">category</span>
                            </div>
                            <div>
                                <div class="text-on-primary font-bold text-body-md"><?= count($categories) ?> Kategori</div>
                                <div class="text-on-primary-container text-body-sm">Komoditas Lengkap</div>
                            </div>
                        </div>
                        <div class="flex items-center gap-space-sm">
                            <div class="w-10 h-10 rounded-full bg-surface-container-low flex items-center justify-center text-primary">
                                <span class="material-symbols-outlined">agriculture</span>
                            </div>
                            <div>
                                <div class="text-on-primary font-bold text-body-md">Langsung</div>
                                <div class="text-on-primary-container text-body-sm">Dari Sumbernya</div>
                            </div>
                        </div>
                        <div class="flex items-center gap-space-sm">
                            <div class="w-10 h-10 rounded-full bg-surface-container-low flex items-center justify-center text-primary">
                                <span class="material-symbols-outlined">inventory_2</span>
                            </div>
                            <div>
                                <div class="text-on-primary font-bold text-body-md">Transparan</div>
                                <div class="text-on-primary-container text-body-sm">Stok &amp; Satuan Jelas</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Kartu unggulan: produk tersedia terbaru -->
                <div class="lg:col-span-5 relative">
                    <div class="bg-surface rounded-2xl p-space-md shadow-2xl relative overflow-hidden text-on-surface">
                        <?php if ($featured): ?>
                            <div class="flex justify-between items-center mb-space-md">
                                <span class="text-label-sm uppercase font-bold text-outline">Produk Terbaru</span>
                                <span class="px-space-sm py-0.5 bg-secondary-fixed text-on-secondary-fixed rounded-full text-label-sm font-bold">Tersedia</span>
                            </div>
                            <a href="<?= BASE_URL ?>/product-detail.php?slug=<?= urlencode($featured['slug']) ?>">
                                <div class="w-full h-64 rounded-xl overflow-hidden mb-space-md bg-surface-container bg-cover bg-center"
                                     style="background-image: url('<?= BASE_URL ?>/uploads/<?= htmlspecialchars($featured['image']) ?>')"></div>
                            </a>
                            <div class="flex justify-between items-start gap-space-md">
                                <div class="min-w-0">
                                    <h3 class="font-headline-sm text-on-surface truncate"><?= htmlspecialchars($featured['product_name']) ?></h3>
                                    <p class="text-body-sm text-outline truncate">
                                        <?= htmlspecialchars($featured['store_name']) ?>
                                        <?php if (!empty($featured['city'])): ?>
                                            &bull; <?= htmlspecialchars($featured['city']) ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <div class="text-right shrink-0">
                                    <div class="text-headline-sm text-primary"><?= rupiah($featured['price']) ?></div>
                                    <div class="text-label-sm text-outline">per <?= htmlspecialchars($featured['unit']) ?></div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="flex flex-col items-center text-center py-space-xl px-space-md gap-space-md">
                                <div class="w-20 h-20 rounded-2xl bg-primary-container flex items-center justify-center">
                                    <span class="material-symbols-outlined text-secondary-fixed text-[44px]">eco</span>
                                </div>
                                <h3 class="font-headline-sm text-on-surface">Belum ada produk</h3>
                                <p class="text-body-sm text-outline">Jadilah mitra penjual pertama dan pasarkan hasil tani Anda di ARKASLOKA.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <!-- Filter kategori -->
        <div class="max-w-7xl mx-auto px-gutter w-full mb-space-xl">
            <div class="flex items-center gap-space-sm overflow-x-auto pb-space-sm">
                <a href="<?= home_link('', $q) ?>"
                   class="px-space-lg py-space-sm rounded-full text-label-md font-bold whitespace-nowrap transition-colors <?= $kategori === '' ? 'bg-primary text-on-primary shadow-sm' : 'bg-surface-container-low text-on-surface-variant hover:bg-surface-container' ?>">
                    Semua
                </a>
                <?php foreach ($categories as $c): ?>
                    <a href="<?= home_link($c['slug'], $q) ?>"
                       class="px-space-lg py-space-sm rounded-full text-label-md font-bold whitespace-nowrap transition-colors <?= $kategori === $c['slug'] ? 'bg-primary text-on-primary shadow-sm' : 'bg-surface-container-low text-on-surface-variant hover:bg-surface-container' ?>">
                        <?= htmlspecialchars($c['category_name']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Katalog produk -->
        <section class="max-w-7xl mx-auto px-gutter w-full mb-28" id="katalog">
            <div class="flex justify-between items-end mb-space-xl">
                <div>
                    <span class="text-label-sm uppercase font-bold text-secondary tracking-wider">Katalog Komoditas</span>
                    <h2 class="font-headline-lg text-on-surface">Pilihan Hasil Tani &amp; Sarana Terbaik</h2>
                    <?php if ($q !== ''): ?>
                        <p class="text-body-sm text-outline mt-space-xs">
                            Hasil pencarian untuk &ldquo;<?= htmlspecialchars($q) ?>&rdquo;
                            &middot; <a class="text-primary font-bold hover:underline" href="<?= home_link($kategori, '') ?>">Hapus pencarian</a>
                        </p>
                    <?php endif; ?>
                </div>
                <div class="hidden sm:block text-body-sm text-outline">Menampilkan produk langsung dari penjual</div>
            </div>

            <?php if (empty($products)): ?>
                <div class="bg-surface-container-lowest rounded-xl p-space-xl text-center shadow-sm">
                    <span class="material-symbols-outlined text-outline text-[48px]">search_off</span>
                    <h3 class="font-headline-sm text-on-surface mt-space-sm">Produk belum tersedia</h3>
                    <p class="text-body-sm text-outline mt-space-xs">
                        <?= ($q !== '' || $kategori !== '') ? 'Coba kata kunci atau kategori lain.' : 'Belum ada penjual yang menambahkan produk.' ?>
                    </p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-space-lg">
                    <?php foreach ($products as $p):
                        $habis = ($p['availability_status'] !== 'available' || (int) $p['stock'] <= 0);
                    ?>
                        <div class="bg-surface-container-lowest rounded-xl p-space-md flex flex-col justify-between shadow-sm hover:shadow-md transition-shadow">
                            <div>
                                <a href="<?= BASE_URL ?>/product-detail.php?slug=<?= urlencode($p['slug']) ?>" class="block relative">
                                    <div class="w-full aspect-[4/3] rounded-lg overflow-hidden bg-surface-container bg-cover bg-center mb-space-md"
                                         style="background-image: url('<?= BASE_URL ?>/uploads/<?= htmlspecialchars($p['image']) ?>')"></div>
                                    <?php if ($habis): ?>
                                        <span class="absolute top-space-sm left-space-sm px-space-sm py-0.5 bg-error-container text-on-error-container rounded-full text-label-sm font-bold">Stok habis</span>
                                    <?php endif; ?>
                                </a>
                                <div class="inline-block px-space-sm py-0.5 bg-primary-fixed/30 text-on-primary-fixed rounded-full text-label-sm font-bold mb-space-xs">
                                    <?= htmlspecialchars($p['category_name']) ?>
                                </div>
                                <h3 class="font-headline-sm text-on-surface mb-space-xs line-clamp-1"><?= htmlspecialchars($p['product_name']) ?></h3>
                                <div class="text-headline-sm text-primary font-bold mb-space-sm">
                                    <?= rupiah($p['price']) ?>
                                    <span class="text-body-sm font-normal text-outline">/ <?= htmlspecialchars($p['unit']) ?></span>
                                </div>
                                <div class="space-y-1 mb-space-md text-body-sm">
                                    <div class="flex items-center gap-space-xs text-on-surface-variant">
                                        <span class="material-symbols-outlined text-[16px] text-outline">storefront</span>
                                        <span class="truncate"><?= htmlspecialchars($p['store_name']) ?></span>
                                    </div>
                                    <?php if (!empty($p['city'])): ?>
                                        <div class="flex items-center gap-space-xs text-on-surface-variant">
                                            <span class="material-symbols-outlined text-[16px] text-outline">location_on</span>
                                            <span class="truncate"><?= htmlspecialchars($p['city'] . (!empty($p['province']) ? ', ' . $p['province'] : '')) ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="flex items-center gap-space-xs text-on-surface-variant">
                                        <span class="material-symbols-outlined text-[16px] text-outline">inventory</span>
                                        <span>Stok: <?= number_format((int) $p['stock'], 0, ',', '.') ?> <?= htmlspecialchars($p['unit']) ?></span>
                                    </div>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/product-detail.php?slug=<?= urlencode($p['slug']) ?>"
                               class="w-full py-space-sm bg-primary text-on-primary rounded-lg text-label-md font-bold hover:bg-secondary transition-colors text-center">
                                Lihat Detail
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php require __DIR__ . '/includes/footer-main.php'; ?>