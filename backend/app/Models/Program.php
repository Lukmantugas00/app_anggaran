<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[HasFactory]
class Program extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'kode',
        'nama',
        'urusan',
        'opd_id',
        'tahun',
        'status',
    ];

    public function opd()
    {
        return $this->belongsTo(Opd::class, 'opd_id', 'id');
    }

    public function kegiatans()
    {
        return $this->hasMany(Kegiatan::class, 'program_id', 'id');
    }
}
