{{--
    KOP SURAT = SATU GAMBAR (logo + teks + aksara)
    ----------------------------------------------
    Dirender oleh App\Support\KopImage. Teks kop jadi bagian gambar, sehingga tidak bisa
    di-copy / diedit sebagai teks (mis. setelah PDF dikonversi ke Word) dan tidak terpecah
    per baris. Logo & aksara memakai $logo dan $kop['aksara'] yang sudah ada.
    Garis bawah kop TIDAK ikut gambar: tetap <div class="kop-line"> di surat masing-masing.

    Parameter @include:
      kopPreset : base (default) | unified | marriage | general | death | dukcapil_form | biodata
                  (ukuran font/jarak per preset disalin dari CSS kop layout yang bersangkutan)
      kop       : (opsional) menimpa $kop, mis. untuk kop Dukcapil statis di formulir
      kopWidth  : (opsional) lebar area cetak dalam pt; bila kosong dibaca otomatis dari @page di extra_css
    Opsi otomatis: @section('hide_aksara'), @section('kop_compact') (death-certificate),
                   $kop['is_lurah'] / $kopVariant, $kop['type'] = 'dukcapil'.
--}}
@php
    // Lebar area cetak dibaca dari @page di extra_css surat (bila ada), jadi teks kop tetap
    // tepat di tengah walau margin surat berbeda dari bawaan layout.
    $kopPageWidth = $kopWidth ?? \App\Support\KopImage::pageWidthFromCss(
        $__env->hasSection('extra_css') ? $__env->yieldContent('extra_css') : null
    );
    $kopImg = \App\Support\KopImage::image($kop ?? [], $logo ?? null, array_filter([
        'preset'      => $kopPreset ?? 'base',
        'width'       => $kopPageWidth,
        'variant'     => $kopVariant ?? null,
        'hide_aksara' => $__env->hasSection('hide_aksara'),
        'compact'     => $__env->hasSection('kop_compact'),
    ], fn ($v) => $v !== null && $v !== false));
@endphp
<div class="kop-image"><img src="{{ $kopImg['uri'] }}" alt="Kop Surat" style="display: block; width: {{ $kopImg['width'] }}pt; height: {{ $kopImg['height'] }}pt;"></div>