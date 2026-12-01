{{--
    KOP SURAT TERPADU
    -----------------
    Satu partial untuk semua surat. Dua varian kop Kalurahan:
      - 'pemerintah' : Kop Pemerintah Kalurahan (penandatangan: Lurah / a.n. Lurah u.b. Carik / dst.)
      - 'lurah'      : Kop Lurah / Kalurahan (aksara lebih ringkas, baris ke-3 lebih pendek)
    Dan satu varian Dukcapil (type = 'dukcapil', tidak berubah).

    Cara memilih varian (urutan prioritas):
      1. @section('kop_variant', 'pemerintah|lurah') di surat itu sendiri
      2. $kop['variant']  ('pemerintah' | 'lurah')   -> dari LetterPdfService
      3. $kop['is_lurah'] (bool, kompatibel dengan kode lama)
      4. default: 'pemerintah'

    Surat apa pun (keterangan, pernyataan, form, dll.) cukup memanggil:
        @include('letters.partials.kop')
    CSS-nya ada di letters.partials.kop-styles.
    Pakai @section('hide_aksara') bila aksara Jawa ingin disembunyikan.
--}}
@php ob_start(); @endphp@yield('kop_variant')@php $kopVariantSection = trim(ob_get_clean()); @endphp
@php
    $kopVariant = $kopVariantSection
        ?: ($kop['variant'] ?? (($kop['is_lurah'] ?? false) ? 'lurah' : 'pemerintah'));
    $kopVariant = $kopVariant === 'lurah' ? 'lurah' : 'pemerintah';
    $kopLine1 = $kop['line1'] ?? 'PEMERINTAH KABUPATEN SLEMAN';
    $kopLine2 = $kop['line2'] ?? 'KAPANEWON NGEMPLAK';
    $kopLine3 = $kop['line3'] ?? ($kopVariant === 'lurah' ? 'KALURAHAN BIMOMARTANI' : 'PEMERINTAH KALURAHAN BIMOMARTANI');
@endphp
@include('letters.partials.kop-image', [
    'kopPreset' => 'unified',
    'kop'       => array_merge($kop ?? [], ['line1' => $kopLine1, 'line2' => $kopLine2, 'line3' => $kopLine3]),
])
<div class="kop-line {{ ($kop['type'] ?? 'kalurahan') === 'dukcapil' ? 'dukcapil' : '' }}"></div>
