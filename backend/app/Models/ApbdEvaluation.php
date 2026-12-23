<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Manually filled APBD evaluation sheet of one fiscal year.
 */
class ApbdEvaluation extends Model
{
    protected $fillable = ['tahun', 'daerah', 'total_belanja', 'pagu_prioritas', 'kesesuaian', 'tahapan'];

    protected function casts(): array
    {
        return [
            'total_belanja' => 'integer',
            'pagu_prioritas' => 'array',
            'kesesuaian' => 'array',
            'tahapan' => 'array',
        ];
    }
}
