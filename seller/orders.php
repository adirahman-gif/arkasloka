<?php
// seller/orders.php - Daftar pesanan masuk untuk seller yang login
// Hanya membaca data. Query selalu disaring dengan seller_id.

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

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

// Filter status dari URL (hanya nilai yang ada di daftar yang diterima)
$filter = $_GET['status'] ?? '';
if (!isset($label_status[$filter])) {
    $filter = '';
}

// Ambil pesanan masuk untuk seller ini
$stmt = $conn->prepare(
    "SELECT o.order_number, o.total_price, o.order_status, o.created_at,
            u.name AS nama_pembeli,
            (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS jumlah_item
     FROM orders o
     JOIN users u ON u.id = o.buyer_id
     WHERE o.seller_id = ?
       AND (? = '' OR o.order_status = ?)
     ORDER BY o.id DESC
     LIMIT 100"
);
$stmt->bind_param('iss', $user_id, $filter, $filter);
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$page_title = 'Pesanan Masuk';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>
<main class="w-full pt-20 bg-surface min-h-screen">
  <div class="w-full max-w-7xl mx-auto px-gutter py-space-xl">

    <!-- Breadcrumb dan judul -->
    <div class="mb-space-lg">
      <div class="flex items-center gap-space-xs font-label-sm text-on-surface-variant mb-space-sm">
        <a class="hover:text-primary transition-colors" href="<?= $e(BASE_URL) ?>/seller/dashboard.php">Dashboard</a>
        <span class="material-symbols-outlined text-[16px] text-outline">chevron_right</span>
        <span class="text-on-surface font-medium">Pesanan Masuk</span>
      </div>
      <h1 class="font-headline-lg text-primary tracking-tight">Pesanan Masuk</h1>
      <p class="font-body-md text-on-surface-variant mt-1">Kelola pesanan dari pembeli untuk tokomu.</p>
    </div>

    <!-- Filter status -->
    <div class="flex flex-wrap gap-space-sm mb-space-lg">
      <?php
        $tab_aktif  = 'bg-primary text-on-primary';
        $tab_biasa  = 'bg-surface-container text-on-surface-variant hover:bg-surface-container-high';
      ?>
      <a href="<?= $e(BASE_URL) ?>/seller/orders.php"
         class="px-space-md py-space-xs rounded-full font-label-md transition-colors <?= $filter === '' ? $tab_aktif : $tab_biasa ?>">
        Semua
      </a>
      <?php foreach ($label_status as $kode => $info): ?>
        <a href="<?= $e(BASE_URL) ?>/seller/orders.php?status=<?= $e($kode) ?>"
           class="px-space-md py-space-xs rounded-full font-label-md transition-colors <?= $filter === $kode ? $tab_aktif : $tab_biasa ?>">
          <?= $e($info[0]) ?>
        </a>
      <?php endforeach; ?>
    </div>

    <?php if (empty($orders)): ?>
      <div class="bg-surface-container-lowest rounded-xl p-space-xl shadow-sm text-center">
        <span class="material-symbols-outlined text-outline text-[48px]">inbox</span>
        <h2 class="font-headline-sm text-on-surface mt-space-sm">
          <?= $filter === '' ? 'Belum ada pesanan masuk' : 'Tidak ada pesanan dengan status ini' ?>
        </h2>
        <p class="font-body-sm text-on-surface-variant mt-1">Pesanan dari pembeli akan muncul di sini.</p>
      </div>
    <?php else: ?>

      <div class="flex flex-col gap-space-md">
        <?php foreach ($orders as $o): ?>
          <?php
            $st  = $label_status[$o['order_status']] ?? [$o['order_status'], 'bg-surface-container text-on-surface-variant'];
            $tgl = date('d/m/Y H:i', strtotime($o['created_at']));
          ?>
          <div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm hover:shadow-md transition-shadow">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-space-md">

              <div>
                <div class="flex items-center gap-space-sm flex-wrap">
                  <span class="font-headline-sm text-primary font-semibold"><?= $e($o['order_number']) ?></span>
                  <span class="inline-block font-label-sm px-2.5 py-0.5 rounded-full font-medium <?= $e($st[1]) ?>">
                    <?= $e($st[0]) ?>
                  </span>
                </div>
                <p class="font-body-sm text-on-surface-variant mt-1">
                  <?= $e($tgl) ?> &middot; Pembeli: <?= $e($o['nama_pembeli']) ?> &middot; <?= (int) $o['jumlah_item'] ?> produk
                </p>
              </div>

              <div class="flex items-center justify-between md:justify-end gap-space-lg">
                <div class="text-right">
                  <span class="block font-label-sm text-on-surface-variant text-[11px]">Total</span>
                  <span class="font-headline-sm text-body-lg font-semibold text-primary whitespace-nowrap">
                    <?= $e(rupiah($o['total_price'])) ?>
                  </span>
                </div>
                <a href="<?= $e(BASE_URL) ?>/seller/order-detail.php?no=<?= urlencode($o['order_number']) ?>"
                   class="px-space-md py-space-sm bg-primary text-on-primary rounded-lg font-label-md hover:bg-primary-container transition-colors whitespace-nowrap">
                  Lihat Detail
                </a>
              </div>

            </div>
          </div>
        <?php endforeach; ?>
      </div>

    <?php endif; ?>

  </div>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>