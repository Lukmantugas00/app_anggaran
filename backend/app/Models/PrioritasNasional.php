<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[HasFactory]
class PrioritasNasional extends Model
{
    use SoftDeletes;

    protected $table = 'prioritas_nasional';

    protected $fillable = [
        'kode',
        'nama',
        'deskripsi',
        'tahun',
        'status',
    ];

    public function provinsi()
    {
        return $this->hasMany(PrioritasProvinsi::class, 'prioritas_nasional_id', 'id');
    }
}
