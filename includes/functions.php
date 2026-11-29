<?php
// ARKASLOKA - Fungsi bantu

// "Mangga Harum Manis" -> "mangga-harum-manis"
function make_slug($text) {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim($text, '-');
}

// 15000 -> "Rp 15.000"
function rupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}