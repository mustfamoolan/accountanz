<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvestorTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'investor_id',
        'periodic_inventory_id',
        'reference_no',
        'type',
        'amount',
        'currency',
        'balance_before',
        'balance_after',
        'total_balance_before',
        'total_balance_after',
        'notes',
        'transaction_date',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_before' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'total_balance_before' => 'decimal:2',
            'total_balance_after' => 'decimal:2',
            'transaction_date' => 'datetime',
        ];
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(Investor::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function periodicInventory(): BelongsTo
    {
        return $this->belongsTo(PeriodicInventory::class, 'periodic_inventory_id');
    }

    /**
     * Human-readable Arabic label for the transaction type.
     */
    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'deposit' => 'إيداع',
            'capital_withdrawal' => 'سحب (رأس مال)',
            'profit_deposit' => 'إيداع ربح',
            'profit_withdrawal' => 'سحب (أرباح)',
            default => $this->type,
        };
    }
}
