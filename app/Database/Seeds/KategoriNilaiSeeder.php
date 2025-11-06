<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class KategoriNilaiSeeder extends Seeder
{
    public function run()
    {
        $data = [
            // [
            //     'kode' => 'UTS',
            //     'nama' => 'Ujian Tengah Semester',
            //     'bobot' => 30.00,
            //     'is_wajib' => 1,
            //     'created_at' => date('Y-m-d H:i:s'),
            // ],
            // [
            //     'kode' => 'UAS',
            //     'nama' => 'Ujian Akhir Semester',
            //     'bobot' => 40.00,
            //     'is_wajib' => 1,
            //     'created_at' => date('Y-m-d H:i:s'),
            // ],
            [
                'kode' => 'US',
                'nama' => 'Ujian Sekolah',
                'bobot' => 30.00,
                'is_wajib' => 1,
                'created_at' => date('Y-m-d H:i:s'),
            ]
        ];

        // Insert semua data
        $this->db->table('tb_kategori_nilai')->insertBatch($data);
    }
}
