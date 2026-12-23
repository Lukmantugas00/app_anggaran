<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[HasFactory]
class SubmissionPeriod extends Model
{
    protected $fillable = [
        'tahap',
        'mulai',
        'selesai',
        'status',
        'keterangan',
    ];

    protected $casts = [
        'mulai' => 'date',
        'selesai' => 'date',
    ];
}
