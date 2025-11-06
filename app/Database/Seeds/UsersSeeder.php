<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class UsersSeeder extends Seeder
{
    public function run()
    {
        $data = [
            [
                'username'   => 'operator1',
                'password'   => password_hash('operator123', PASSWORD_ARGON2ID),
                'role'       => 'operator',
                'email'      => 'operator1@sekolah.test',
                'is_active'  => 1,
                'created_at' => date('Y-m-d H:i:s'),
            ]
        ];

        // Masukkan data ke tabel
        $this->db->table('tb_users')->insertBatch($data);
    }
}
