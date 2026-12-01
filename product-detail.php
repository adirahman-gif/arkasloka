<?php
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/csrf.php';
require __DIR__ . '/config/database.php';

$slug = trim($_GET['slug'] ?? '');

// Ambil produk beserta kategori, penjual, dan profil tokonya
$stmt = $conn->prepare(
    "SELECT p.id, p.seller_id, p.slug, p.product_name, p.description, p.price, p.stock, p.unit,
            p.image, p.product_condition, p.availability_status, p.created_at,
            c.category_name, c.slug AS category_slug,
            COALESCE(sp.store_name, u.name) AS store_name,
            sp.city, sp.province, sp.verification_status,
            u.created_at AS seller_since
     FROM products p
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = p.seller_id
     LEFT JOIN seller_profiles sp ON sp.user_id = p.seller_id
     WHERE p.slug = ? AND p.availability_status <> 'inactive'
     LIMIT 1"
);
$stmt->bind_param('s', $slug);
$stmt->execute();
$p = $stmt->get_result()->fetch_assoc();

$role = $_SESSION['role'] ?? null;

// Pesan hasil "tambah ke keranjang" (tampil sekali)
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Produk tidak ada: tampilkan halaman 404 yang ramah
if (!$p) {
    http_response_code(404);
    $page_title = 'Produk tidak ditemukan';
    require __DIR__ . '/includes/header.php';
    require __DIR__ . '/includes/navbar.php';
    ?>
    <main class="w-full pt-20 bg-surface min-h-screen">
        <div class="max-w-7xl mx-auto px-gutter py-space-xl text-center">
            <span class="material-symbols-outlined text-outline text-[64px]">search_off</span>
            <h1 class="font-headline-lg text-on-surface mt-space-md">Produk tidak ditemukan</h1>
            <p class="font-body-md text-on-surface-variant mt-space-sm">Produk yang kamu cari mungkin sudah dihapus atau alamatnya salah.</p>
            <a href="<?= BASE_URL ?>/index.php#katalog"
               class="inline-block mt-space-lg px-space-xl py-space-md bg-primary text-on-primary rounded-lg font-label-md font-bold hover:bg-secondary transition-colors">
                Kembali ke Katalog
            </a>
        </div>
    </main>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Atribut tambahan produk (varietas, usia bibit, dll)
$stmt = $conn->prepare('SELECT attribute_name, attribute_value FROM product_details WHERE product_id = ? ORDER BY id');
$stmt->bind_param('i', $p['id']);
$stmt->execute();
$details = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stock    = (int) $p['stock'];
$tersedia = ($p['availability_status'] === 'available' && $stock > 0);
$unit     = $p['unit'];

$bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$t     = strtotime($p['seller_since']);
$bergabung = $bulan[(int) date('n', $t) - 1] . ' ' . date('Y', $t);

$lokasi = '';
if (!empty($p['city'])) {
    $lokasi = $p['city'] . (!empty($p['province']) ? ', ' . $p['province'] : '');
}

$page_title = $p['product_name'];
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/navbar.php';
?>
<main class="w-full pt-20 bg-surface min-h-screen">
    <div class="max-w-7xl w-full mx-auto px-gutter py-space-md sm:py-space-lg">

        <!-- Breadcrumb -->
        <nav aria-label="Breadcrumb" class="mb-space-md">
            <ol class="flex items-center gap-space-xs text-on-surface-variant font-label-md flex-wrap">
                <li>
                    <a class="hover:text-primary transition-colors flex items-center gap-1" href="<?= BASE_URL ?>/index.php">
                        <span class="material-symbols-outlined text-[16px]">home</span> Beranda
                    </a>
                </li>
                <li class="select-none text-outline-variant">/</li>
                <li>
                    <a class="hover:text-primary transition-colors" href="<?= BASE_URL ?>/index.php?kategori=<?= urlencode($p['category_slug']) ?>#katalog">
                        <?= htmlspecialchars($p['category_name']) ?>
                    </a>
                </li>
                <li class="select-none text-outline-variant">/</li>
                <li class="text-primary font-semibold truncate max-w-xs sm:max-w-md"><?= htmlspecialchars($p['product_name']) ?></li>
            </ol>
        </nav>

        <?php if ($flash): ?>
            <div class="mb-space-md rounded-xl px-space-md py-space-sm font-body-sm flex items-center justify-between gap-space-md <?= $flash['type'] === 'success' ? 'bg-secondary-container text-on-secondary-container' : 'bg-error-container text-on-error-container' ?>">
                <span><?= htmlspecialchars($flash['msg']) ?></span>
                <?php if ($flash['type'] === 'success'): ?>
                    <a href="<?= BASE_URL ?>/buyer/cart.php" class="font-bold underline whitespace-nowrap">Lihat Keranjang</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Kartu produk utama -->
        <section class="bg-surface-container-lowest rounded-xl p-6 lg:p-space-lg shadow-sm">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10">

                <!-- Kiri: foto -->
                <div class="lg:col-span-5 flex flex-col gap-space-md">
                    <div class="relative w-full aspect-[4/3] rounded-xl overflow-hidden bg-surface-container-low shadow-sm">
                        <img src="<?= BASE_URL ?>/uploads/<?= htmlspecialchars($p['image']) ?>"
                             alt="<?= htmlspecialchars($p['product_name']) ?>"
                             class="w-full h-full object-cover">
                        <?php if (!$tersedia): ?>
                            <div class="absolute inset-0 bg-black/40 flex items-center justify-center">
                                <span class="px-space-md py-space-sm bg-error-container text-on-error-container rounded-full font-label-md font-bold">Stok habis</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Kanan: info, harga, jumlah -->
                <div class="lg:col-span-7 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between gap-3 mb-space-xs">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-secondary-container text-on-secondary-container font-label-sm font-semibold">
                                <span class="material-symbols-outlined text-[14px]">psychiatry</span>
                                <?= htmlspecialchars($p['category_name']) ?>
                            </span>
                        </div>

                        <h1 class="font-headline-lg text-primary font-bold tracking-tight mt-1 mb-space-sm">
                            <?= htmlspecialchars($p['product_name']) ?>
                        </h1>

                        <div class="flex items-baseline gap-2 mb-space-md">
                            <span class="font-headline-xl text-primary font-bold tracking-tight"><?= rupiah($p['price']) ?></span>
                            <span class="font-body-md text-on-surface-variant">/ <?= htmlspecialchars($unit) ?></span>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 mb-space-lg">
                            <?php if ($tersedia): ?>
                                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-secondary-container text-on-secondary-container font-label-sm font-semibold">
                                    <span class="material-symbols-outlined text-[16px]">check_circle</span>
                                    Tersedia: <?= number_format($stock, 0, ',', '.') ?> <?= htmlspecialchars($unit) ?>
                                </div>
                            <?php else: ?>
                                <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-error-container text-on-error-container font-label-sm font-semibold">
                                    <span class="material-symbols-outlined text-[16px]">block</span>
                                    Stok habis
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Spesifikasi -->
                        <div class="bg-surface-container-low rounded-xl p-4 sm:p-5 mb-space-lg">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-y-3.5 gap-x-6">
                                <?php if (!empty($p['product_condition'])): ?>
                                    <div class="flex flex-col">
                                        <span class="font-label-sm text-on-surface-variant">Kondisi Produk</span>
                                        <span class="font-label-md text-on-surface font-semibold mt-0.5"><?= htmlspecialchars($p['product_condition']) ?></span>
                                    </div>
                                <?php endif; ?>
                                <div class="flex flex-col">
                                    <span class="font-label-sm text-on-surface-variant">Satuan Jual</span>
                                    <span class="font-label-md text-on-surface font-semibold mt-0.5"><?= htmlspecialchars($unit) ?></span>
                                </div>
                                <?php if ($lokasi !== ''): ?>
                                    <div class="flex flex-col">
                                        <span class="font-label-sm text-on-surface-variant">Lokasi Penjual</span>
                                        <span class="font-label-md text-on-surface font-semibold mt-0.5 flex items-center gap-1">
                                            <span class="material-symbols-outlined text-secondary text-[16px]">pin_drop</span>
                                            <?= htmlspecialchars($lokasi) ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                <?php foreach ($details as $d): ?>
                                    <div class="flex flex-col">
                                        <span class="font-label-sm text-on-surface-variant"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $d['attribute_name']))) ?></span>
                                        <span class="font-label-md text-on-surface font-semibold mt-0.5"><?= htmlspecialchars($d['attribute_value']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php if ($tersedia && $role === 'buyer'): ?>
                            <!-- Form tambah ke keranjang -->
                            <form method="post" action="<?= BASE_URL ?>/buyer/cart-add.php" id="form-cart">
                                <?= csrf_field() ?>
                                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">

                                <div class="bg-surface-container-lowest p-4 rounded-xl mb-space-md shadow-sm border border-outline-variant/30">
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                        <div>
                                            <label class="block font-label-md text-on-surface font-semibold mb-1" for="quantity-input">Atur Jumlah Pembelian</label>
                                            <p class="font-label-sm text-on-surface-variant">
                                                Minimal 1 <?= htmlspecialchars($unit) ?> &bull; Maksimal <?= number_format($stock, 0, ',', '.') ?> <?= htmlspecialchars($unit) ?>
                                            </p>
                                        </div>
                                        <div class="flex items-center gap-4">
                                            <div class="inline-flex items-center bg-surface-container-high rounded-lg p-1">
                                                <button type="button" id="btn-decrement" aria-label="Kurangi jumlah"
                                                        class="w-8 h-8 rounded-md bg-surface-container-lowest text-on-surface flex items-center justify-center hover:bg-surface-dim transition-colors active:scale-95 disabled:opacity-40 disabled:pointer-events-none">
                                                    <span class="material-symbols-outlined text-[16px]">remove</span>
                                                </button>
                                                <div class="flex items-center px-3">
                                                    <input type="number" name="quantity" id="quantity-input" value="1" min="1" max="<?= $stock ?>"
                                                           class="w-14 text-center bg-transparent font-headline-sm font-semibold text-primary focus:outline-none [-moz-appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                                                    <span class="font-body-sm text-on-surface-variant ml-1 font-medium"><?= htmlspecialchars($unit) ?></span>
                                                </div>
                                                <button type="button" id="btn-increment" aria-label="Tambah jumlah"
                                                        class="w-8 h-8 rounded-md bg-surface-container-lowest text-on-surface flex items-center justify-center hover:bg-surface-dim transition-colors active:scale-95 disabled:opacity-40 disabled:pointer-events-none">
                                                    <span class="material-symbols-outlined text-[16px]">add</span>
                                                </button>
                                            </div>
                                            <div class="text-right pl-2 sm:border-l sm:border-surface-container-highest">
                                                <div class="font-label-sm text-on-surface-variant">Estimasi Total</div>
                                                <div class="font-headline-sm font-bold text-primary" id="subtotal-display"><?= rupiah($p['price']) ?></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="bg-surface-container p-3.5 sm:p-4 rounded-xl flex items-start gap-3 mb-space-lg">
                                    <span class="material-symbols-outlined text-secondary text-[22px] shrink-0 mt-0.5">info</span>
                                    <p class="font-body-sm text-on-surface-variant leading-relaxed">
                                        <strong class="text-on-surface font-semibold">Catatan Pesanan:</strong>
                                        Satu keranjang hanya bisa berisi produk dari satu penjual.
                                    </p>
                                </div>

                                <button type="submit"
                                        class="w-full bg-primary hover:bg-secondary text-on-primary py-4 px-6 rounded-xl font-label-md font-semibold flex items-center justify-center gap-2 shadow-sm transition-all duration-200 active:scale-[0.99]">
                                    <span class="material-symbols-outlined text-[20px]">shopping_cart</span>
                                    <span>Tambah ke Keranjang</span>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <?php if (!$tersedia): ?>
                        <div class="rounded-xl bg-surface-container p-4 font-body-sm text-on-surface-variant">Produk ini sedang tidak tersedia untuk dipesan.</div>
                    <?php elseif ($role === null): ?>
                        <a href="<?= BASE_URL ?>/login.php"
                           class="w-full bg-primary hover:bg-secondary text-on-primary py-4 px-6 rounded-xl font-label-md font-semibold flex items-center justify-center gap-2 shadow-sm transition-colors">
                            <span class="material-symbols-outlined text-[20px]">login</span>
                            <span>Masuk untuk Memesan</span>
                        </a>
                    <?php elseif ($role !== 'buyer'): ?>
                        <div class="rounded-xl bg-surface-container p-4 font-body-sm text-on-surface-variant">
                            Hanya akun pembeli yang bisa memesan. Kamu masuk sebagai <?= $role === 'seller' ? 'penjual' : 'admin' ?>.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- Info penjual dan deskripsi -->
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-8 mt-space-lg">
            <div class="lg:col-span-5 bg-surface-container-lowest p-6 rounded-xl shadow-sm">
                <div class="flex items-center justify-between pb-space-md mb-space-md border-b border-surface-container-high">
                    <h2 class="font-headline-sm text-primary font-bold">Informasi Penjual</h2>
                    <?php if ($p['verification_status'] === 'verified'): ?>
                        <span class="font-label-sm text-secondary bg-secondary-fixed/40 px-2.5 py-1 rounded-full font-semibold">Terverifikasi</span>
                    <?php endif; ?>
                </div>
                <div class="flex items-start gap-4">
                    <div class="w-16 h-16 rounded-xl bg-primary-container flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-secondary-fixed text-[32px]">storefront</span>
                    </div>
                    <div class="min-w-0">
                        <div class="font-headline-sm text-primary font-bold truncate"><?= htmlspecialchars($p['store_name']) ?></div>
                        <?php if ($lokasi !== ''): ?>
                            <p class="font-body-sm text-on-surface-variant flex items-center gap-1 mt-1">
                                <span class="material-symbols-outlined text-outline text-[16px]">location_on</span>
                                <?= htmlspecialchars($lokasi) ?>
                            </p>
                        <?php endif; ?>
                        <p class="font-label-sm text-on-surface-variant mt-0.5">Bergabung: <?= $bergabung ?></p>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-7 bg-surface-container-lowest p-6 rounded-xl shadow-sm">
                <div class="flex items-center justify-between pb-space-md mb-space-md border-b border-surface-container-high">
                    <h2 class="font-headline-sm text-primary font-bold">Deskripsi Produk</h2>
                </div>
                <div class="font-body-md text-on-surface-variant leading-relaxed">
                    <?= nl2br(htmlspecialchars($p['description'])) ?>
                </div>
            </div>
        </section>
    </div>
</main>

<?php if ($tersedia && $role === 'buyer'): ?>
<script>
(function () {
    var harga = <?= json_encode((float) $p['price']) ?>;
    var maks  = <?= (int) $stock ?>;
    var input = document.getElementById('quantity-input');
    var sub   = document.getElementById('subtotal-display');
    var dec   = document.getElementById('btn-decrement');
    var inc   = document.getElementById('btn-increment');

    function rapikan() {
        var v = parseInt(input.value, 10);
        if (isNaN(v) || v < 1) { v = 1; }
        if (v > maks) { v = maks; }
        input.value = v;
        dec.disabled = v <= 1;
        inc.disabled = v >= maks;
        sub.textContent = 'Rp ' + (v * harga).toLocaleString('id-ID');
    }
    dec.addEventListener('click', function () { input.value = (parseInt(input.value, 10) || 1) - 1; rapikan(); });
    inc.addEventListener('click', function () { input.value = (parseInt(input.value, 10) || 0) + 1; rapikan(); });
    input.addEventListener('input', rapikan);
    rapikan();
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer-main.php'; ?>