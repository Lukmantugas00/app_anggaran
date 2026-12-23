<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[HasFactory]
class VerificationHistory extends Model
{
    protected $fillable = [
        'budget_entry_id',
        'verifier_id',
        'decision',
        'notes',
    ];

    public function budgetEntry()
    {
        return $this->belongsTo(BudgetEntry::class, 'budget_entry_id', 'id');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verifier_id', 'id');
    }
}
