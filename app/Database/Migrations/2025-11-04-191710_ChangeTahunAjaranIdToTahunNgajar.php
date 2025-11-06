<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ChangeTahunAjaranIdToTahunNgajar extends Migration
{
    public function up()
    {
        // Rename kolom dan ubah tipe jadi VARCHAR(9)
        $this->forge->modifyColumn('tb_guru_tahun', [
            'tahun_ajaran_id' => [
                'name'       => 'tahun_ngajar',
                'type'       => 'VARCHAR',
                'constraint' => 9,
                'null'       => false,
            ],
        ]);
    }

    public function down()
    {
        // rollback ke kolom lama INT
        $this->forge->modifyColumn('tb_guru_tahun', [
            'tahun_ngajar' => [
                'name'       => 'tahun_ajaran_id',
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
            ],
        ]);
    }


    // public function up()
    // {
    //     // 1) Drop FK lama
    //     $this->forge->dropForeignKey('tb_guru_tahun', 'tb_guru_tahun_tahun_ajaran_id_foreign');

    //     // 2) Rename kolom dan ubah tipe
    //     $this->forge->modifyColumn('tb_guru_tahun', [
    //         'tahun_ajaran_id' => [
    //             'name'       => 'tahun_ngajar',
    //             'type'       => 'VARCHAR',
    //             'constraint' => 9,
    //             'null'       => false,
    //         ],
    //     ]);

    //     // 3) Buat FK baru ke tabel tahun ajaran
    //     $this->forge->addForeignKey('tahun_ngajar', 'tb_tahun_ajaran', 'id_tahun_ajaran', 'RESTRICT', 'CASCADE');
    // }

    // public function down()
    // {
    //     // Drop FK baru
    //     $this->forge->dropForeignKey('tb_guru_tahun', 'tb_guru_tahun_tahun_ngajar_foreign');

    //     // Rename kembali ke tahun_ajaran_id
    //     $this->forge->modifyColumn('tb_guru_tahun', [
    //         'tahun_ngajar' => [
    //             'name'       => 'tahun_ajaran_id',
    //             'type'       => 'INT',
    //             'constraint' => 11,
    //             'unsigned'   => true,
    //             'null'       => false,
    //         ],
    //     ]);

    //     // Buat FK lama lagi
    //     $this->forge->addForeignKey('tahun_ajaran_id', 'tb_tahun_ajaran', 'id_tahun_ajaran', 'RESTRICT', 'CASCADE');
    // }
}
