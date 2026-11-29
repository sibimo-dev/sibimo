<?php

namespace Database\Seeders;

use App\Models\StaffAssignment;
use App\Models\StaffPerson;
use Illuminate\Database\Seeder;

class StaffSeeder extends Seeder
{
    public function run(): void
    {
        $photo = static fn (string $file): string => "profile/organization/{$file}";

        $staff = [
            ['Tutik Wahyuningsih, S.Sos., M.AP', 'Lurah Kalurahan Bimomartani', 'Lurah', 'Memimpin penyelenggaraan pemerintahan kalurahan.', 'tutik-wahyuningsih.jpeg'],
            ['Yudi Priyo Utomo, SE', 'Carik', 'Carik', 'Membantu Lurah dalam tata usaha dan pelayanan administrasi.', 'yudi-priyo-utomo.jpeg'],
            ['Nanda Mutiara Dewi, S.Psi', 'Kaur Danarta', 'Kepala Urusan (Sekretariat & Keuangan)', 'Mengelola urusan keuangan dan anggaran kalurahan.', 'nanda-mutiara-dewi.jpeg'],
            ['Rasyifa Anom Sudaryono, Amd.Kes', 'Kaur Tata Laksana', 'Kepala Urusan (Sekretariat & Keuangan)', 'Mengelola tata laksana pemerintahan dan administrasi umum.', null],
            ['Hanang Tri Nugroho, S.Kom', 'Kaur Pangripta', 'Kepala Urusan (Sekretariat & Keuangan)', 'Menyusun perencanaan dan pelaporan pembangunan kalurahan.', 'hanang-tri-nugroho.jpeg'],
            ['Sutriyana, S.Ag', 'Kamituwa', 'Kepala Seksi', 'Mengoordinasikan urusan kemasyarakatan kalurahan.', 'sutriyana.jpeg'],
            ['Yordan Ardi Tamara, S.Kom', 'Ulu-Ulu', 'Kepala Seksi', 'Mengelola urusan pengairan dan pertanian kalurahan.', 'yordan-ardi-tamara.jpeg'],
            ['Rifai Nurmansyah, S.Pd., M.Pd', 'Jagabaya', 'Kepala Seksi', 'Bertanggung jawab atas ketentraman dan ketertiban wilayah.', 'rifai-nurmansyah.jpeg'],
            ['Jaka Widada', 'Dukuh Krebet', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Krebet.', 'jaka-widada.jpeg'],
            ['Angga Wahyu Indra Irawan, S.Pd', 'Dukuh Rogobangsan', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Rogobangsan.', 'angga-wahyu-indra-irawan.jpeg'],
            ['Umi Solikah', 'Dukuh Kalibulus', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Kalibulus.', 'umi-solikah.jpeg'],
            ['Kaharudin', 'Dukuh Macanan', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Macanan.', 'kaharudin.jpeg'],
            ['Mucharom', 'Dukuh Cokrogaten', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Cokrogaten.', 'mucharom.jpeg'],
            ['TH Dwi Wahyu P, Amd', 'Dukuh Purwobinangun', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Purwobinangun.', null],
            ['Sukirman', 'Dukuh Pondok Suruh', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Pondok Suruh.', null],
            ['Sunaryo', 'Dukuh Balong', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Balong.', 'sunaryo.jpeg'],
            ['Suharyono', 'Dukuh Kragilan', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Kragilan.', 'suharyono.jpeg'],
            ['Basuki Wibowo', 'Dukuh Banjarharjo', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Banjarharjo.', 'basuki-wibawa.jpeg'],
            ['Drs. Jazim Thoyibi', 'Dukuh Sorasan', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Sorasan.', 'jazim-thoyibi.jpeg'],
            ['Purnomo', 'Dukuh Koroulon Kidul', 'Dukuh (Kepala Padukuhan)', 'Memimpin wilayah Padukuhan Koroulon Kidul.', null],
            ['Ratna Kurnia Dewi', 'Staff Pamong Kalurahan', 'Staff Pamong Kalurahan', 'Membantu tugas administrasi dan pelayanan kalurahan.', 'ratna-kurnia-dewi.jpg'],
            ['Khoirunnisa Hidaya', 'Staff Pamong Kalurahan', 'Staff Pamong Kalurahan', 'Membantu tugas administrasi dan pelayanan kalurahan.', 'khoirunnisa-hidaya.jpg'],
            ['Mega Dwi Jayanti', 'Staff Pamong Kalurahan', 'Staff Pamong Kalurahan', 'Membantu tugas administrasi dan pelayanan kalurahan.', 'mega-dwi-jayanti.jpg'],
            ['Sigit Raharjo', 'Staff Pamong Kalurahan', 'Staff Pamong Kalurahan', 'Membantu tugas administrasi dan pelayanan kalurahan.', 'sigit-raharjo.jpeg'],
            ['Linggar Yudha Pranata', 'Staff Pamong Kalurahan', 'Staff Pamong Kalurahan', 'Membantu tugas administrasi dan pelayanan kalurahan.', 'linggar-yudha-pranata.jpg'],
            ['Riyanto', 'Staff Pamong Kalurahan', 'Staff Pamong Kalurahan', 'Membantu tugas administrasi dan pelayanan kalurahan.', 'riyanto.jpg'],
        ];

        $regions = \App\Models\Region::all();
        $normalizePosition = static function (string $value): string {
            $value = mb_strtolower(trim($value));
            $value = preg_replace('/^dukuh\s+(?:[ivxlcdm]+\s+|\d+\s+)?/iu', 'dukuh ', $value);
            $value = preg_replace('/^staf\s+pamong\s+kalurahan$/u', 'staff pamong kalurahan', $value);
            return trim((string) preg_replace('/\s+/u', ' ', $value));
        };

        foreach ($staff as [$name, $position, $_level, $description, $filename]) {
            $photoPath = $filename ? $photo($filename) : null;

            $person = StaffPerson::firstOrNew(['name' => $name]);
            $isNewPerson = ! $person->exists;
            if ($photoPath && blank($person->photo)) {
                $person->photo = $photoPath;
            }
            $person->save();

            $padukuhanId = null;
            if (preg_match('/^Dukuh\s+(?:[IVXL]+\s+)?(.+)$/i', $position, $m)) {
                $dukuhName = mb_strtolower(trim($m[1]));
                $hit = $regions->first(fn ($r) => mb_strtolower($r->name) === $dukuhName)
                    ?? $regions->first(fn ($r) => str_contains(mb_strtolower($r->name), $dukuhName)
                        || str_contains($dukuhName, mb_strtolower($r->name)));
                $padukuhanId = $hit?->region_id;
            }

            $assignment = StaffAssignment::query()->active()
                ->where('staff_id', $person->id)
                ->get()
                ->first(fn (StaffAssignment $candidate) =>
                    $normalizePosition($candidate->position) === $normalizePosition($position)
                );

            if ($assignment) {
                $updates = [];
                if (blank($assignment->padukuhan_id) && $padukuhanId) {
                    $updates['padukuhan_id'] = $padukuhanId;
                }
                if (blank($assignment->description) && filled($description)) {
                    $updates['description'] = $description;
                }
                if ($updates) $assignment->update($updates);
            } elseif ($isNewPerson) {
                StaffAssignment::query()->create([
                    'staff_id' => $person->id,
                    'position' => $position,
                    'padukuhan_id' => $padukuhanId,
                    'description' => $description,
                    'is_signer' => false,
                ]);
            }
        }
    }
}
