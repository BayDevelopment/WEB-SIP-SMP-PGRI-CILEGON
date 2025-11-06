<?php

namespace App\Models;

use CodeIgniter\Model;

class GuruTahunanModel extends Model
{
    protected $table            = 'tb_guru_tahun';
    protected $primaryKey       = 'id_guru_tahun';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['guru_id',    'tahun_ngajar',    'status',    'tanggal_masuk',    'tanggal_keluar'];

    // Dates
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    // protected $deletedField  = 'deleted_at';
}
