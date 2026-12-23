<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[HasFactory]
class Kegiatan extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'kode',
        'nama',
        'program_id',
        'tahun',
        'status',
    ];

    public function program()
    {
        return $this->belongsTo(Program::class, 'program_id', 'id');
    }

    public function subkegiatans()
    {
        return $this->hasMany(Subkegiatan::class, 'kegiatan_id', 'id');
    }
}
