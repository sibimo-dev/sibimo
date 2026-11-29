<?php

namespace Database\Seeders;

use App\Support\AdditionalLetterTemplateCatalog;
use App\Support\LetterClassificationIndexCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\StaffAssignment;

class LetterTypeSeeder extends Seeder
{
    /** @var list<string> */
    public const ONLINE_CODES = [
        'SGC', 'FBWNI', 'SRBBM', 'SPKIA', 'SPKTP', 'SPKIAF', 'SPPWF', 'SPPWNI', 'SKDT', 'SKTS', 'SPTTS',
        'SKWKA', 'SPBNI', 'SPTMDK', 'SKDPAK', 'SPDP', 'SPTJP',
        'SKU', 'SKD', 'SKK', 'SKUM', 'SKP', 'RL', 'SKCK', 'SKTM', 'SKTMS', 'SKJG', 'SKBK',
        'SPCCP', 'SKKMP', 'SKUMN', 'SPNIK', 'SPNIP', 'SKTNB', 'FPDN', 'SKBKN', 'SPBML', 'SPOT',
        'SKTA', 'SKTH', 'SPKLC', 'SKC',
        'SPU', 'SKDN',
        // Surat kelahiran, kematian, dan paket nikah perempuan yang sudah
        // memiliki template/field/dokumen legacy dan kini dibuka online.
        'SKKL', 'PAK', 'SKAK', 'SPAKL', 'LPKL', 'FPK', 'LK', 'PPKT', 'LKLD', 'SPTJMPSI', 'SPTJMDK',
        'DKA', 'SKKM', 'DKS', 'DKU', 'DKP', 'DKC', 'DKR', 'DKF',
        'SKWNP', 'SPTKP', 'SKWHP', 'SKNNP', 'N1P', 'N2P', 'N4P', 'N5P', 'N6P', 'PNP', 'SKBK2', 'SPBMLP',
    ];

    public function run(): void
    {
        $signerRows = StaffAssignment::query()
            ->active()
            ->where('is_signer', true)
            ->with('person')
            ->orderBy('id')
            ->get();
        $defaultSignerId = $signerRows->first()?->staff_id;

        $signerIdsByRole = [
            'lurah' => $signerRows->first(fn ($assignment) => str_contains(mb_strtolower((string) $assignment->position), 'lurah'))?->staff_id,
            'carik' => $signerRows->first(fn ($assignment) => str_contains(mb_strtolower((string) $assignment->position), 'carik'))?->staff_id,
            'kaur danarta' => $signerRows->first(fn ($assignment) => str_contains(mb_strtolower((string) $assignment->position), 'danarta'))?->staff_id,
            'kaur tata laksana' => $signerRows->first(fn ($assignment) => str_contains(mb_strtolower((string) $assignment->position), 'tata laksana'))?->staff_id,
            'kamituwa' => $signerRows->first(fn ($assignment) => str_contains(mb_strtolower((string) $assignment->position), 'kamituwa'))?->staff_id,
            'ulu-ulu' => $signerRows->first(fn ($assignment) => str_contains(str_replace(' ', '', mb_strtolower((string) $assignment->position)), 'ulu-ulu'))?->staff_id,
            'jagabaya' => $signerRows->first(fn ($assignment) => str_contains(mb_strtolower((string) $assignment->position), 'jagabaya'))?->staff_id,
        ];

        // Posisi penandatangan mengikuti konfigurasi template. Jika role
        // tertentu belum tersedia di database, gunakan signer utama sebagai
        // fallback agar foreign key tetap valid.
        $signerRoleByCode = [
            'SKBK' => 'lurah',
            'SKU' => 'kamituwa',
            'SKUM' => 'lurah',
            'SKD' => 'ulu-ulu',
            'SKTM' => 'kaur danarta',
            'SKP' => 'kaur tata laksana',
            'SKK' => 'jagabaya',
            'SKJ' => 'kaur tata laksana',
            'SKCK' => 'lurah',
            'SKTA' => 'lurah',
            'SKTH' => 'lurah',
            'SKC' => 'jagabaya',
            'SPKTP' => 'kaur tata laksana',
            'SPKIA' => 'kaur tata laksana',
            'SRBBM' => 'kaur tata laksana',
            'SPPWNI' => 'kaur tata laksana',
            'SGC' => 'carik',
            'SMLPI' => 'lurah',
            'SPSKG' => 'lurah',
            'PNP' => 'kamituwa',
            'N2P' => 'kamituwa',
            'PNL' => 'kamituwa',
            'PAK' => 'kaur tata laksana',
            'FPK' => 'kaur tata laksana',
            'LK' => 'kaur tata laksana',
            'SKAK' => 'kaur tata laksana',
            'PPKT' => 'kaur tata laksana',
            'LKLD' => 'kaur tata laksana',
            'SPPD' => 'kaur tata laksana',
            'SPBNI' => 'kaur tata laksana',
            'SPTMDK' => 'kaur tata laksana',
            'SPBMLP' => 'kamituwa',
            'SPTJMPSI' => 'ulu-ulu',
            'SKDN' => 'kamituwa',
            'SPU' => 'kaur tata laksana',
            'N1P' => 'kamituwa',
            'N4P' => 'kamituwa',
            'N5P' => 'kamituwa',
            'N6P' => 'kamituwa',
            'SKWNP' => 'kamituwa',
            'SKWHP' => 'kamituwa',
            'SPTKP' => 'kamituwa',
            'SKNNP' => 'kamituwa',
            'N1L' => 'kamituwa',
            'N4L' => 'kamituwa',
            'SKDPAK' => 'kaur tata laksana',
            'SBP' => 'kaur tata laksana',
            'SKKL' => 'kamituwa',
            'SKKM' => 'kaur tata laksana',
        ];

        $types = [
            // Surat keterangan
            ['SKBK', 'Surat Keterangan Belum Kawin', 'Keterangan', 'manual'],
            ['SKU', 'Surat Keterangan Usaha', 'Keterangan', 'digital'],
            ['SKUM', 'Surat Keterangan Umum', 'Keterangan', 'manual'],
            ['SKD', 'Surat Keterangan Domisili', 'Keterangan', 'digital'],
            ['SKTM', 'Surat Keterangan Tidak Mampu', 'Keterangan', 'digital'],
            ['SKP', 'Surat Keterangan Penghasilan', 'Keterangan', 'digital'],
            ['SKK', 'Surat Keterangan Keramaian', 'Keterangan', 'digital'],
            ['SKJ', 'Surat Keterangan Jalan', 'Keterangan', 'digital'],
            ['SKCK', 'Surat Keterangan Mohon SKCK', 'Keterangan', 'manual'],

            // Surat permohonan
            ['SPKTP', 'Surat Permohonan KTP', 'Permohonan', 'digital'],
            ['SPKIA', 'Surat Permohonan Penerbitan KIA', 'Permohonan', 'digital'],
            ['SRBBM', 'Surat Rekomendasi Pembelian Jenis BBM Tertentu', 'Permohonan', 'manual'],
            ['SPPWNI', 'Surat Pengantar Permohonan Pindah WNI', 'Permohonan', 'digital'],
            ['SGC', 'Surat Gugat Cerai', 'Permohonan', 'manual'],
            ['SMLPI', 'Surat Tindak Lanjut Permohonan Izin', 'Permohonan', 'digital'],
            ['SPSKG', 'Surat Penawaran Sewa Kontrak', 'Permohonan', 'manual'],
            ['PNP', 'Data Isian Pendaftaran Nikah', 'Permohonan', 'digital'],
            ['N2P', 'Permohonan Kehendak Nikah', 'Permohonan', 'digital'],
            ['PNL', 'Data Isian Pendaftaran Nikah', 'Permohonan', 'digital'],
            ['PAK', 'Permohonan Akta Kelahiran', 'Permohonan', 'digital'],
            ['FPK', 'Formulir Pelaporan Kelahiran', 'Permohonan', 'digital'],
            ['LK', 'Laporan Kelahiran', 'Permohonan', 'digital'],
            ['SKAK', 'Surat Kuasa Permohonan Akta Kelahiran', 'Permohonan', 'manual'],
            ['PPKT', 'Surat Pencatatan Kelahiran Terlambat', 'Permohonan', 'manual'],
            ['LKLD', 'Laporan Kelahiran Luar Domisili', 'Permohonan', 'digital'],

            // Surat perintah
            ['SPPD', 'SPPD (Surat Perintah Perjalanan Dinas)', 'Perintah', 'digital'],

            // Surat pernyataan
            ['SPBNI', 'Surat Pernyataan Beda Nama/Identitas', 'Pernyataan', 'digital'],
            ['SPTMDK', 'Surat Pernyataan Tidak Memiliki Dokumen Kependudukan', 'Pernyataan', 'digital'],
            ['SPBMLP', 'Surat Pernyataan Belum Menikah Lagi', 'Pernyataan', 'digital'],
            ['SPTJMPSI', 'SPTJM Kebenaran Sebagai Pasangan Suami Istri', 'Pernyataan', 'digital'],

            // Surat pengantar
            ['SKDN', 'Surat Pengantar Duplikat Nikah', 'Pengantar', 'digital'],
            ['SPU', 'Surat Pengantar Umum', 'Pengantar', 'digital'],
            ['N1P', 'Pengantar Nikah', 'Pengantar', 'digital'],
            ['N4P', 'Persetujuan Calon Pengantin', 'Pengantar', 'digital'],
            ['N5P', 'Surat Izin Orang Tua', 'Pengantar', 'digital'],
            ['N6P', 'Surat Keterangan Kematian', 'Pengantar', 'digital'],
            ['SKWNP', 'Surat Keterangan Wali Nikah', 'Pengantar', 'digital'],
            ['SKWHP', 'Surat Keterangan Wali Hakim', 'Pengantar', 'digital'],
            ['SPTKP', 'Surat Pengantar Tes Kesehatan', 'Pengantar', 'digital'],
            ['SKNNP', 'Surat Keterangan Numpang Nikah', 'Pengantar', 'digital'],
            ['N1L', 'Pengantar Nikah', 'Pengantar', 'digital'],
            ['N4L', 'Persetujuan Calon Pengantin', 'Pengantar', 'digital'],

            // Surat keterangan/pendukung lain
            ['SKDPAK', 'Surat Kuasa Dalam Pelayanan Administrasi Kependudukan', 'Keterangan', 'manual'],
            ['SBP', 'Surat Balasan Penelitian', 'Keterangan', 'manual'],
            ['SKKL', 'Surat Keterangan Kelahiran', 'Keterangan', 'digital'],
            ['SKKM', 'Surat Keterangan Kematian', 'Keterangan', 'digital'],
        ];

        $bladeViews = [
            'SKBK' => 'letters.unmarried-status-letter',
            'SKU' => 'letters.business-permit-letter',
            'SKUM' => 'letters.general-statement-letter',
            'SKD' => 'letters.domicile-certificate',
            'SKTM' => 'letters.sktm-general',
            'SKP' => 'letters.income-permit-letter',
            'SKK' => 'letters.event-permit-letter',
            'SKJ' => 'letters.travel-permit-letter',
            'SKCK' => 'letters.skck-referral-letter',
            'SPKTP' => 'letters.ktp-application-form',
            'SPKIA' => 'letters.kia-application-form',
            'SRBBM' => 'letters.fuel-recommendation-letter',
            'SPPWNI' => 'letters.relocation-cover-letter',
            'SGC' => 'letters.divorce-lawsuit-letter',
            'SMLPI' => 'letters.permit-followup-letter',
            'SPSKG' => 'letters.lease-offer-letter',
            'PNP' => 'letters.marriage-women.letters.registration-form',
            'N2P' => 'letters.marriage-women.letters.n2',
            'PNL' => 'letters.married-man.marriage-registration-data-sheet',
            'PAK' => 'letters.birth.birth-certificate-application-form',
            'FPK' => 'letters.birth.birth-report-form',
            'LK' => 'letters.birth.birth-report-statement',
            'SKAK' => 'letters.birth.birth-certificate-power-of-attorney',
            'PPKT' => 'letters.birth.late-birth-registration-approval-decree',
            'LKLD' => 'letters.birth.out-of-domicile-birth-report',
            'SPPD' => 'letters.duty-travel-order-letter',
            'SPBNI' => 'letters.identity-discrepancy-statement-letter',
            'SPTMDK' => 'letters.population-document-statement-letter',
            'SPBMLP' => 'letters.marriage-women.letters.unmarried-statement',
            'SPTJMPSI' => 'letters.birth.spousal-relationship-responsibility-statement',
            'SKDN' => 'letters.marriage-certificate-duplicate-letter',
            'SPU' => 'letters.general-cover-letter',
            'N1P' => 'letters.marriage-women.letters.n1',
            'N4P' => 'letters.marriage-women.letters.n4',
            'N5P' => 'letters.marriage-women.letters.n5',
            'N6P' => 'letters.marriage-women.letters.n6',
            'SKWNP' => 'letters.marriage-women.letters.guardian-statement',
            'SKWHP' => 'letters.marriage-women.letters.judge-guardian',
            'SPTKP' => 'letters.marriage-women.letters.health-referral',
            'SKNNP' => 'letters.marriage-women.letters.numpang-nikah',
            'N1L' => 'letters.married-man.marriage-introduction-letter',
            'N4L' => 'letters.married-man.bride-groom-consent-letter',
            'SKDPAK' => 'letters.population-service-authorization-letter',
            'SBP' => 'letters.research-response-letter',
            'SKKL' => 'letters.birth.birth-attestation-letter',
            'SKKM' => 'letters.death.death-certificate',
        ];

        foreach ($types as [$code, $name, $category, $signatureMethod]) {
            $signerRole = $signerRoleByCode[$code] ?? 'kaur tata laksana';
            $signerId = $signerIdsByRole[$signerRole] ?? $defaultSignerId;

            DB::table('letter_types')->updateOrInsert(
                ['code' => $code],
                [
                    'letter_name' => $name,
                    'category' => $category,
                    'description' => "Layanan {$name}.",
                    'blade_view' => $bladeViews[$code] ?? null,
                    'number_prefix' => $code . '/',
                    'classification_index' => LetterClassificationIndexCatalog::forCode($code),
                    'processing_time' => '1 hari',
                    'signature_method' => $signatureMethod,
                    'signer_id' => $signerId,
                    'is_online' => in_array($code, self::ONLINE_CODES, true),
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        foreach (AdditionalLetterTemplateCatalog::all() as $template) {
            $signerId = $signerIdsByRole[$template['signerRole']] ?? $defaultSignerId;

            DB::table('letter_types')->updateOrInsert(
                ['code' => $template['code']],
                [
                    'letter_name' => $template['name'],
                    'category' => $template['category'],
                    'description' => "Layanan {$template['name']}.",
                    'blade_view' => $template['bladeView'],
                    'number_prefix' => $template['code'] . '/',
                    'classification_index' => LetterClassificationIndexCatalog::forCode($template['code']),
                    'processing_time' => '1 hari',
                    'signature_method' => $template['signatureMethod'],
                    'signer_id' => $signerId,
                    'is_online' => in_array($template['code'], self::ONLINE_CODES, true),
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }

        DB::table('letter_types')
            ->whereNotIn('code', self::ONLINE_CODES)
            ->update(['is_online' => false]);
    }
}
