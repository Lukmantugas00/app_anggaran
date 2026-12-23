<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris data dari berkas Excel beserta hasil validasinya.
 * `errors`: [{column, message, suggestion}].
 */
class ImportRow extends Model
{
    protected $fillable = [
        'import_history_id',
        'row_number',
        'no_usulan',
        'raw_data',
        'status',
        'errors',
        'budget_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'raw_data' => 'array',
            'errors' => 'array',
            'row_number' => 'integer',
        ];
    }

    public function importHistory(): BelongsTo
    {
        return $this->belongsTo(ImportHistory::class);
    }

    public function budgetEntry(): BelongsTo
    {
        return $this->belongsTo(BudgetEntry::class);
    }
}
