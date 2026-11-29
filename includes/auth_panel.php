<?php // ARKASLOKA - Panel hijau di sisi kiri halaman masuk dan daftar ?>
<div class="w-full lg:w-[45%] bg-primary-container text-on-primary p-gutter lg:p-16 flex flex-col justify-between relative overflow-hidden">
    <div class="absolute -top-24 -left-24 w-96 h-96 rounded-full bg-secondary/10 blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-24 -right-24 w-96 h-96 rounded-full bg-primary-fixed/10 blur-3xl pointer-events-none"></div>

    <div class="relative z-10 flex flex-col gap-space-xl">
        <div class="flex items-center gap-space-md">
            <div class="w-12 h-12 rounded-xl bg-surface/10 flex items-center justify-center backdrop-blur-md">
                <span class="material-symbols-outlined text-secondary-fixed text-[28px]">eco</span>
            </div>
            <span class="font-headline-lg text-on-primary tracking-tight">ARKASLOKA</span>
        </div>

        <div class="flex flex-col gap-space-md mt-space-lg">
            <h1 class="font-headline-xl text-on-primary max-w-lg">Masuk ke Ekosistem Budi Daya &amp; Hasil Tani</h1>
            <p class="font-body-lg text-on-primary-container max-w-md">Kelola katalog komoditas, pantau ketersediaan stok, dan lakukan pemesanan langsung dari sumbernya.</p>
        </div>

        <div class="flex flex-col gap-space-lg mt-space-md">
            <div class="flex items-start gap-space-md">
                <div class="w-10 h-10 rounded-lg bg-surface/10 flex items-center justify-center shrink-0 mt-1">
                    <span class="material-symbols-outlined text-secondary-fixed text-[20px]">groups</span>
                </div>
                <div>
                    <h3 class="font-headline-sm text-on-primary">Akses Pembeli &amp; Mitra Penjual</h3>
                    <p class="font-body-sm text-on-primary-container">Terhubung langsung dengan jaringan produsen dan konsumen agribisnis terpercaya.</p>
                </div>
            </div>
            <div class="flex items-start gap-space-md">
                <div class="w-10 h-10 rounded-lg bg-surface/10 flex items-center justify-center shrink-0 mt-1">
                    <span class="material-symbols-outlined text-secondary-fixed text-[20px]">inventory_2</span>
                </div>
                <div>
                    <h3 class="font-headline-sm text-on-primary">Informasi Satuan &amp; Stok Transparan</h3>
                    <p class="font-body-sm text-on-primary-container">Data ketersediaan komoditas real-time dengan spesifikasi produk yang akurat.</p>
                </div>
            </div>
            <div class="flex items-start gap-space-md">
                <div class="w-10 h-10 rounded-lg bg-surface/10 flex items-center justify-center shrink-0 mt-1">
                    <span class="material-symbols-outlined text-secondary-fixed text-[20px]">verified</span>
                </div>
                <div>
                    <h3 class="font-headline-sm text-on-primary">Proses Pemesanan Terstruktur</h3>
                    <p class="font-body-sm text-on-primary-container">Alur transaksi aman, terjadwal, dan terintegrasi dengan sistem logistik tani.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="relative z-10 pt-space-xl text-on-primary-container font-label-sm">
        &copy; <?= date('Y') ?> ARKASLOKA. Seluruh hak cipta dilindungi.
    </div>
</div>