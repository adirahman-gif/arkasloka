<?php
// ARKASLOKA - Footer lengkap untuk beranda
// Butuh $nav_categories dari navbar.php
$footer_categories = $nav_categories ?? [];
?>
<footer class="w-full bg-surface-container-low pt-space-xl pb-space-xl text-on-surface-variant">
    <div class="max-w-7xl mx-auto px-gutter grid grid-cols-1 md:grid-cols-4 gap-space-xl mb-space-xl">
        <div class="md:col-span-2">
            <div class="flex items-center gap-space-sm mb-space-md">
                <span class="w-9 h-9 rounded-lg bg-primary-container flex items-center justify-center">
                    <span class="material-symbols-outlined text-secondary-fixed text-[22px]">eco</span>
                </span>
                <span class="font-headline-md text-primary tracking-tight">ARKASLOKA</span>
            </div>
            <p class="text-body-sm max-w-sm">
                ARKASLOKA adalah platform agribisnis terpadu yang menghubungkan produsen hasil tani,
                peternakan, perikanan, serta penyedia sarana budi daya secara langsung dengan pembeli
                dan mitra bisnis di seluruh Indonesia.
            </p>
        </div>
        <div>
            <h4 class="font-headline-sm text-on-surface mb-space-md">Kategori Utama</h4>
            <ul class="space-y-space-sm text-body-sm">
                <?php foreach ($footer_categories as $c): ?>
                    <li>
                        <a class="hover:text-primary transition-colors"
                           href="<?= BASE_URL ?>/index.php?kategori=<?= urlencode($c['slug']) ?>#katalog">
                            <?= htmlspecialchars($c['category_name']) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div>
            <h4 class="font-headline-sm text-on-surface mb-space-md">Akun</h4>
            <ul class="space-y-space-sm text-body-sm">
                <li><a class="hover:text-primary transition-colors" href="<?= BASE_URL ?>/login.php">Masuk</a></li>
                <li><a class="hover:text-primary transition-colors" href="<?= BASE_URL ?>/register.php">Daftar Akun</a></li>
                <li><a class="hover:text-primary transition-colors" href="<?= BASE_URL ?>/register.php">Jadi Mitra Penjual</a></li>
            </ul>
        </div>
    </div>
    <div class="max-w-7xl mx-auto px-gutter pt-space-lg border-t border-outline-variant/30 text-body-sm text-outline text-center sm:text-left">
        &copy; <?= date('Y') ?> ARKASLOKA. Hasil Tani Langsung dari Sumbernya. Seluruh hak cipta dilindungi.
    </div>
</footer>
</body>
</html>