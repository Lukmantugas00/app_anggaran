<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[HasFactory]
class TahunAnggaran extends Model
{
    use SoftDeletes;

    protected $table = 'tahun_anggaran';

    protected $fillable = [
        'tahun',
        'keterangan',
        'status',
    ];

    protected $casts = [
        'tahun' => 'string',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function budgetEntries()
    {
        return $this->hasMany(BudgetEntry::class, 'tahun', 'tahun');
    }
}
