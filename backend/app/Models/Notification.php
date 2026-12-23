<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[HasFactory]
class Notification extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'message',
        'timestamp',
        'read_at',
        'target_route',
        'record_id',
        'record_number',
        'status_change',
        'actor_name',
        'type',
    ];

    protected $casts = [
        'timestamp' => 'datetime',
        'read_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
