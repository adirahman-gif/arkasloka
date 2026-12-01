<?php
// buyer/cart.php - Halaman keranjang buyer (desain Stitch)
// Fitur: lihat isi keranjang, ubah jumlah (+/-), hapus item, subtotal dan total.

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

// Hanya buyer yang boleh buka halaman ini
require_role(['buyer']);

$user_id = (int) $_SESSION['user_id'];

// ------------------------------------------------------------
// 1) PROSES AKSI (POST): kurang / tambah / hapus
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $aksi    = $_POST['aksi'] ?? '';
    $item_id = (int) ($_POST['item_id'] ?? 0);

    // Ambil item, sekaligus pastikan item ini milik keranjang user yang login
    $stmt = $conn->prepare(
        "SELECT ci.id, ci.quantity, p.stock
         FROM cart_items ci
         JOIN carts ca ON ca.id = ci.cart_id
         JOIN products p ON p.id = ci.product_id
         WHERE ci.id = ? AND ca.user_id = ?"
    );
    $stmt->bind_param('ii', $item_id, $user_id);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$item) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Item keranjang tidak ditemukan.'];
    } elseif ($aksi === 'hapus') {
        $stmt = $conn->prepare("DELETE FROM cart_items WHERE id = ?");
        $stmt->bind_param('i', $item_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Produk dikeluarkan dari keranjang.'];
    } elseif ($aksi === 'tambah' || $aksi === 'kurang') {
        $qty_baru = (int) $item['quantity'] + ($aksi === 'tambah' ? 1 : -1);

        if ($qty_baru < 1) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Jumlah minimal 1. Pakai tombol hapus untuk mengeluarkan produk.'];
        } elseif ($qty_baru > (int) $item['stock']) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Jumlah tidak boleh melebihi stok (' . (int) $item['stock'] . ').'];
        } else {
            $stmt = $conn->prepare("UPDATE cart_items SET quantity = ? WHERE id = ?");
            $stmt->bind_param('ii', $qty_baru, $item_id);
            $stmt->execute();
            $stmt->close();
        }
    }

    // Redirect supaya refresh browser tidak mengulang aksi
    header('Location: ' . BASE_URL . '/buyer/cart.php');
    exit;
}

// ------------------------------------------------------------
// 2) AMBIL DATA KERANJANG
// ------------------------------------------------------------
$stmt = $conn->prepare(
    "SELECT ci.id AS item_id, ci.quantity,
            p.id AS product_id, p.seller_id, p.product_name, p.slug, p.price,
            p.stock, p.unit, p.image, p.availability_status,
            c.category_name
     FROM carts ca
     JOIN cart_items ci ON ci.cart_id = ca.id
     JOIN products p ON p.id = ci.product_id
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE ca.user_id = ?
     ORDER BY ci.id ASC"
);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Info penjual (aturan: 1 keranjang = 1 penjual)
$penjual = null;
if (!empty($items)) {
    $seller_id = (int) $items[0]['seller_id'];
    $stmt = $conn->prepare(
        "SELECT u.name, sp.store_name, sp.city, sp.province, sp.verification_status
         FROM users u
         LEFT JOIN seller_profiles sp ON sp.user_id = u.id
         WHERE u.id = ?"
    );
    $stmt->bind_param('i', $seller_id);
    $stmt->execute();
    $penjual = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Hitung total. Hanya produk tersedia yang dihitung.
$total        = 0;
$ada_masalah  = false; // true kalau ada produk nonaktif/habis/melebihi stok
foreach ($items as $i => $it) {
    $stok   = (int) $it['stock'];
    $qty    = (int) $it['quantity'];
    $tersedia = ($it['availability_status'] === 'available' && $stok >= 1);
    $lebih    = ($tersedia && $qty > $stok);

    $items[$i]['tersedia'] = $tersedia;
    $items[$i]['lebih']    = $lebih;

    if (!$tersedia || $lebih) {
        $ada_masalah = true;
    }
    if ($tersedia) {
        $total += (float) $it['price'] * min($qty, $stok);
    }
}

// Helper kecil untuk escape output
$e = function ($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};

$page_title = 'Keranjang';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';

// Pesan sekali tampil (dibaca setelah navbar, supaya tidak dobel)
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<main class="w-full pt-20 bg-surface min-h-screen">
  <div class="w-full max-w-7xl mx-auto px-gutter py-space-xl">

    <!-- Breadcrumb dan judul -->
    <div class="mb-space-xl">
      <div class="flex items-center gap-space-xs font-label-sm text-on-surface-variant mb-space-sm">
        <a class="hover:text-primary transition-colors" href="<?= $e(BASE_URL) ?>/index.php">Beranda</a>
        <span class="material-symbols-outlined text-[16px] text-outline">chevron_right</span>
        <span class="text-on-surface font-medium">Keranjang</span>
      </div>
      <h1 class="font-headline-lg text-primary tracking-tight">Keranjang Belanja</h1>
      <p class="font-body-md text-on-surface-variant mt-1">Satu pesanan hanya untuk satu penjual.</p>
    </div>

    <?php if ($flash): ?>
      <div class="mb-space-lg px-space-md py-space-sm rounded-lg font-body-sm <?= ($flash['type'] ?? '') === 'success' ? 'bg-secondary-fixed text-on-secondary-fixed' : 'bg-error-container text-on-error-container' ?>">
        <?= $e($flash['msg'] ?? '') ?>
      </div>
    <?php endif; ?>

    <?php if (empty($items)): ?>
      <!-- Keranjang kosong -->
      <div class="bg-surface-container-lowest rounded-xl p-space-xl shadow-sm text-center">
        <span class="material-symbols-outlined text-outline text-[48px]">shopping_basket</span>
        <h2 class="font-headline-sm text-on-surface mt-space-sm">Keranjangmu masih kosong</h2>
        <p class="font-body-sm text-on-surface-variant mt-1">Yuk cari hasil tani yang kamu butuhkan.</p>
        <a href="<?= $e(BASE_URL) ?>/index.php"
           class="inline-flex items-center gap-space-xs mt-space-md px-space-lg py-space-sm bg-primary text-on-primary rounded-lg font-label-md hover:bg-primary-container transition-colors">
          Lihat Produk
        </a>
      </div>
    <?php else: ?>

      <div class="grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-start">

        <!-- Kolom kiri -->
        <div class="lg:col-span-7 xl:col-span-8 flex flex-col gap-space-lg">

          <!-- Kartu penjual -->
          <?php
            $nama_toko = $penjual['store_name'] ?? '';
            if ($nama_toko === '') { $nama_toko = $penjual['name'] ?? 'Penjual'; }
            $lokasi = trim(($penjual['city'] ?? '') . (!empty($penjual['province']) ? ', ' . $penjual['province'] : ''), ', ');
            $terverifikasi = (($penjual['verification_status'] ?? '') === 'verified');
          ?>
          <div class="bg-surface-container-lowest rounded-xl p-space-md shadow-sm">
            <div class="flex items-center gap-space-md">
              <div class="w-12 h-12 rounded-xl bg-primary-fixed flex items-center justify-center text-primary shrink-0">
                <span class="material-symbols-outlined text-[26px]">potted_plant</span>
              </div>
              <div>
                <div class="flex items-center gap-space-xs flex-wrap">
                  <span class="font-headline-sm text-primary font-semibold"><?= $e($nama_toko) ?></span>
                  <?php if ($terverifikasi): ?>
                    <span class="inline-flex items-center gap-1 bg-secondary-fixed text-on-secondary-fixed font-label-sm px-2.5 py-0.5 rounded-full font-medium">
                      <span class="material-symbols-outlined text-[14px]">check_circle</span>
                      Terverifikasi
                    </span>
                  <?php endif; ?>
                </div>
                <?php if ($lokasi !== ''): ?>
                  <p class="font-body-sm text-on-surface-variant mt-0.5"><?= $e($lokasi) ?></p>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <!-- Daftar produk -->
          <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
            <div class="flex items-center justify-between pb-space-md mb-space-md">
              <div class="flex items-center gap-space-xs">
                <span class="material-symbols-outlined text-primary text-[20px]">shopping_basket</span>
                <h2 class="font-headline-sm text-on-surface">Produk di Keranjang</h2>
              </div>
              <span class="font-label-sm text-on-surface-variant bg-surface-container px-space-sm py-1 rounded-md">
                <?= count($items) ?> produk
              </span>
            </div>

            <div class="space-y-space-lg">
              <?php foreach ($items as $it): ?>
                <?php
                  $qty   = (int) $it['quantity'];
                  $stok  = (int) $it['stock'];
                  $unit  = $it['unit'] !== '' ? $it['unit'] : 'unit';
                  $sub   = $it['tersedia'] ? (float) $it['price'] * min($qty, $stok) : 0;
                ?>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-space-md p-space-sm rounded-lg hover:bg-surface-container-low/40 transition-colors">

                  <div class="flex items-start sm:items-center gap-space-md">
                    <?php if (!empty($it['image'])): ?>
                      <img class="w-16 h-16 rounded-lg object-cover shrink-0 bg-surface-container"
                           src="<?= $e(BASE_URL) ?>/uploads/<?= $e($it['image']) ?>"
                           alt="<?= $e($it['product_name']) ?>">
                    <?php else: ?>
                      <div class="w-16 h-16 rounded-lg shrink-0 bg-surface-container flex items-center justify-center text-outline">
                        <span class="material-symbols-outlined">image</span>
                      </div>
                    <?php endif; ?>
                    <div>
                      <?php if (!empty($it['category_name'])): ?>
                        <div class="inline-block bg-secondary-fixed/50 text-secondary font-label-sm px-2 py-0.5 rounded-full mb-1">
                          <?= $e($it['category_name']) ?>
                        </div>
                      <?php endif; ?>
                      <h3 class="font-headline-sm text-body-md font-semibold text-on-surface">
                        <a href="<?= $e(BASE_URL) ?>/product-detail.php?slug=<?= $e($it['slug']) ?>" class="hover:text-primary">
                          <?= $e($it['product_name']) ?>
                        </a>
                      </h3>
                      <p class="font-body-sm text-on-surface-variant mt-0.5">
                        <?= $e(rupiah($it['price'])) ?> <span class="text-outline">/ <?= $e($unit) ?></span>
                      </p>
                      <?php if (!$it['tersedia']): ?>
                        <p class="font-label-sm text-error mt-1">Produk sedang tidak tersedia. Hapus dari keranjang.</p>
                      <?php elseif ($it['lebih']): ?>
                        <p class="font-label-sm text-error mt-1">Jumlah melebihi stok (sisa <?= $stok ?>). Kurangi jumlahnya.</p>
                      <?php endif; ?>
                    </div>
                  </div>

                  <!-- Satu form per item: tombol kurang / tambah / hapus -->
                  <form method="post" action="<?= $e(BASE_URL) ?>/buyer/cart.php"
                        class="flex items-center justify-between sm:justify-end gap-space-lg pt-space-xs sm:pt-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="item_id" value="<?= (int) $it['item_id'] ?>">

                    <div class="flex items-center bg-surface-container rounded-lg p-1">
                      <button type="submit" name="aksi" value="kurang" aria-label="Kurangi jumlah"
                              class="w-8 h-8 rounded-md flex items-center justify-center text-on-surface hover:bg-surface-container-high transition-colors">
                        <span class="material-symbols-outlined text-[18px]">remove</span>
                      </button>
                      <span class="w-10 text-center font-label-md text-on-surface font-semibold"><?= $qty ?></span>
                      <span class="text-on-surface-variant font-label-sm pr-1"><?= $e($unit) ?></span>
                      <button type="submit" name="aksi" value="tambah" aria-label="Tambah jumlah"
                              class="w-8 h-8 rounded-md flex items-center justify-center text-on-surface hover:bg-surface-container-high transition-colors">
                        <span class="material-symbols-outlined text-[18px]">add</span>
                      </button>
                    </div>

                    <div class="flex items-center gap-space-md min-w-[130px] justify-end">
                      <div class="text-right">
                        <span class="block font-label-sm text-on-surface-variant text-[11px]">Subtotal</span>
                        <span class="font-headline-sm text-body-lg font-semibold text-primary"><?= $e(rupiah($sub)) ?></span>
                      </div>
                      <button type="submit" name="aksi" value="hapus" title="Hapus produk"
                              onclick="return confirm('Hapus produk ini dari keranjang?');"
                              class="w-9 h-9 rounded-lg flex items-center justify-center text-error hover:bg-error-container hover:text-on-error-container transition-colors">
                        <span class="material-symbols-outlined text-[20px]">delete_outline</span>
                      </button>
                    </div>
                  </form>

                </div>
              <?php endforeach; ?>
            </div>

            <div class="mt-space-lg pt-space-md flex justify-end">
              <a class="inline-flex items-center gap-1.5 px-space-md py-space-sm rounded-lg text-primary font-label-md hover:bg-surface-container-high transition-colors font-medium"
                 href="<?= $e(BASE_URL) ?>/index.php">
                <span class="material-symbols-outlined text-[18px]">add_circle</span>
                <span>Tambah Produk Lain</span>
              </a>
            </div>
          </div>
        </div>

        <!-- Kolom kanan: ringkasan -->
        <div class="lg:col-span-5 xl:col-span-4">
          <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm sticky top-24">
            <div class="flex items-center justify-between pb-space-sm mb-space-md">
              <h2 class="font-headline-sm text-primary">Ringkasan Pesanan</h2>
              <span class="material-symbols-outlined text-outline text-[20px]">receipt_long</span>
            </div>

            <div class="space-y-space-sm mb-space-md text-on-surface-variant font-body-sm">
              <div class="flex justify-between items-center">
                <span>Subtotal Produk (<?= count($items) ?> produk)</span>
                <span class="font-headline-md text-primary font-bold whitespace-nowrap"><?= $e(rupiah($total)) ?></span>
              </div>
            </div>

            <div class="w-full h-px bg-surface-container-high my-space-md"></div>

            <div class="flex justify-between items-baseline mb-space-lg">
              <div>
                <span class="font-headline-sm text-on-surface font-semibold block">Total</span>
                <span class="font-label-sm text-on-surface-variant text-[11px] block">Belum termasuk ongkos kirim</span>
              </div>
              <span class="font-headline-lg text-primary font-bold"><?= $e(rupiah($total)) ?></span>
            </div>

            <?php if ($ada_masalah): ?>
              <div class="w-full py-4 bg-surface-container text-outline rounded-xl font-headline-sm text-body-lg font-semibold text-center cursor-not-allowed">
                Perbaiki keranjang dulu
              </div>
              <p class="font-label-sm text-error mt-space-sm">Ada produk yang tidak tersedia atau melebihi stok.</p>
            <?php else: ?>
              <a href="<?= $e(BASE_URL) ?>/buyer/checkout.php"
                 class="w-full py-4 bg-primary text-on-primary rounded-xl font-headline-sm text-body-lg font-semibold hover:bg-primary-container transition-all flex items-center justify-center gap-space-sm shadow-md">
                <span>Lanjut ke Checkout</span>
                <span class="material-symbols-outlined text-[20px]">arrow_forward</span>
              </a>
            <?php endif; ?>
          </div>
        </div>

      </div>
    <?php endif; ?>

  </div>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>