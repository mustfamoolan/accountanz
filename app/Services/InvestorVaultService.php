<?php

namespace App\Services;

use App\Models\Investor;
use App\Models\InvestorTransaction;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Independent service for managing each investor's private vault.
 * Completely isolated from main Treasury Funds, Banks, and Periodic Inventories.
 */
class InvestorVaultService
{
    /**
     * Generate a unique reference number for an investor vault transaction.
     */
    protected function generateReference(): string
    {
        $date = date('Ymd');
        do {
            $reference = "INVTX-{$date}-" . strtoupper(Str::random(4));
        } while (InvestorTransaction::where('reference_no', $reference)->exists());

        return $reference;
    }

    /**
     * Parse transaction date preserving current time for chronological ordering.
     */
    protected function parseTransactionDate(string $transactionDate): Carbon
    {
        return Carbon::parse($transactionDate)->setTimeFrom(now());
    }

    /**
     * Manual deposit into the investor's private vault (capital balance).
     */
    public function deposit(
        Investor $investor,
        float $amount,
        string $transactionDate,
        ?string $notes = null,
        ?int $userId = null
    ): InvestorTransaction {
        if ($amount <= 0) {
            throw new Exception('يجب أن يكون مبلغ الإيداع أكبر من الصفر.');
        }

        return DB::transaction(function () use ($investor, $amount, $transactionDate, $notes, $userId) {
            $locked = Investor::where('id', $investor->id)->lockForUpdate()->firstOrFail();

            $capitalBefore = (float) $locked->capital_balance;
            $profitBefore = (float) $locked->profit_balance;
            $totalBefore = $capitalBefore + $profitBefore;

            $capitalAfter = $capitalBefore + $amount;
            $totalAfter = $capitalAfter + $profitBefore;

            $locked->capital_balance = $capitalAfter;
            $locked->save();

            return InvestorTransaction::create([
                'investor_id' => $locked->id,
                'reference_no' => $this->generateReference(),
                'type' => 'deposit',
                'amount' => $amount,
                'currency' => $locked->currency ?: 'IQD',
                'balance_before' => $capitalBefore,
                'balance_after' => $capitalAfter,
                'total_balance_before' => $totalBefore,
                'total_balance_after' => $totalAfter,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'transaction_date' => $this->parseTransactionDate($transactionDate),
                'created_by' => $userId ?? auth()->id(),
            ]);
        });
    }

    /**
     * Manual withdrawal from the investor's private vault (from capital or profit).
     */
    public function withdraw(
        Investor $investor,
        float $amount,
        string $withdrawFrom,
        string $transactionDate,
        ?string $notes = null,
        ?int $userId = null
    ): InvestorTransaction {
        if ($amount <= 0) {
            throw new Exception('يجب أن يكون مبلغ السحب أكبر من الصفر.');
        }

        if (!in_array($withdrawFrom, ['capital', 'profit'], true)) {
            throw new Exception('جهة السحب المحددة غير صالحة.');
        }

        return DB::transaction(function () use ($investor, $amount, $withdrawFrom, $transactionDate, $notes, $userId) {
            $locked = Investor::where('id', $investor->id)->lockForUpdate()->firstOrFail();

            $capitalBefore = (float) $locked->capital_balance;
            $profitBefore = (float) $locked->profit_balance;
            $totalBefore = $capitalBefore + $profitBefore;

            if ($withdrawFrom === 'profit') {
                if ($profitBefore < $amount) {
                    throw new Exception('رصيد أرباح المستثمر غير كافٍ. المتوفر: ' . number_format($profitBefore, 2));
                }

                $balanceBefore = $profitBefore;
                $balanceAfter = $profitBefore - $amount;
                $locked->profit_balance = $balanceAfter;
                $locked->total_withdrawn_profits = (float) $locked->total_withdrawn_profits + $amount;
                $type = 'profit_withdrawal';
                $totalAfter = $capitalBefore + $balanceAfter;
            } else {
                if ($capitalBefore < $amount) {
                    throw new Exception('رصيد رأس مال المستثمر غير كافٍ. المتوفر: ' . number_format($capitalBefore, 2));
                }

                $balanceBefore = $capitalBefore;
                $balanceAfter = $capitalBefore - $amount;
                $locked->capital_balance = $balanceAfter;
                $locked->total_withdrawn_capital = (float) $locked->total_withdrawn_capital + $amount;
                $type = 'capital_withdrawal';
                $totalAfter = $balanceAfter + $profitBefore;
            }

            $locked->save();

            return InvestorTransaction::create([
                'investor_id' => $locked->id,
                'reference_no' => $this->generateReference(),
                'type' => $type,
                'amount' => $amount,
                'currency' => $locked->currency ?: 'IQD',
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'total_balance_before' => $totalBefore,
                'total_balance_after' => $totalAfter,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'transaction_date' => $this->parseTransactionDate($transactionDate),
                'created_by' => $userId ?? auth()->id(),
            ]);
        });
    }

    /**
     * Manual profit deposit into the investor's private vault (profit balance).
     */
    public function depositProfit(
        Investor $investor,
        float $amount,
        string $transactionDate,
        ?string $notes = null,
        ?int $userId = null
    ): InvestorTransaction {
        if ($amount <= 0) {
            throw new Exception('يجب أن يكون مبلغ إيداع الربح أكبر من الصفر.');
        }

        return DB::transaction(function () use ($investor, $amount, $transactionDate, $notes, $userId) {
            $locked = Investor::where('id', $investor->id)->lockForUpdate()->firstOrFail();

            $capitalBefore = (float) $locked->capital_balance;
            $profitBefore = (float) $locked->profit_balance;
            $totalBefore = $capitalBefore + $profitBefore;

            $profitAfter = $profitBefore + $amount;
            $totalAfter = $capitalBefore + $profitAfter;

            $locked->profit_balance = $profitAfter;
            $locked->save();

            return InvestorTransaction::create([
                'investor_id' => $locked->id,
                'reference_no' => $this->generateReference(),
                'type' => 'profit_deposit',
                'amount' => $amount,
                'currency' => $locked->currency ?: 'IQD',
                'balance_before' => $profitBefore,
                'balance_after' => $profitAfter,
                'total_balance_before' => $totalBefore,
                'total_balance_after' => $totalAfter,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'transaction_date' => $this->parseTransactionDate($transactionDate),
                'created_by' => $userId ?? auth()->id(),
            ]);
        });
    }
}
