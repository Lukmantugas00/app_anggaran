<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris rincian anggaran. `jumlah` selalu dihitung server dari volume × harga_satuan.
 */
class BudgetEntryDetail extends Model
{
    /** Batas nominal per baris dan per total (Rp 999 triliun), di bawah batas BIGINT. */
    public const MAX_RUPIAH = 999_999_999_999_999;

    protected $fillable = [
        'budget_entry_id',
        'urutan',
        'uraian',
        'volume',
        'satuan',
        'harga_satuan',
        'jumlah',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'volume' => 'decimal:2',
            'harga_satuan' => 'integer',
            'jumlah' => 'integer',
            'urutan' => 'integer',
        ];
    }

    public function budgetEntry(): BelongsTo
    {
        return $this->belongsTo(BudgetEntry::class);
    }

    /**
     * Jumlah = Volume × Harga Satuan, dibulatkan ke rupiah terdekat (setengah ke atas).
     * Memakai aritmetika desimal string (bcmath) agar bebas galat floating point.
     *
     * @param  numeric-string  $volume  sudah tervalidasi: angka positif, maksimal 2 desimal
     */
    public static function calculateJumlah(string $volume, int $hargaSatuan): string
    {
        $product = bcmul($volume, (string) $hargaSatuan, 2);

        // floor(product + 0.5) untuk bilangan non-negatif
        return bcadd($product, '0.5', 0);
    }
}
