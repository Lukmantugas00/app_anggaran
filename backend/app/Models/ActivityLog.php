<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[HasFactory]
class ActivityLog extends Model
{
    protected $fillable = [
        'timestamp',
        'user_id',
        'user_name',
        'user_role',
        'action',
        'module',
        'detail',
        'severity',
        'category',
        'record_id',
        'record_label',
        'target_route',
        'old_values',
        'new_values',
        'notes',
    ];

    protected $casts = [
        'timestamp' => 'datetime',
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    /**
     * Audit trail is append-only: rows can be created but never changed or removed
     * through the application (no update/delete endpoint exists either).
     */
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Log aktivitas tidak dapat diubah.'));
        static::deleting(fn () => throw new \LogicException('Log aktivitas tidak dapat dihapus.'));
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
