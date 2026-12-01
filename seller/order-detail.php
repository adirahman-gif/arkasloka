<?php
// seller/order-detail.php - Detail pesanan masuk + ubah status (seller)
// Query selalu disaring dengan seller_id. Ubah status dalam DATABASE TRANSACTION.
// Batal = stok dikembalikan, produk "Stok habis" kembali "Aktif" kalau stok > 0.

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role(['seller']);

$user_id = (int) $_SESSION['user_id'];

// Helper escape output
$e = function ($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
};

// Label dan warna badge untuk tiap status
$label_status = [
    'pending'    => ['Menunggu konfirmasi', 'bg-tertiary-fixed text-tertiary'],
    'confirmed'  => ['Dikonfirmasi',        'bg-secondary-fixed text-on-secondary-fixed'],
    'processing' => ['Diproses',            'bg-secondary-fixed text-on-secondary-fixed'],
    'shipped'    => ['Dikirim',             'bg-primary-fixed text-primary'],
    'completed'  => ['Selesai',             'bg-primary-container text-on-primary'],
    'cancelled'  => ['Dibatalkan',          'bg-error-container text-on-error-container'],
];

// Aturan perpindahan status (tidak boleh loncat). completed/cancelled = final.
$transisi = [
    'pending'    => ['confirmed', 'cancelled'],
    'confirmed'  => ['processing', 'cancelled'],
    'processing' => ['shipped', 'cancelled'],
    'shipped'    => ['completed'],
    'completed'  => [],
    'cancelled'  => [],
];

// Teks tombol dan gaya untuk tiap status tujuan
$tombol = [
    'confirmed'  => ['Konfirmasi Pesanan', 'bg-primary text-on-primary hover:bg-primary-container'],
    'processing' => ['Mulai Proses',       'bg-primary text-on-primary hover:bg-primary-container'],
    'shipped'    => ['Tandai Dikirim',     'bg-primary text-on-primary hover:bg-primary-container'],
    'completed'  => ['Tandai Selesai',     'bg-primary text-on-primary hover:bg-primary-container'],
    'cancelled'  => ['Batalkan Pesanan',   'bg-error-container text-on-error-container hover:opacity-80'],
];

$no = trim($_GET['no'] ?? ($_POST['no'] ?? ''));

// ------------------------------------------------------------
// 1) PROSES UBAH STATUS (POST)
// ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $no !== '') {
    csrf_check();

    $tujuan  = $_POST['status_baru'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');

    if (mb_strlen($catatan) > 200) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Catatan maksimal 200 karakter.'];
    } elseif (!isset($label_status[$tujuan])) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Status tujuan tidak valid.'];
    } else {
        try {
            $conn->begin_transaction();

            // Kunci pesanan milik seller ini, baca status terbaru
            $stmt = $conn->prepare(
                "SELECT id, order_status FROM orders
                 WHERE order_number = ? AND seller_id = ?
                 FOR UPDATE"
            );
            $stmt->bind_param('si', $no, $user_id);
            $stmt->execute();
            $o = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$o) {
                throw new InvalidArgumentException('Pesanan tidak ditemukan.');
            }
            $order_id = (int) $o['id'];

            // Cek aturan perpindahan di server
            if (!in_array($tujuan, $transisi[$o['order_status']] ?? [], true)) {
                throw new InvalidArgumentException('Perubahan status tidak diizinkan dari status saat ini.');
            }

            // Ubah status
            $stmt = $conn->prepare("UPDATE orders SET order_status = ? WHERE id = ?");
            $stmt->bind_param('si', $tujuan, $order_id);
            $stmt->execute();
            $stmt->close();

            // Kalau batal: kembalikan stok (hanya produk yang masih ada)
            if ($tujuan === 'cancelled') {
                $stmt = $conn->prepare(
                    "SELECT product_id, quantity FROM order_items
                     WHERE order_id = ? AND product_id IS NOT NULL"
                );
                $stmt->bind_param('i', $order_id);
                $stmt->execute();
                $baris = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();

                $stmt = $conn->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
                // Produk yang tadinya "Stok habis" kembali "Aktif" kalau stok sudah > 0 (nonaktif tidak disentuh)
                $stmt_aktif = $conn->prepare(
                    "UPDATE products SET availability_status = 'available'
                     WHERE id = ? AND stock > 0 AND availability_status = 'out_of_stock'"
                );
                foreach ($baris as $b) {
                    $q = (int) $b['quantity'];
                    $p = (int) $b['product_id'];
                    $stmt->bind_param('ii', $q, $p);
                    $stmt->execute();

                    // Sinkronkan status produk setelah stok balik
                    $stmt_aktif->bind_param('i', $p);
                    $stmt_aktif->execute();
                }
                $stmt->close();
                $stmt_aktif->close();
            }

            // Catat riwayat
            $catatan_db = $catatan;
            if ($tujuan === 'cancelled') {
                $catatan_db = trim('Dibatalkan oleh penjual, stok dikembalikan. ' . $catatan);
            } elseif ($catatan_db === '') {
                $catatan_db = 'Status diubah oleh penjual';
            }
            $stmt = $conn->prepare(
                "INSERT INTO order_status_history (order_id, status, notes) VALUES (?, ?, ?)"
            );
            $stmt->bind_param('iss', $order_id, $tujuan, $catatan_db);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Status pesanan diubah menjadi "' . $label_status[$tujuan][0] . '".'];

        } catch (InvalidArgumentException $ex) {
            $conn->rollback();
            $_SESSION['flash'] = ['type' => 'error', 'msg' => $ex->getMessage()];
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('Ubah status gagal: ' . $ex->getMessage());
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Terjadi kesalahan saat mengubah status. Coba lagi.'];
        }
    }

    // Redirect supaya refresh tidak mengulang aksi
    header('Location: ' . BASE_URL . '/seller/order-detail.php?no=' . urlencode($no));
    exit;
}

// ------------------------------------------------------------
// 2) AMBIL DATA PESANAN (hanya milik seller ini)
// ------------------------------------------------------------
$order   = null;
$items   = [];
$riwayat = [];

if ($no !== '') {
    $stmt = $conn->prepare(
        "SELECT o.id, o.order_number, o.total_price, o.shipping_address,
                o.order_status, o.created_at, u.name AS nama_pembeli
         FROM orders o
         JOIN users u ON u.id = o.buyer_id
         WHERE o.order_number = ? AND o.seller_id = ?"
    );
    $stmt->bind_param('si', $no, $user_id);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if ($order) {
    $order_id = (int) $order['id'];

    $stmt = $conn->prepare(
        "SELECT product_name, price, quantity, unit, subtotal
         FROM order_items WHERE order_id = ? ORDER BY id ASC"
    );
    $stmt->bind_param('i', $order_id);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT status, notes, created_at
         FROM order_status_history WHERE order_id = ? ORDER BY id ASC"
    );
    $stmt->bind_param('i', $order_id);
    $stmt->execute();
    $riwayat = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    http_response_code(404);
}

// Pesan sekali tampil
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$page_title = 'Detail Pesanan Masuk';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>
<main class="w-full pt-20 bg-surface min-h-screen">
  <div class="w-full max-w-7xl mx-auto px-gutter py-space-xl">

<?php if (!$order): ?>

    <div class="max-w-xl mx-auto bg-surface-container-lowest rounded-xl p-space-xl shadow-sm text-center">
      <span class="material-symbols-outlined text-outline text-[48px]">search_off</span>
      <h1 class="font-headline-sm text-on-surface mt-space-sm">Pesanan tidak ditemukan</h1>
      <p class="font-body-sm text-on-surface-variant mt-1">Nomor pesanan salah atau pesanan ini bukan untuk tokomu.</p>
      <a href="<?= $e(BASE_URL) ?>/seller/orders.php"
         class="inline-flex items-center gap-space-xs mt-space-md px-space-lg py-space-sm bg-primary text-on-primary rounded-lg font-label-md hover:bg-primary-container transition-colors">
        Kembali ke Pesanan Masuk
      </a>
    </div>

<?php else: ?>
    <?php
      $st      = $label_status[$order['order_status']] ?? [$order['order_status'], 'bg-surface-container text-on-surface-variant'];
      $tgl     = date('d/m/Y H:i', strtotime($order['created_at']));
      $pilihan = $transisi[$order['order_status']] ?? [];
    ?>

    <div class="mb-space-lg">
      <div class="flex items-center gap-space-xs font-label-sm text-on-surface-variant mb-space-sm">
        <a class="hover:text-primary transition-colors" href="<?= $e(BASE_URL) ?>/seller/dashboard.php">Dashboard</a>
        <span class="material-symbols-outlined text-[16px] text-outline">chevron_right</span>
        <a class="hover:text-primary transition-colors" href="<?= $e(BASE_URL) ?>/seller/orders.php">Pesanan Masuk</a>
        <span class="material-symbols-outlined text-[16px] text-outline">chevron_right</span>
        <span class="text-on-surface font-medium"><?= $e($order['order_number']) ?></span>
      </div>
      <div class="flex items-center gap-space-sm flex-wrap">
        <h1 class="font-headline-lg text-primary tracking-tight"><?= $e($order['order_number']) ?></h1>
        <span class="inline-block font-label-sm px-2.5 py-0.5 rounded-full font-medium <?= $e($st[1]) ?>">
          <?= $e($st[0]) ?>
        </span>
      </div>
      <p class="font-body-md text-on-surface-variant mt-1">
        Dibuat <?= $e($tgl) ?> &middot; Pembeli: <?= $e($order['nama_pembeli']) ?>
      </p>
    </div>

    <?php if ($flash): ?>
      <div class="mb-space-lg px-space-md py-space-sm rounded-lg font-body-sm <?= ($flash['type'] ?? '') === 'success' ? 'bg-secondary-fixed text-on-secondary-fixed' : 'bg-error-container text-on-error-container' ?>">
        <?= $e($flash['msg'] ?? '') ?>
      </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-start">

      <!-- Kolom kiri: item dan alamat -->
      <div class="lg:col-span-7 xl:col-span-8 flex flex-col gap-space-lg">

        <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
          <div class="flex items-center gap-space-xs mb-space-md">
            <span class="material-symbols-outlined text-primary text-[20px]">shopping_basket</span>
            <h2 class="font-headline-sm text-on-surface">Produk yang Dipesan</h2>
          </div>
          <div class="divide-y divide-surface-container-high">
            <?php foreach ($items as $it): ?>
              <div class="flex items-center justify-between gap-space-md py-space-md">
                <div>
                  <p class="font-headline-sm text-body-md font-semibold text-on-surface"><?= $e($it['product_name']) ?></p>
                  <p class="font-body-sm text-on-surface-variant mt-0.5">
                    <?= $e(rupiah($it['price'])) ?> / <?= $e($it['unit']) ?> x <?= (int) $it['quantity'] ?>
                  </p>
                </div>
                <span class="font-headline-sm text-body-lg font-semibold text-primary whitespace-nowrap">
                  <?= $e(rupiah($it['subtotal'])) ?>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
          <div class="flex items-center gap-space-xs mb-space-md">
            <span class="material-symbols-outlined text-primary text-[20px]">local_shipping</span>
            <h2 class="font-headline-sm text-on-surface">Data Pengiriman</h2>
          </div>
          <p class="font-body-sm text-on-surface leading-relaxed"><?= nl2br($e($order['shipping_address'])) ?></p>
        </div>
      </div>

      <!-- Kolom kanan: total, ubah status, riwayat -->
      <div class="lg:col-span-5 xl:col-span-4 flex flex-col gap-space-lg">

        <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
          <h2 class="font-headline-sm text-primary mb-space-md">Ringkasan</h2>
          <div class="flex justify-between items-baseline">
            <div>
              <span class="font-headline-sm text-on-surface font-semibold block">Total</span>
              <span class="font-label-sm text-on-surface-variant text-[11px] block">Belum termasuk ongkos kirim</span>
            </div>
            <span class="font-headline-md text-primary font-bold whitespace-nowrap"><?= $e(rupiah($order['total_price'])) ?></span>
          </div>
        </div>

        <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
          <h2 class="font-headline-sm text-primary mb-space-md">Ubah Status</h2>
          <?php if (empty($pilihan)): ?>
            <p class="font-body-sm text-on-surface-variant">Pesanan ini sudah final, statusnya tidak bisa diubah lagi.</p>
          <?php else: ?>
            <form method="post" action="<?= $e(BASE_URL) ?>/seller/order-detail.php" class="flex flex-col gap-space-sm">
              <?= csrf_field() ?>
              <input type="hidden" name="no" value="<?= $e($order['order_number']) ?>">

              <label class="font-label-md text-on-surface font-medium" for="catatan">Catatan (opsional)</label>
              <input id="catatan" name="catatan" type="text" maxlength="200"
                     placeholder="Contoh: Dikirim besok pagi"
                     class="w-full px-space-md py-2.5 bg-surface-container-low/30 rounded-lg font-body-sm text-on-surface placeholder:text-outline focus:outline-none focus:ring-2 focus:ring-secondary/40 transition-all">

              <?php foreach ($pilihan as $kode): ?>
                <?php
                  $batal = ($kode === 'cancelled');
                  $konfirm = $batal
                      ? "return confirm('Batalkan pesanan ini? Stok produk akan dikembalikan.');"
                      : "return confirm('Ubah status pesanan?');";
                ?>
                <button type="submit" name="status_baru" value="<?= $e($kode) ?>"
                        onclick="<?= $e($konfirm) ?>"
                        class="w-full py-3 rounded-xl font-label-md font-semibold transition-all <?= $e($tombol[$kode][1]) ?>">
                  <?= $e($tombol[$kode][0]) ?>
                </button>
              <?php endforeach; ?>
            </form>
          <?php endif; ?>
        </div>

        <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm">
          <h2 class="font-headline-sm text-primary mb-space-md">Riwayat Status</h2>
          <?php if (empty($riwayat)): ?>
            <p class="font-body-sm text-on-surface-variant">Belum ada riwayat.</p>
          <?php else: ?>
            <div class="flex flex-col gap-space-md">
              <?php foreach ($riwayat as $r): ?>
                <?php
                  $rs  = $label_status[$r['status']] ?? [$r['status'], ''];
                  $rtg = date('d/m/Y H:i', strtotime($r['created_at']));
                ?>
                <div class="flex items-start gap-space-sm">
                  <span class="material-symbols-outlined text-secondary text-[20px] mt-0.5">radio_button_checked</span>
                  <div>
                    <p class="font-label-md text-on-surface font-semibold"><?= $e($rs[0]) ?></p>
                    <p class="font-label-sm text-on-surface-variant"><?= $e($rtg) ?></p>
                    <?php if (!empty($r['notes'])): ?>
                      <p class="font-body-sm text-on-surface-variant mt-0.5"><?= $e($r['notes']) ?></p>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <a href="<?= $e(BASE_URL) ?>/seller/orders.php"
           class="block text-center font-label-md text-primary hover:underline">
          Kembali ke Pesanan Masuk
        </a>
      </div>

    </div>
<?php endif; ?>

  </div>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>