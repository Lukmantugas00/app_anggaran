<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[HasFactory]
class PrioritasProvinsi extends Model
{
    use SoftDeletes;

    protected $table = 'prioritas_provinsi';

    protected $fillable = [
        'kode',
        'nama',
        'deskripsi',
        'tahun',
        'prioritas_nasional_id',
        'status',
    ];

    public function nasional()
    {
        return $this->belongsTo(PrioritasNasional::class, 'prioritas_nasional_id', 'id');
    }

    public function kabupaten()
    {
        return $this->hasMany(PrioritasKabupaten::class, 'prioritas_provinsi_id', 'id');
    }
}
