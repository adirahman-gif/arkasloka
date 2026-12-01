<?php
// ARKASLOKA - Proses "Tambah ke Keranjang"
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/database.php';

require_role(['buyer']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}
csrf_check();

$user_id    = (int) $_SESSION['user_id'];
$product_id = (int) ($_POST['product_id'] ?? 0);
$qty        = (int) ($_POST['quantity'] ?? 0);

// Ambil produknya
$stmt = $conn->prepare(
    'SELECT id, seller_id, slug, stock, availability_status FROM products WHERE id = ?'
);
$stmt->bind_param('i', $product_id);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();

if (!$product) {
    http_response_code(404);
    die('Produk tidak ditemukan.');
}

$back = BASE_URL . '/product-detail.php?slug=' . urlencode($product['slug']);

function flash_and_go($type, $msg, $to) {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
    header('Location: ' . $to);
    exit;
}

if ($product['availability_status'] !== 'available' || (int) $product['stock'] <= 0) {
    flash_and_go('error', 'Produk ini sedang tidak tersedia.', $back);
}
if ($qty < 1) {
    flash_and_go('error', 'Jumlah pembelian minimal 1.', $back);
}

// Cari keranjang milik user, kalau belum ada buat baru
$stmt = $conn->prepare('SELECT id FROM carts WHERE user_id = ? LIMIT 1');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$cart = $stmt->get_result()->fetch_assoc();

if (!$cart) {
    $stmt = $conn->prepare('INSERT INTO carts (user_id) VALUES (?)');
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $cart_id = $conn->insert_id;
} else {
    $cart_id = (int) $cart['id'];
}

// Aturan MVP: satu keranjang hanya untuk satu penjual
$seller_id = (int) $product['seller_id'];
$stmt = $conn->prepare(
    'SELECT COUNT(*) FROM cart_items ci
     JOIN products p ON p.id = ci.product_id
     WHERE ci.cart_id = ? AND p.seller_id <> ?'
);
$stmt->bind_param('ii', $cart_id, $seller_id);
$stmt->execute();
$stmt->bind_result($beda_penjual);
$stmt->fetch();
$stmt->close();

if ($beda_penjual > 0) {
    flash_and_go(
        'error',
        'Keranjang kamu berisi produk dari penjual lain. Satu pesanan hanya untuk satu penjual, selesaikan atau kosongkan keranjang dulu.',
        $back
    );
}

// Kalau produk sudah ada di keranjang, jumlahnya ditambah (maksimal sebesar stok)
$stock = (int) $product['stock'];
$stmt = $conn->prepare('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ? LIMIT 1');
$stmt->bind_param('ii', $cart_id, $product_id);
$stmt->execute();
$item = $stmt->get_result()->fetch_assoc();

$disesuaikan = false;
if ($item) {
    $baru = (int) $item['quantity'] + $qty;
    if ($baru > $stock) { $baru = $stock; $disesuaikan = true; }
    $stmt = $conn->prepare('UPDATE cart_items SET quantity = ? WHERE id = ?');
    $stmt->bind_param('ii', $baru, $item['id']);
    $stmt->execute();
} else {
    $baru = $qty;
    if ($baru > $stock) { $baru = $stock; $disesuaikan = true; }
    $stmt = $conn->prepare('INSERT INTO cart_items (cart_id, product_id, quantity) VALUES (?, ?, ?)');
    $stmt->bind_param('iii', $cart_id, $product_id, $baru);
    $stmt->execute();
}

if ($disesuaikan) {
    flash_and_go('success', 'Ditambahkan ke keranjang. Jumlah disesuaikan dengan stok yang tersedia (' . $stock . ').', $back);
}
flash_and_go('success', 'Produk berhasil ditambahkan ke keranjang.', $back);