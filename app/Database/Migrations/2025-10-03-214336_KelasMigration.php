<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class KelasMigration extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id_kelas' => [
                'type'           => 'INT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'nama_kelas' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => false,
            ],
            'tingkat' => [
                'type'       => 'TINYINT',
                'unsigned'   => true,
                'null'       => true, // 1..12 (opsional)
            ],
            'jurusan' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
            ],
            'id_wali_kelas' => [
                'type'       => 'INT',
                'unsigned'   => true,
                'null'       => true, // bisa kosong dulu (belum ada wali kelas)
                'comment'    => 'Relasi ke guru (wali kelas)',
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id_kelas', true);

        // opsional: tambahkan index/foreign key jika tabel guru sudah ada
        // $this->forge->addForeignKey('id_wali_kelas', 'tb_guru', 'id_guru', 'SET NULL', 'CASCADE');

        $this->forge->createTable('tb_kelas', true, [
            'ENGINE'  => 'InnoDB',
            'COMMENT' => 'Data kelas sekolah',
            'DEFAULT CHARSET' => 'utf8mb4'
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('tb_kelas', true);
    }
}
