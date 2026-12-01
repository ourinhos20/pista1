<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerMovement extends Model
{
    protected $fillable = ['partner_id', 'finance_entry_id', 'type', 'amount', 'date', 'description', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'date' => 'date'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** Lançamento do financeiro ligado (pró-labore, ou despesa/receita paga do bolso do sócio). */
    public function financeEntry(): BelongsTo
    {
        return $this->belongsTo(FinanceEntry::class);
    }
}
