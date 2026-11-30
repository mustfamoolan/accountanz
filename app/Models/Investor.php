<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Investor extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'code',
        'phone',
        'currency',
        'capital_balance',
        'profit_balance',
        'capital_balance_usd',
        'profit_balance_usd',
        'total_withdrawn_capital',
        'total_withdrawn_profits',
        'total_withdrawn_capital_usd',
        'total_withdrawn_profits_usd',
        'profit_rate',
        'status',
        'is_permanent',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'capital_balance' => 'decimal:2',
            'profit_balance' => 'decimal:2',
            'capital_balance_usd' => 'decimal:2',
            'profit_balance_usd' => 'decimal:2',
            'total_withdrawn_capital' => 'decimal:2',
            'total_withdrawn_profits' => 'decimal:2',
            'total_withdrawn_capital_usd' => 'decimal:2',
            'total_withdrawn_profits_usd' => 'decimal:2',
            'profit_rate' => 'decimal:2',
            'is_permanent' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(InvestorTransaction::class)->latest('transaction_date')->latest('id');
    }

    public function invoicePurchases(): HasMany
    {
        return $this->hasMany(InvoiceSaleItem::class)->latest('created_at');
    }

    /**
     * Total Equity of Investor in IQD (Capital + Available Profits)
     */
    public function getTotalEquityAttribute(): float
    {
        return (float) $this->capital_balance + (float) $this->profit_balance;
    }

    /**
     * Total Balance in USD (Capital + Available Profits)
     */
    public function getTotalUsdAttribute(): float
    {
        return (float) $this->capital_balance_usd + (float) $this->profit_balance_usd;
    }

    /**
     * Check whether the investor has zero balance across both IQD and USD
     */
    public function hasAnyBalance(): bool
    {
        return (float) $this->capital_balance > 0
            || (float) $this->profit_balance > 0
            || (float) $this->capital_balance_usd > 0
            || (float) $this->profit_balance_usd > 0;
    }
}

