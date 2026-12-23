<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[HasFactory]
class Opd extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'kode',
        'nama',
        'singkatan',
        'kepala_opd',
        'status',
    ];

    public function users()
    {
        return $this->hasMany(User::class, 'opd_id', 'id');
    }

    public function programs()
    {
        return $this->hasMany(Program::class, 'opd_id', 'id');
    }

    public function budgetEntries()
    {
        return $this->hasMany(BudgetEntry::class, 'opd_id', 'id');
    }
}
