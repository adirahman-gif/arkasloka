<?php
// buyer/order-detail.php - Detail satu pesanan milik buyer yang login
// Hanya membaca data. Query selalu disaring dengan buyer_id.

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['buyer']);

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

$no = trim($_GET['no'] ?? '');

$order   = null;
$items   = [];
$riwayat = [];

if ($no !== '') {
    // Pesanan hanya diambil kalau milik buyer ini
    $stmt = $conn->prepare(
        "SELECT o.id, o.order_number, o.total_price, o.shipping_address,
                o.order_status, o.created_at,
                COALESCE(NULLIF(sp.store_name, ''), u.name) AS nama_toko
         FROM orders o
         JOIN users u ON u.id = o.seller_id
         LEFT JOIN seller_profiles sp ON sp.user_id = o.seller_id
         WHERE o.order_number = ? AND o.buyer_id = ?"
    );
    $stmt->bind_param('si', $no, $user_id);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if ($order) {
    $order_id = (int) $order['id'];

    // Item pesanan (snapshot)
    $stmt = $conn->prepare(
        "SELECT product_name, price, quantity, unit, subtotal
         FROM order_items WHERE order_id = ? ORDER BY id ASC"
    );
    $stmt->bind_param('i', $order_id);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Riwayat status, urut dari yang paling awal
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

$page_title = 'Detail Pesanan';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>
<main class="w-full pt-20 bg-surface min-h-screen">
  <div class="w-full max-w-7xl mx-auto px-gutter py-space-xl">

<?php if (!$order): ?>

    <!-- Pesanan tidak ditemukan -->
    <div class="max-w-xl mx-auto bg-surface-container-lowest rounded-xl p-space-xl shadow-sm text-center">
      <span class="material-symbols-outlined text-outline text-[48px]">search_off</span>
      <h1 class="font-headline-sm text-on-surface mt-space-sm">Pesanan tidak ditemukan</h1>
      <p class="font-body-sm text-on-surface-variant mt-1">Nomor pesanan salah atau pesanan ini bukan milikmu.</p>
      <a href="<?= $e(BASE_URL) ?>/buyer/orders.php"
         class="inline-flex items-center gap-space-xs mt-space-md px-space-lg py-space-sm bg-primary text-on-primary rounded-lg font-label-md hover:bg-primary-container transition-colors">
        Kembali ke Pesanan Saya
      </a>
    </div>

<?php else: ?>
    <?php
      $st  = $label_status[$order['order_status']] ?? [$order['order_status'], 'bg-surface-container text-on-surface-variant'];
      $tgl = date('d/m/Y H:i', strtotime($order['created_at']));
    ?>

    <!-- Breadcrumb dan judul -->
    <div class="mb-space-xl">
      <div class="flex items-center gap-space-xs font-label-sm text-on-surface-variant mb-space-sm">
        <a class="hover:text-primary transition-colors" href="<?= $e(BASE_URL) ?>/index.php">Beranda</a>
        <span class="material-symbols-outlined text-[16px] text-outline">chevron_right</span>
        <a class="hover:text-primary transition-colors" href="<?= $e(BASE_URL) ?>/buyer/orders.php">Pesanan Saya</a>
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
        Dibuat <?= $e($tgl) ?> &middot; Toko: <?= $e($order['nama_toko']) ?>
      </p>
    </div>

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
            <h2 class="font-headline-sm text-on-surface">Alamat Pengiriman</h2>
          </div>
          <p class="font-body-sm text-on-surface leading-relaxed"><?= nl2br($e($order['shipping_address'])) ?></p>
        </div>
      </div>

      <!-- Kolom kanan: total dan riwayat -->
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

        <a href="<?= $e(BASE_URL) ?>/buyer/orders.php"
           class="block text-center font-label-md text-primary hover:underline">
          Kembali ke Pesanan Saya
        </a>
      </div>

    </div>
<?php endif; ?>

  </div>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>