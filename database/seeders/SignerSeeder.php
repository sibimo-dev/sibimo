<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\StaffAssignment;
use App\Models\StaffPerson;

class SignerSeeder extends Seeder
{
    public function run(): void
    {
        // Penandatangan adalah penugasan pada data orang yang sama dengan struktur.
        if (StaffPerson::query()->count() === 0) {
            $this->call(StaffSeeder::class);
        }

        $signers = [
            ['name' => 'Tutik Wahyuningsih, S.Sos., M.AP', 'position' => 'Lurah Kalurahan Bimomartani', 'level' => 'Lurah', 'description' => 'Memimpin penyelenggaraan pemerintahan kalurahan.'],
            ['name' => 'Yudi Priyo Utomo, SE', 'position' => 'Carik', 'level' => 'Carik', 'description' => 'Membantu Lurah dalam tata usaha dan pelayanan administrasi.'],
            ['name' => 'Nanda Mutiara Dewi, S.Psi', 'position' => 'Kaur Danarta', 'level' => 'Kepala Urusan (Sekretariat & Keuangan)', 'description' => 'Mengelola urusan keuangan dan anggaran kalurahan.'],
            ['name' => 'Rasyifa Anom Sudaryono, Amd.Kes', 'position' => 'Kaur Tata Laksana', 'level' => 'Kepala Urusan (Sekretariat & Keuangan)', 'description' => 'Mengelola tata laksana pemerintahan dan administrasi umum.'],
            ['name' => 'Hanang Tri Nugroho, S.Kom', 'position' => 'Kaur Pangripta', 'level' => 'Kepala Urusan (Sekretariat & Keuangan)', 'description' => 'Menyusun perencanaan dan pelaporan pembangunan kalurahan.'],
            ['name' => 'Sutriyana, S.Ag', 'position' => 'Kamituwa', 'level' => 'Kepala Seksi', 'description' => 'Mengoordinasikan urusan kemasyarakatan kalurahan.'],
            ['name' => 'Yordan Ardi Tamara, S.Kom', 'position' => 'Ulu-Ulu', 'level' => 'Kepala Seksi', 'description' => 'Mengelola urusan pengairan dan pertanian kalurahan.'],
            ['name' => 'Rifai Nurmansyah, S.Pd., M.Pd', 'position' => 'Jagabaya', 'level' => 'Kepala Seksi', 'description' => 'Bertanggung jawab atas ketentraman dan ketertiban wilayah.'],
        ];

        StaffAssignment::query()->where('is_signer', true)->update(['is_signer' => false]);

        foreach ($signers as $signer) {
            $person = StaffPerson::query()->firstOrCreate(['name' => $signer['name']]);
            $assignment = StaffAssignment::query()->active()
                ->where('staff_id', $person->id)
                ->where('position', $signer['position'])
                ->first();
            $assignment ??= StaffAssignment::query()->create([
                'staff_id' => $person->id,
                'position' => $signer['position'],
                'start_date' => today()->toDateString(),
            ]);
            $assignment->update(['is_signer' => true, 'description' => $signer['description']]);
        }
    }
}
