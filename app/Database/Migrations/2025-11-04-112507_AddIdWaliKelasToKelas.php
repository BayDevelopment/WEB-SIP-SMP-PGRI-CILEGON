<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddIdWaliKelasToKelas extends Migration
{
    public function up()
    {
        // Tambah kolom id_walikelas ke tabel tb_kelas
        $fields = [
            'id_walikelas' => [
                'type'       => 'INT',
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'jurusan', // posisikan setelah kolom jurusan
                'comment'    => 'Relasi ke guru (wali kelas)',
            ],
        ];

        $this->forge->addColumn('tb_kelas', $fields);

        // Jika tabel guru sudah ada dan ingin tambahkan foreign key:
        /*
        $this->db->query("
            ALTER TABLE tb_kelas
            ADD CONSTRAINT fk_tb_kelas_walikelas
            FOREIGN KEY (id_walikelas) REFERENCES tb_guru(id_guru)
            ON DELETE SET NULL ON UPDATE CASCADE
        ");
        */
    }

    public function down()
    {
        // Hapus kolom jika rollback
        $this->forge->dropColumn('tb_kelas', 'id_walikelas');
    }
}
