<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[HasFactory]
class Indikator extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'kode',
        'tingkat',
        'referensi_id',
        'nama',
        'target',
        'satuan',
        'tahun',
    ];
}
