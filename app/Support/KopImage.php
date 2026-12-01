<?php

namespace App\Support;

use RuntimeException;

/**
 * Merender kop surat (logo + teks + aksara) menjadi SATU gambar PNG.
 *
 * Teks kop jadi bagian dari gambar, jadi tidak bisa di-copy / diedit sebagai teks
 * (mis. setelah PDF dikonversi ke Word) dan tidak terpecah per baris.
 * Logo & aksara memakai gambar yang sudah ada ($logo, $kop['aksara']).
 * Garis bawah kop TIDAK ikut gambar: tetap <div class="kop-line"> di surat.
 *
 * Ukuran font, tinggi baris, lebar kolom, dan padding (pt) per preset disalin dari
 * CSS kop di tiap layout, supaya tampilannya sama dengan kop HTML yang lama.
 *
 * Font: Liberation Sans/Serif (metrik sama dengan Helvetica/Arial dan Times)
 * di resources/fonts/ (wajib ada di server; tidak ada fallback ke DejaVu).
 * Hasil dicache di storage/app/kop-cache.
 */
final class KopImage
{
    /** Naikkan angka ini bila preset diubah, supaya cache lama dibuang. */
    private const VERSION = 3;
    private const DPI = 300;
    private const ASCENT = 0.905;
    private const DESCENT = 0.212;

    /** Geometri kop Dukcapil (dipakai bersama oleh preset base & unified). */
    private const DUKCAPIL = [
        'logo' => ['col' => 78, 'w' => 66, 'h' => 86, 'pt' => 0, 'valign' => 'middle', 'stretch' => true],
        'text' => ['pl' => 10, 'pr' => 0, 'pt' => 0, 'valign' => 'middle'],
        'items' => [
            ['k' => 'line1', 'size' => 12.5, 'lh' => 15, 'default' => ''],
            ['k' => 'line2', 'size' => 14.5, 'lh' => 18, 'default' => ''],
            ['k' => 'address', 'size' => 9, 'lh' => 11.25],
            ['k' => 'contact', 'size' => 9, 'lh' => 11.25],
            ['k' => 'web_email', 'size' => 9, 'lh' => 11.25],
        ],
    ];

    /**
     * Preset (satuan pt).
     * width : lebar area cetak surat (A4 dikurangi margin @page)
     * logo  : col = lebar kolom logo, w/h = ukuran gambar (stretch = dipaksa persis w x h), pt = padding atas
     * text  : pl/pr = padding kiri/kanan kolom teks, pt = padding atas
     */
    private const PRESETS = [
        // layouts/base (surat kalurahan/lurah)
        'base' => [
            'width' => 482,
            'logo' => ['col' => 80, 'w' => 66, 'h' => 86, 'pt' => 2, 'valign' => 'top', 'stretch' => true],
            'text' => ['pl' => 0, 'pr' => 0, 'pt' => 4, 'valign' => 'top'],
            'items' => [
                ['k' => 'line1', 'size' => 11.5, 'lh' => 10.5],
                ['k' => 'line2', 'size' => 13.5, 'lh' => 16.5],
                ['k' => 'line3', 'size' => 15, 'lh' => 16.5],
                ['aksara' => true, 'w' => 190, 'w_lurah' => 130, 'mt' => -2, 'mb' => -2],
                ['k' => 'address', 'size' => 10, 'lh' => 10.5],
                ['k' => 'contact', 'size' => 10, 'lh' => 10.5],
                ['k' => 'email', 'prefix' => 'Email : ', 'size' => 9.5, 'lh' => 9.98],
            ],
        ],
        // partials/kop (kop terpadu)
        'unified' => [
            'width' => 482,
            'logo' => ['col' => 90, 'w' => 74, 'h' => 96, 'pt' => 2, 'valign' => 'top', 'stretch' => true],
            'text' => ['pl' => 0, 'pr' => 0, 'pt' => 3, 'valign' => 'top'],
            'items' => [
                ['k' => 'line1', 'size' => 12.5, 'lh' => 14],
                ['k' => 'line2', 'size' => 14.5, 'lh' => 18],
                ['k' => 'line3', 'size' => 17, 'lh' => 21],
                ['aksara' => true, 'w' => 215, 'w_lurah' => 150, 'mt' => 2, 'mb' => 3],
                ['k' => 'address', 'size' => 10.6, 'lh' => 13.5],
                ['k' => 'contact', 'size' => 10.6, 'lh' => 13.5],
                ['k' => 'email', 'prefix' => 'Email : ', 'size' => 10, 'lh' => 13],
            ],
        ],
        // marriage-women/partials/kop (A4 margin 1.8cm)
        'marriage' => [
            'width' => 493,
            'logo' => ['col' => 75, 'w' => 63, 'h' => 82, 'pt' => 6, 'valign' => 'top', 'stretch' => true],
            'text' => ['pl' => 0, 'pr' => 0, 'pt' => 9, 'valign' => 'top'],
            'items' => [
                ['k' => 'line1', 'size' => 13.3, 'lh' => 11.5],
                ['k' => 'line2', 'size' => 15.2, 'lh' => 21],
                ['k' => 'line3', 'size' => 17.1, 'lh' => 20],
                ['aksara' => true, 'w' => 250, 'w_lurah' => 165, 'mt' => -2, 'mb' => -3],
                ['k' => 'address', 'size' => 11.4, 'lh' => 12.54],
                ['k' => 'contact', 'size' => 11.4, 'lh' => 12.54],
                ['k' => 'email', 'prefix' => 'Email : ', 'size' => 10.5, 'lh' => 11.55],
            ],
        ],
        // married-man/general-certificate-letter (baris ke-3 Times, tanpa email)
        'general' => [
            'width' => 482,
            'logo' => ['col' => 75, 'w' => 63, 'h' => 82, 'pt' => 6, 'valign' => 'top', 'stretch' => true],
            'text' => ['pl' => 0, 'pr' => 0, 'pt' => 9, 'valign' => 'top'],
            'items' => [
                ['k' => 'line1', 'size' => 13.3, 'lh' => 11.5],
                ['k' => 'line2', 'size' => 15.2, 'lh' => 21],
                ['k' => 'line3', 'size' => 17.1, 'lh' => 20, 'family' => 'serif'],
                ['aksara' => true, 'w' => 250, 'w_lurah' => 250, 'mt' => -2, 'mb' => -3],
                ['k' => 'address', 'size' => 11.4, 'lh' => 12.54],
                ['k' => 'contact', 'size' => 11.4, 'lh' => 12.54],
            ],
        ],
        // death/layout (margin 1.15cm)
        'death' => [
            'width' => 530,
            'logo' => ['col' => 68, 'w' => 68, 'h' => 90, 'pt' => 2, 'valign' => 'top', 'stretch' => true],
            'text' => ['pl' => 0, 'pr' => 0, 'pt' => 3, 'valign' => 'top'],
            'items' => [
                ['k' => 'line1', 'size' => 12, 'lh' => 13.56],
                ['k' => 'line2', 'size' => 14, 'lh' => 15.82],
                ['k' => 'line3', 'size' => 15.5, 'lh' => 17.52],
                ['aksara' => true, 'w' => 235, 'w_lurah' => 235, 'box_h' => 32, 'mt' => -1, 'mb' => -1],
                ['k' => 'address', 'size' => 9.2, 'lh' => 9.66],
                ['k' => 'contact', 'size' => 9.2, 'lh' => 9.66],
                ['k' => 'email', 'prefix' => 'Email : ', 'always' => true, 'size' => 9.2, 'lh' => 9.66],
            ],
        ],
        // death-certificate (@section('kop_compact'))
        'death_compact' => [
            'width' => 530,
            'logo' => ['col' => 68, 'w' => 68, 'h' => 90, 'pt' => 2, 'valign' => 'top', 'stretch' => true],
            'text' => ['pl' => 0, 'pr' => 0, 'pt' => 3, 'valign' => 'top'],
            'items' => [
                ['k' => 'line1', 'size' => 11.5, 'lh' => 11.96],
                ['k' => 'line2', 'size' => 13, 'lh' => 14],
                ['k' => 'line3', 'size' => 15, 'lh' => 15],
                ['aksara' => true, 'w' => 230, 'w_lurah' => 230, 'box_h' => 28, 'mt' => -1, 'mb' => -1],
                ['k' => 'address', 'size' => 8.5, 'lh' => 8.93],
                ['k' => 'contact', 'size' => 8.5, 'lh' => 8.93],
                ['k' => 'email', 'prefix' => 'Email : ', 'always' => true, 'size' => 8.5, 'lh' => 8.93],
            ],
        ],
        // relocation-certificate-form (kop Dukcapil di formulir)
        'dukcapil_form' => [
            'width' => 510,
            // stretch=false: tinggi 68pt, lebar mengikuti proporsi asli logo (tidak bisa gepeng)
            'logo' => ['col' => 62, 'w' => 52, 'h' => 68, 'pt' => 0, 'valign' => 'middle', 'stretch' => false],
            // pr=29: pusat teks di ±271pt dari tepi kiri (area 510pt), sedikit di kanan tengah halaman
            'text' => ['pl' => 0, 'pr' => 29, 'pt' => 0, 'valign' => 'middle'],
            'items' => [
                ['k' => 'line1', 'size' => 10.5, 'lh' => 13, 'default' => ''],
                ['k' => 'line2', 'size' => 12.5, 'lh' => 15, 'default' => ''],
                ['k' => 'address', 'size' => 8.5, 'lh' => 10.2, 'bold' => false],
                ['k' => 'contact', 'size' => 8.5, 'lh' => 10.2, 'bold' => false],
                ['k' => 'web_email', 'size' => 8.5, 'lh' => 10.2],
            ],
        ],
        // kia-application-form (Dukcapil, font Times, margin 1.5cm): dipakai 2x (atas & bagian potong)
        'kia' => [
            'width' => 510,
            'logo' => ['col' => 55, 'w' => 48, 'h' => 63, 'pt' => 0, 'valign' => 'middle', 'stretch' => true],
            'text' => ['pl' => 0, 'pr' => 0, 'pt' => 0, 'valign' => 'middle'],
            'items' => [
                ['k' => 'line1', 'size' => 11.5, 'lh' => 13.8, 'family' => 'serif', 'default' => ''],
                ['k' => 'line2', 'size' => 11.5, 'lh' => 13.8, 'family' => 'serif', 'default' => ''],
                ['k' => 'address', 'size' => 8.5, 'lh' => 10.2, 'family' => 'serif', 'bold' => false],
                ['k' => 'contact', 'size' => 8.5, 'lh' => 10.2, 'family' => 'serif', 'bold' => false],
                ['k' => 'web_email', 'size' => 8.5, 'lh' => 10.2, 'family' => 'serif', 'bold' => false],
            ],
        ],
        // family-biodata-form: logo (tinggi 1.4cm) di kolom 32% + judul di kolom 36% (lebar 68% dari 884pt)
        'biodata' => [
            'width' => 601,
            'logo' => ['col' => 283, 'w' => 0, 'h' => 39.7, 'pt' => 0, 'valign' => 'middle', 'align' => 'right', 'gap' => 8.5],
            'text' => ['pl' => 0, 'pr' => 0, 'pt' => 0, 'valign' => 'top'],
            'items' => [
                ['k' => 'line1', 'size' => 11, 'lh' => 12.65, 'wrap' => false, 'default' => ''],
                ['k' => 'sub', 'size' => 7, 'lh' => 8.4, 'bold' => false, 'wrap' => false],
            ],
        ],
    ];

    /** @return array{uri: string, width: float, height: float} */
    public static function image(array $kop, ?string $logo, array $opt = []): array
    {
        $png = self::png($kop, $logo, $opt);
        [$w, $h] = getimagesizefromstring($png);

        return [
            'uri' => 'data:image/png;base64,' . base64_encode($png),
            'width' => round($w * 72 / self::DPI, 2),
            'height' => round($h * 72 / self::DPI, 2),
        ];
    }

    /**
     * @param array $opt preset: kunci PRESETS | variant: 'pemerintah'|'lurah' |
     *                   hide_aksara: bool | compact: bool (death)
     */
    public static function png(array $kop, ?string $logo, array $opt = []): string
    {
        $spec = self::buildSpec($kop, $opt);

        $logoBytes = self::readSource($logo);
        $aksaraBytes = $spec['use_aksara'] ? self::readSource($kop['aksara'] ?? null) : null;
        if ($spec['use_aksara'] && $aksaraBytes === null) {
            throw new RuntimeException('File aksara kop tidak bisa dibaca: ' . ($kop['aksara'] ?? '(kosong)'));
        }

        // Hash file font ikut dalam kunci cache: kalau font diganti/ditambahkan,
        // gambar lama (mis. yang dulu dirender dengan font cadangan) tidak dipakai lagi.
        $fontHash = '';
        foreach ($spec['items'] as $it) {
            if (isset($it['family'])) {
                $fontHash .= md5_file(self::font($it['bold'], $it['family']));
            }
        }

        $key = md5(json_encode([self::VERSION, $spec]) . '|' . md5((string) $logoBytes) . '|' . md5((string) $aksaraBytes) . '|' . md5($fontHash));
        $dir = function_exists('storage_path') ? storage_path('app/kop-cache') : sys_get_temp_dir() . '/kop-cache';
        $file = $dir . '/k-' . $key . '.png';

        if (is_file($file) && ($cached = @file_get_contents($file)) !== false && $cached !== '') {
            return $cached;
        }

        $png = self::render($spec, $logoBytes, $aksaraBytes);

        if (is_dir($dir) || @mkdir($dir, 0775, true) || is_dir($dir)) {
            $tmp = $file . '.' . getmypid() . '.tmp';
            if (@file_put_contents($tmp, $png) !== false) {
                @rename($tmp, $file);
            }
        }

        return $png;
    }

    /**
     * Hitung lebar area cetak (pt) dari aturan @page { margin: ... } pada potongan CSS.
     * Mendukung shorthand margin (1-4 nilai) dan margin-left/margin-right; satuan cm, mm, pt, px, in.
     * Mengembalikan null bila tidak ada aturan margin kiri/kanan.
     */
    public static function pageWidthFromCss(?string $css, float $pageWidthPt = 595.28): ?float
    {
        if (!is_string($css) || !preg_match_all('/@page\s*\{([^}]*)\}/i', $css, $blocks)) {
            return null;
        }

        $toPt = static function (string $v): ?float {
            if (!preg_match('/^(-?[\d.]+)\s*(cm|mm|pt|px|in)?$/i', trim($v), $m)) {
                return null;
            }
            $n = (float) $m[1];
            switch (strtolower($m[2] ?? 'pt')) {
                case 'cm': return $n * 28.3465;
                case 'mm': return $n * 2.83465;
                case 'in': return $n * 72;
                case 'px': return $n * 0.75;
                default:   return $n;
            }
        };

        $left = $right = null;
        foreach ($blocks[1] as $body) {
            if (preg_match('/(?<![\w-])margin\s*:\s*([^;}]+)/i', $body, $m)) {
                $v = preg_split('/\s+/', trim($m[1]));
                $n = count($v);
                $r = $toPt($v[1] ?? $v[0]);
                $l = $toPt($n === 4 ? $v[3] : ($v[1] ?? $v[0]));
                if ($l !== null && $r !== null) {
                    [$left, $right] = [$l, $r];
                }
            }
            if (preg_match('/margin-left\s*:\s*([^;}]+)/i', $body, $m) && ($x = $toPt($m[1])) !== null) {
                $left = $x;
            }
            if (preg_match('/margin-right\s*:\s*([^;}]+)/i', $body, $m) && ($x = $toPt($m[1])) !== null) {
                $right = $x;
            }
        }

        return ($left === null || $right === null) ? null : round($pageWidthPt - $left - $right, 1);
    }

    // ------------------------------------------------------------------

    private static function buildSpec(array $kop, array $opt): array
    {
        $name = $opt['preset'] ?? 'base';
        if (!empty($opt['compact']) && $name === 'death') {
            $name = 'death_compact';
        }
        if (!isset(self::PRESETS[$name])) {
            throw new RuntimeException("Preset kop tidak dikenal: {$name}");
        }
        $geo = self::PRESETS[$name];

        // kop Dukcapil di layout base / partials.kop memakai geometri Dukcapil
        if (in_array($name, ['base', 'unified'], true) && ($kop['type'] ?? 'kalurahan') === 'dukcapil') {
            $geo = ['width' => $geo['width']] + self::DUKCAPIL;
        }

        $variant = $opt['variant'] ?? ($kop['variant'] ?? (($kop['is_lurah'] ?? false) ? 'lurah' : 'pemerintah'));
        $variant = $variant === 'lurah' ? 'lurah' : 'pemerintah';

        $defaults = [
            'line1' => 'PEMERINTAH KABUPATEN SLEMAN',
            'line2' => 'KAPANEWON NGEMPLAK',
            'line3' => $variant === 'lurah' ? 'KALURAHAN BIMOMARTANI' : 'PEMERINTAH KALURAHAN BIMOMARTANI',
        ];

        $items = [];
        $useAksara = false;
        foreach ($geo['items'] as $it) {
            if (!empty($it['aksara'])) {
                // Aksara Jawa WAJIB tampil di semua surat kalurahan (varian lurah maupun
                // pemerintah). Opsi 'hide_aksara' sengaja diabaikan; yang membedakan hanya
                // lebar & gambar aksara per varian. Kalau datanya kosong, beri tahu dengan jelas
                // supaya tidak ada kop yang diam-diam tampil tanpa aksara.
                if (empty($kop['aksara'])) {
                    throw new RuntimeException(
                        "Aksara kop kosong (preset '{$name}'). Pastikan \$kop['aksara'] diisi " .
                        '(aksara-lurah.png / aksara-bimomartani.png) oleh service yang membuat surat ini.'
                    );
                }
                $useAksara = true;
                $items[] = [
                    'aksara' => true,
                    'w' => $variant === 'lurah' ? $it['w_lurah'] : $it['w'],
                    'box_h' => $it['box_h'] ?? null,
                    'mt' => $it['mt'], 'mb' => $it['mb'],
                ];
                continue;
            }

            $k = $it['k'];
            $val = $kop[$k] ?? ($it['default'] ?? ($defaults[$k] ?? ''));
            foreach ((array) $val as $v) {
                $v = trim((string) $v);
                if ($v === '' && empty($it['always'])) {
                    continue;
                }
                $items[] = [
                    't' => ($it['prefix'] ?? '') . $v,
                    'size' => $it['size'], 'lh' => $it['lh'],
                    'bold' => $it['bold'] ?? true,
                    'family' => $it['family'] ?? 'sans',
                    'wrap' => $it['wrap'] ?? true,
                ];
            }
        }

        // Lebar area cetak sebenarnya (hasil baca @page surat) menimpa lebar bawaan preset,
        // supaya teks yang rata tengah tidak bergeser bila margin surat berbeda.
        $width = (float) $geo['width'];
        if (isset($opt['width']) && $opt['width'] >= 300 && $opt['width'] <= 900) {
            $width = round((float) $opt['width'], 1);
        }

        return ['preset' => $name, 'geo' => ['width' => $width, 'logo' => $geo['logo'], 'text' => $geo['text']],
            'items' => $items, 'use_aksara' => $useAksara];
    }

    // ------------------------------------------------------------------

    private static function render(array $spec, ?string $logoBytes, ?string $aksaraBytes): string
    {
        if (!extension_loaded('gd') || !function_exists('imagettftext')) {
            throw new RuntimeException('Ekstensi PHP GD dengan dukungan FreeType diperlukan untuk membuat gambar kop.');
        }

        $s = self::DPI / 72;
        $W = (float) $spec['geo']['width'];
        $lc = $spec['geo']['logo'];
        $tc = $spec['geo']['text'];

        $logoImg = $logoBytes !== null ? self::decode($logoBytes, 'logo') : null;
        $aksaraImg = $aksaraBytes !== null ? self::decode($aksaraBytes, 'aksara') : null;

        // ukuran logo (pt)
        $logoW = $logoH = 0.0;
        if ($logoImg) {
            if (!empty($lc['stretch'])) {
                $logoW = $lc['w'];
                $logoH = $lc['h'];
            } else {
                $logoH = $lc['h'];
                $logoW = imagesx($logoImg) * ($logoH / imagesy($logoImg));
            }
        }
        $logoBox = $logoImg ? $lc['pt'] + $logoH : 0.0;

        $textX0 = $lc['col'] + $tc['pl'];
        $colW = $W - $textX0 - $tc['pr'];

        // susun baris
        $rows = [];
        $textH = 0.0;
        foreach ($spec['items'] as $it) {
            if (!empty($it['aksara'])) {
                $aw = (float) $it['w'];
                $ah = imagesy($aksaraImg) * ($aw / imagesx($aksaraImg));
                if ($it['box_h'] && $ah > $it['box_h']) {          // max-height dari CSS
                    $aw *= $it['box_h'] / $ah;
                    $ah = $it['box_h'];
                }
                $boxH = $it['box_h'] ?: $ah;
                $rows[] = ['type' => 'aksara', 'w' => $aw, 'h' => $ah, 'mt' => $it['mt'], 'adv' => $boxH + $it['mb']];
                $textH += $it['mt'] + $boxH + $it['mb'];
                continue;
            }
            $font = self::font($it['bold'], $it['family']);
            $lines = $it['wrap'] ? self::wrap($it['t'], $font, $it['size'] * $s, ($colW - 4) * $s) : [$it['t']];
            foreach ($lines as $ln) {
                $rows[] = ['type' => 'text', 't' => $ln, 'size' => $it['size'], 'lh' => $it['lh'], 'font' => $font];
                $textH += $it['lh'];
            }
        }

        $rowH = max($logoBox, $tc['pt'] + $textH);

        $img = imagecreatetruecolor((int) round($W * $s), max(1, (int) ceil($rowH * $s)));
        imagealphablending($img, true);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        $black = imagecolorallocate($img, 0, 0, 0);

        if ($logoImg) {
            $lx = ($lc['align'] ?? 'left') === 'right' ? $lc['col'] - ($lc['gap'] ?? 0) - $logoW : 0;
            $ly = $lc['valign'] === 'middle' ? ($rowH - $logoH) / 2 : $lc['pt'];
            imagecopyresampled($img, $logoImg, (int) round($lx * $s), (int) round($ly * $s), 0, 0,
                (int) round($logoW * $s), (int) round($logoH * $s), imagesx($logoImg), imagesy($logoImg));
        }

        $y = $tc['valign'] === 'middle' ? ($rowH - $textH) / 2 : $tc['pt'];
        foreach ($rows as $r) {
            if ($r['type'] === 'aksara') {
                $y += $r['mt'];
                $x = $textX0 + ($colW - $r['w']) / 2;
                imagecopyresampled($img, $aksaraImg, (int) round($x * $s), (int) round($y * $s), 0, 0,
                    (int) round($r['w'] * $s), (int) round($r['h'] * $s), imagesx($aksaraImg), imagesy($aksaraImg));
                $y += $r['adv'];
                continue;
            }
            $em = $r['size'] * $s;
            $gd = $em * 0.75;                       // GD: ukuran dalam pt pada 96 dpi
            $b = imagettfbbox($gd, 0, $r['font'], $r['t']);
            $x = $textX0 * $s + ($colW * $s - ($b[2] - $b[0])) / 2 - $b[0];
            $base = ($y + ($r['lh'] - (self::ASCENT + self::DESCENT) * $r['size']) / 2) * $s + self::ASCENT * $em;
            imagettftext($img, $gd, 0, (int) round($x), (int) round($base), $black, $r['font'], $r['t']);
            $y += $r['lh'];
        }

        imageresolution($img, self::DPI, self::DPI);
        ob_start();
        imagepng($img, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }

    /** @return string[] */
    private static function wrap(string $text, string $font, float $emPx, float $maxPx): array
    {
        $gd = $emPx * 0.75;
        $lines = [];
        $cur = '';
        foreach (explode(' ', $text) as $w) {
            $try = $cur === '' ? $w : $cur . ' ' . $w;
            $b = imagettfbbox($gd, 0, $font, $try);
            if ($cur !== '' && ($b[2] - $b[0]) > $maxPx) {
                $lines[] = $cur;
                $cur = $w;
            } else {
                $cur = $try;
            }
        }
        if ($cur !== '') {
            $lines[] = $cur;
        }

        return $lines ?: [''];
    }

    private static function decode(string $bytes, string $what)
    {
        $im = @imagecreatefromstring($bytes);
        if ($im === false) {
            throw new RuntimeException("Gambar {$what} kop tidak bisa dibaca GD (gunakan PNG/JPG/WebP, bukan SVG).");
        }
        imagealphablending($im, true);

        return $im;
    }

    private static function font(bool $bold, string $family): string
    {
        $name = ($family === 'serif' ? 'LiberationSerif' : 'LiberationSans') . ($bold ? '-Bold' : '-Regular') . '.ttf';

        $candidates = [];
        if (function_exists('resource_path')) {
            $candidates[] = resource_path('fonts/' . $name);
        }
        $candidates[] = __DIR__ . '/../../resources/fonts/' . $name;

        foreach ($candidates as $c) {
            if (is_file($c)) {
                return $c;
            }
        }

        // Sengaja TIDAK fallback ke DejaVu: DejaVu jauh lebih lebar daripada Arial/Liberation,
        // sehingga kop jadi melebar, alamat terpotong ke baris baru, dan hasilnya tersimpan di cache.
        throw new RuntimeException(
            "Font kop tidak ditemukan: {$name}. Pastikan file ada di resources/fonts/ di SERVER " .
            '(cek .gitignore / proses deploy) dan hapus storage/app/kop-cache.'
        );
    }

    /** Baca sumber gambar: data URI, path file, file://, atau URL http(s). */
    private static function readSource(?string $src): ?string
    {
        if (!is_string($src) || trim($src) === '') {
            return null;
        }
        $src = trim($src);

        if (str_starts_with($src, 'data:')) {
            $p = strpos($src, ',');
            if ($p === false) {
                return null;
            }
            $meta = substr($src, 0, $p);
            $data = substr($src, $p + 1);
            $out = str_contains($meta, ';base64') ? base64_decode($data, true) : rawurldecode($data);

            return $out === false || $out === '' ? null : $out;
        }
        if (str_starts_with($src, 'file://')) {
            $src = substr($src, 7);
        }
        if (preg_match('#^https?://#i', $src)) {
            $b = @file_get_contents($src, false, stream_context_create(['http' => ['timeout' => 5]]));

            return $b === false || $b === '' ? null : $b;
        }

        return is_file($src) ? (file_get_contents($src) ?: null) : null;
    }
}