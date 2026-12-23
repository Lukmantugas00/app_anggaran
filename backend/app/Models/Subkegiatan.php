<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[HasFactory]
class Subkegiatan extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'kode',
        'nama',
        'kegiatan_id',
        'satuan_default',
        'tahun',
        'status',
    ];

    public function kegiatan()
    {
        return $this->belongsTo(Kegiatan::class, 'kegiatan_id', 'id');
    }
}
