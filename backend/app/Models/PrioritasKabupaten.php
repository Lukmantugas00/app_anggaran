<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[HasFactory]
class PrioritasKabupaten extends Model
{
    use SoftDeletes;

    protected $table = 'prioritas_kabupaten';

    protected $fillable = [
        'kode',
        'nama',
        'deskripsi',
        'tahun',
        'prioritas_provinsi_id',
        'status',
    ];

    public function provinsi()
    {
        return $this->belongsTo(PrioritasProvinsi::class, 'prioritas_provinsi_id', 'id');
    }
}
