<?php
// buyer/checkout.php - Checkout buyer (desain Stitch)
// Alur: isi form pengiriman -> buat pesanan dalam DATABASE TRANSACTION.
// Aturan: 1 checkout = 1 penjual, jumlah tidak boleh melebihi stok,
// harga disimpan sebagai snapshot di order_items.

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role(['buyer']);

$user_id = (int) $_SESSION['user_id'];

// Helper escape output
$e = function ($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};

$error = '';
$val = ['nama' => '', 'telepon' => '', 'alamat' => '', 'catatan' => ''];

// ------------------------------------------------------------
// 0) Mode sukses: ?selesai=NOMOR_PESANAN (hanya pesanan milik sendiri)
// ------------------------------------------------------------
$pesanan_selesai = null;
$selesai = trim($_GET['selesai'] ?? '');
if ($selesai !== '') {
    $stmt = $conn->prepare(
        "SELECT order_number, total_price FROM orders WHERE order_number = ? AND buyer_id = ?"
    );
    $stmt->bind_param('si', $selesai, $user_id);
    $stmt->execute();
    $pesanan_selesai = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// ------------------------------------------------------------
// 1) Isi awal form dari data akun
// ------------------------------------------------------------
if (!$pesanan_selesai) {
    $stmt = $conn->prepare("SELECT name, phone FROM users WHERE id = ?");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $akun = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $val['nama']    = $akun['name'] ?? '';
    $val['telepon'] = $akun['phone'] ?? '';
}

// ------------------------------------------------------------
// 2) PROSES CHECKOUT (POST)
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$pesanan_selesai) {
    csrf_check();

    $val['nama']    = trim($_POST['nama'] ?? '');
    $val['telepon'] = trim($_POST['telepon'] ?? '');
    $val['alamat']  = trim($_POST['alamat'] ?? '');
    $val['catatan'] = trim($_POST['catatan'] ?? '');

    // Validasi form
    if ($val['nama'] === '' || mb_strlen($val['nama']) > 100) {
        $error = 'Nama penerima wajib diisi (maksimal 100 karakter).';
    } elseif (!preg_match('/^[0-9+\-\s]{8,20}$/', $val['telepon'])) {
        $error = 'Nomor WhatsApp tidak valid. Gunakan angka, contoh 081234567890.';
    } elseif (mb_strlen($val['alamat']) < 10 || mb_strlen($val['alamat']) > 500) {
        $error = 'Alamat pengiriman wajib diisi lengkap (10 sampai 500 karakter).';
    } elseif (mb_strlen($val['catatan']) > 200) {
        $error = 'Catatan maksimal 200 karakter.';
    }

    if ($error === '') {
        try {
            $conn->begin_transaction();

            // a) Ambil isi keranjang + KUNCI baris produk (FOR UPDATE)
            $stmt = $conn->prepare(
                "SELECT ca.id AS cart_id, ci.product_id, ci.quantity,
                        p.seller_id, p.product_name, p.price, p.stock, p.unit,
                        p.availability_status
                 FROM carts ca
                 JOIN cart_items ci ON ci.cart_id = ca.id
                 JOIN products p ON p.id = ci.product_id
                 WHERE ca.user_id = ?
                 ORDER BY ci.id ASC
                 FOR UPDATE"
            );
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            if (empty($rows)) {
                throw new InvalidArgumentException('Keranjang kosong.');
            }

            // b) Validasi: satu penjual, produk tersedia, jumlah <= stok
            $seller_id = (int) $rows[0]['seller_id'];
            $cart_id   = (int) $rows[0]['cart_id'];
            $total     = 0.0;

            foreach ($rows as $r) {
                if ((int) $r['seller_id'] !== $seller_id) {
                    throw new InvalidArgumentException('Keranjang berisi produk dari lebih dari satu penjual.');
                }
                if ($r['availability_status'] !== 'available' || (int) $r['stock'] < 1) {
                    throw new InvalidArgumentException('Produk "' . $r['product_name'] . '" sudah tidak tersedia. Hapus dari keranjang.');
                }
                if ((int) $r['quantity'] > (int) $r['stock']) {
                    throw new InvalidArgumentException('Jumlah "' . $r['product_name'] . '" melebihi stok (sisa ' . (int) $r['stock'] . ').');
                }
                $total += (float) $r['price'] * (int) $r['quantity'];
            }

            // c) Susun teks alamat (nama + WhatsApp + alamat + catatan)
            $teks_alamat = "Penerima: " . $val['nama'] . "\n"
                         . "WhatsApp: " . $val['telepon'] . "\n"
                         . "Alamat: " . $val['alamat'];
            if ($val['catatan'] !== '') {
                $teks_alamat .= "\nCatatan: " . $val['catatan'];
            }

            // d) Buat pesanan
            $order_number = 'ARK-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $stmt = $conn->prepare(
                "INSERT INTO orders (buyer_id, seller_id, order_number, total_price, shipping_address, order_status)
                 VALUES (?, ?, ?, ?, ?, 'pending')"
            );
            $stmt->bind_param('iisds', $user_id, $seller_id, $order_number, $total, $teks_alamat);
            $stmt->execute();
            $order_id = (int) $conn->insert_id;
            $stmt->close();

            // e) Isi order_items (snapshot) + kurangi stok
            $stmt_item = $conn->prepare(
                "INSERT INTO order_items (order_id, product_id, product_name, price, quantity, unit, subtotal)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt_stok = $conn->prepare(
                "UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?"
            );
            // Kalau stok jadi 0, tandai produk "Stok habis" (produk nonaktif tidak disentuh)
            $stmt_habis = $conn->prepare(
                "UPDATE products SET availability_status = 'out_of_stock'
                 WHERE id = ? AND stock = 0 AND availability_status = 'available'"
            );

            foreach ($rows as $r) {
                $pid      = (int) $r['product_id'];
                $qty      = (int) $r['quantity'];
                $harga    = (float) $r['price'];
                $nama_p   = $r['product_name'];
                $unit     = (string) $r['unit'];
                $subtotal = $harga * $qty;

                $stmt_item->bind_param('iisdisd', $order_id, $pid, $nama_p, $harga, $qty, $unit, $subtotal);
                $stmt_item->execute();

                $stmt_stok->bind_param('iii', $qty, $pid, $qty);
                $stmt_stok->execute();
                if ($stmt_stok->affected_rows !== 1) {
                    throw new InvalidArgumentException('Stok "' . $nama_p . '" tidak cukup. Coba lagi.');
                }

                // Sinkronkan status produk kalau stok habis
                $stmt_habis->bind_param('i', $pid);
                $stmt_habis->execute();
            }
            $stmt_item->close();
            $stmt_stok->close();
            $stmt_habis->close();

            // f) Catat riwayat status awal
            $stmt = $conn->prepare(
                "INSERT INTO order_status_history (order_id, status, notes) VALUES (?, 'pending', 'Pesanan dibuat oleh pembeli')"
            );
            $stmt->bind_param('i', $order_id);
            $stmt->execute();
            $stmt->close();

            // g) Kosongkan keranjang
            $stmt = $conn->prepare("DELETE FROM cart_items WHERE cart_id = ?");
            $stmt->bind_param('i', $cart_id);
            $stmt->execute();
            $stmt->close();

            // Semua berhasil -> simpan permanen
            $conn->commit();

            header('Location: ' . BASE_URL . '/buyer/checkout.php?selesai=' . urlencode($order_number));
            exit;

        } catch (InvalidArgumentException $ex) {
            // Pesan aman untuk ditampilkan ke pembeli
            $conn->rollback();
            $error = $ex->getMessage();
        } catch (Throwable $ex) {
            // Error teknis: batalkan semua, catat di log, tampilkan pesan umum
            $conn->rollback();
            error_log('Checkout gagal: ' . $ex->getMessage());
            $error = 'Terjadi kesalahan saat membuat pesanan. Coba lagi sebentar.';
        }
    }
}

// ------------------------------------------------------------
// 3) Ambil data keranjang untuk ditampilkan (mode form)
// ------------------------------------------------------------
$items = [];
$penjual = null;
$total_tampil = 0;

if (!$pesanan_selesai) {
    $stmt = $conn->prepare(
        "SELECT ci.quantity, p.seller_id, p.product_name, p.price, p.stock,
                p.unit, p.availability_status
         FROM carts ca
         JOIN cart_items ci ON ci.cart_id = ca.id
         JOIN products p ON p.id = ci.product_id
         WHERE ca.user_id = ?
         ORDER BY ci.id ASC"
    );
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Keranjang kosong -> balik ke halaman keranjang
    if (empty($items)) {
        header('Location: ' . BASE_URL . '/buyer/cart.php');
        exit;
    }

    // Ada produk bermasalah -> balik ke keranjang untuk diperbaiki
    foreach ($items as $it) {
        if ($it['availability_status'] !== 'available'
            || (int) $it['stock'] < 1
            || (int) $it['quantity'] > (int) $it['stock']) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Ada produk yang tidak tersedia atau melebihi stok. Perbaiki keranjang dulu.'];
            header('Location: ' . BASE_URL . '/buyer/cart.php');
            exit;
        }
        $total_tampil += (float) $it['price'] * (int) $it['quantity'];
    }

    // Info penjual
    $stmt = $conn->prepare(
        "SELECT u.name, sp.store_name
         FROM users u
         LEFT JOIN seller_profiles sp ON sp.user_id = u.id
         WHERE u.id = ?"
    );
    $sid = (int) $items[0]['seller_id'];
    $stmt->bind_param('i', $sid);
    $stmt->execute();
    $penjual = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$nama_toko = '';
if ($penjual) {
    $nama_toko = $penjual['store_name'] ?? '';
    if ($nama_toko === '') { $nama_toko = $penjual['name'] ?? 'Penjual'; }
}

$page_title = 'Checkout';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>
<main class="w-full pt-20 bg-surface min-h-screen">
  <div class="w-full max-w-7xl mx-auto px-gutter py-space-xl">

<?php if ($pesanan_selesai): ?>

    <!-- Tampilan sukses -->
    <div class="max-w-xl mx-auto bg-surface-container-lowest rounded-xl p-space-xl shadow-sm text-center">
      <span class="material-symbols-outlined text-secondary text-[56px]">task_alt</span>
      <h1 class="font-headline-md text-primary mt-space-sm">Pesanan berhasil dibuat</h1>
      <p class="font-body-md text-on-surface-variant mt-1">Nomor pesananmu:</p>
      <p class="font-headline-sm text-on-surface font-semibold mt-1"><?= $e($pesanan_selesai['order_number']) ?></p>
      <p class="font-body-sm text-on-surface-variant mt-space-sm">
        Total: <?= $e(rupiah($pesanan_selesai['total_price'])) ?> (belum termasuk ongkos kirim)
      </p>
      <div class="flex flex-col sm:flex-row items-center justify-center gap-space-sm mt-space-lg">
        <a href="<?= $e(BASE_URL) ?>/buyer/order-detail.php?no=<?= urlencode($pesanan_selesai['order_number']) ?>"
           class="inline-flex items-center gap-space-xs px-space-lg py-space-sm bg-primary text-on-primary rounded-lg font-label-md hover:bg-primary-container transition-colors">
          Lihat Pesanan Saya
        </a>
        <a href="<?= $e(BASE_URL) ?>/index.php"
           class="inline-flex items-center gap-space-xs px-space-lg py-space-sm text-primary rounded-lg font-label-md hover:bg-surface-container-high transition-colors">
          Kembali ke Beranda
        </a>
      </div>
    </div>

<?php else: ?>

    <!-- Breadcrumb dan judul -->
    <div class="mb-space-xl">
      <div class="flex items-center gap-space-xs font-label-sm text-on-surface-variant mb-space-sm">
        <a class="hover:text-primary transition-colors" href="<?= $e(BASE_URL) ?>/index.php">Beranda</a>
        <span class="material-symbols-outlined text-[16px] text-outline">chevron_right</span>
        <a class="hover:text-primary transition-colors" href="<?= $e(BASE_URL) ?>/buyer/cart.php">Keranjang</a>
        <span class="material-symbols-outlined text-[16px] text-outline">chevron_right</span>
        <span class="text-on-surface font-medium">Checkout</span>
      </div>
      <h1 class="font-headline-lg text-primary tracking-tight">Checkout</h1>
      <p class="font-body-md text-on-surface-variant mt-1">Lengkapi data pengiriman untuk pesanan dari <?= $e($nama_toko) ?>.</p>
    </div>

    <?php if ($error !== ''): ?>
      <div class="mb-space-lg px-space-md py-space-sm rounded-lg font-body-sm bg-error-container text-on-error-container">
        <?= $e($error) ?>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= $e(BASE_URL) ?>/buyer/checkout.php"
          class="grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-start">
      <?= csrf_field() ?>

      <!-- Kolom kiri: form pengiriman -->
      <div class="lg:col-span-7 xl:col-span-8">
        <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
          <div class="flex items-center gap-space-sm mb-space-lg">
            <span class="material-symbols-outlined text-primary text-[22px]">local_shipping</span>
            <div>
              <h2 class="font-headline-sm text-on-surface">Informasi Pengiriman</h2>
              <p class="font-body-sm text-on-surface-variant">Lengkapi detail penerima.</p>
            </div>
          </div>

          <div class="space-y-space-md">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
              <div class="space-y-1.5">
                <label class="block font-label-md text-on-surface font-medium" for="nama">
                  Nama Penerima <span class="text-error">*</span>
                </label>
                <input id="nama" name="nama" type="text" required maxlength="100"
                       value="<?= $e($val['nama']) ?>" placeholder="cth. Budi Santoso"
                       class="w-full px-space-md py-2.5 bg-surface-container-low/30 rounded-lg font-body-sm text-on-surface placeholder:text-outline focus:outline-none focus:ring-2 focus:ring-secondary/40 transition-all">
              </div>
              <div class="space-y-1.5">
                <label class="block font-label-md text-on-surface font-medium" for="telepon">
                  Nomor WhatsApp Aktif <span class="text-error">*</span>
                </label>
                <input id="telepon" name="telepon" type="tel" required maxlength="20"
                       value="<?= $e($val['telepon']) ?>" placeholder="cth. 081234567890"
                       class="w-full px-space-md py-2.5 bg-surface-container-low/30 rounded-lg font-body-sm text-on-surface placeholder:text-outline focus:outline-none focus:ring-2 focus:ring-secondary/40 transition-all">
                <p class="font-label-sm text-on-surface-variant text-[11px]">Dipakai penjual untuk menghubungimu.</p>
              </div>
            </div>

            <div class="space-y-1.5">
              <label class="block font-label-md text-on-surface font-medium" for="alamat">
                Alamat Lengkap Pengiriman <span class="text-error">*</span>
              </label>
              <textarea id="alamat" name="alamat" rows="3" required maxlength="500"
                        placeholder="Nama jalan, nomor rumah, RT/RW, kelurahan, kecamatan, patokan jalan..."
                        class="w-full px-space-md py-2.5 bg-surface-container-low/30 rounded-lg font-body-sm text-on-surface placeholder:text-outline focus:outline-none focus:ring-2 focus:ring-secondary/40 transition-all resize-y"><?= $e($val['alamat']) ?></textarea>
            </div>

            <div class="space-y-1.5">
              <label class="block font-label-md text-on-surface font-medium" for="catatan">
                Catatan untuk Penjual (Opsional)
              </label>
              <input id="catatan" name="catatan" type="text" maxlength="200"
                     value="<?= $e($val['catatan']) ?>" placeholder="Contoh: Kemas dalam kantong terpisah"
                     class="w-full px-space-md py-2.5 bg-surface-container-low/30 rounded-lg font-body-sm text-on-surface placeholder:text-outline focus:outline-none focus:ring-2 focus:ring-secondary/40 transition-all">
            </div>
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

          <div class="space-y-space-sm mb-space-md font-body-sm">
            <?php foreach ($items as $it): ?>
              <div class="flex justify-between gap-space-sm">
                <span class="text-on-surface-variant">
                  <?= $e($it['product_name']) ?>
                  <span class="text-outline">x <?= (int) $it['quantity'] ?> <?= $e($it['unit']) ?></span>
                </span>
                <span class="font-medium text-on-surface shrink-0">
                  <?= $e(rupiah((float) $it['price'] * (int) $it['quantity'])) ?>
                </span>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="w-full h-px bg-surface-container-high my-space-md"></div>

          <div class="flex justify-between items-baseline mb-space-lg">
            <div>
              <span class="font-headline-sm text-on-surface font-semibold block">Total</span>
              <span class="font-label-sm text-on-surface-variant text-[11px] block">Belum termasuk ongkos kirim</span>
            </div>
            <span class="font-headline-md text-primary font-bold whitespace-nowrap"><?= $e(rupiah($total_tampil)) ?></span>
          </div>

          <button type="submit"
                  class="w-full py-4 bg-primary text-on-primary rounded-xl font-headline-sm text-body-lg font-semibold hover:bg-primary-container transition-all flex items-center justify-center gap-space-sm shadow-md active:scale-[0.99]">
            <span>Buat Pesanan</span>
            <span class="material-symbols-outlined text-[20px]">arrow_forward</span>
          </button>
          <a href="<?= $e(BASE_URL) ?>/buyer/cart.php"
             class="block text-center mt-space-md font-label-md text-primary hover:underline">
            Kembali ke keranjang
          </a>
        </div>
      </div>
    </form>

<?php endif; ?>

  </div>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>