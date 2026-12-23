<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Riwayat import Excel. Status: Pratinjau → Selesai | Gagal | Dibatalkan
 * (data lama dapat berstatus Sebagian dari FASE 3).
 */
class ImportHistory extends Model
{
    protected $fillable = [
        'file_name',
        'file_path',
        'file_hash',
        'file_size',
        'uploaded_by',
        'opd_id',
        'tahun',
        'uploaded_at',
        'confirmed_at',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'total_usulan',
        'imported_usulan',
        'status',
        'failure_reason',
    ];

    /** The stored path of the upload is internal; never expose it. */
    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'invalid_rows' => 'integer',
            'total_usulan' => 'integer',
            'imported_usulan' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'id');
    }

    public function opd(): BelongsTo
    {
        return $this->belongsTo(Opd::class);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class)->orderBy('row_number');
    }
}
