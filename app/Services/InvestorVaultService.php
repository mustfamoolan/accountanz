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
     * Resolve balance column names for the requested currency (IQD or USD).
     *
     * @return array{currency: string, capital: string, profit: string, withdrawn_capital: string, withdrawn_profits: string}
     */
    protected function resolveCurrencyColumns(string $currency): array
    {
        $normalized = strtoupper(trim($currency));
        if (!in_array($normalized, ['IQD', 'USD'], true)) {
            throw new Exception('العملة المحددة غير صالحة. يجب أن تكون IQD أو USD.');
        }

        if ($normalized === 'USD') {
            return [
                'currency' => 'USD',
                'capital' => 'capital_balance_usd',
                'profit' => 'profit_balance_usd',
                'withdrawn_capital' => 'total_withdrawn_capital_usd',
                'withdrawn_profits' => 'total_withdrawn_profits_usd',
            ];
        }

        return [
            'currency' => 'IQD',
            'capital' => 'capital_balance',
            'profit' => 'profit_balance',
            'withdrawn_capital' => 'total_withdrawn_capital',
            'withdrawn_profits' => 'total_withdrawn_profits',
        ];
    }

    /**
     * Manual deposit into the investor's private vault (capital balance) in IQD or USD.
     */
    public function deposit(
        Investor $investor,
        float $amount,
        string $transactionDate,
        ?string $notes = null,
        ?int $userId = null,
        string $currency = 'IQD'
    ): InvestorTransaction {
        if ($amount <= 0) {
            throw new Exception('يجب أن يكون مبلغ الإيداع أكبر من الصفر.');
        }

        $cols = $this->resolveCurrencyColumns($currency);

        return DB::transaction(function () use ($investor, $amount, $transactionDate, $notes, $userId, $cols) {
            $locked = Investor::where('id', $investor->id)->lockForUpdate()->firstOrFail();

            $capitalBefore = (float) $locked->{$cols['capital']};
            $profitBefore = (float) $locked->{$cols['profit']};
            $totalBefore = $capitalBefore + $profitBefore;

            $capitalAfter = $capitalBefore + $amount;
            $totalAfter = $capitalAfter + $profitBefore;

            $locked->{$cols['capital']} = $capitalAfter;
            $locked->save();

            return InvestorTransaction::create([
                'investor_id' => $locked->id,
                'reference_no' => $this->generateReference(),
                'type' => 'deposit',
                'amount' => $amount,
                'currency' => $cols['currency'],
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
     * Manual withdrawal from the investor's private vault (from capital or profit) in IQD or USD.
     */
    public function withdraw(
        Investor $investor,
        float $amount,
        string $withdrawFrom,
        string $transactionDate,
        ?string $notes = null,
        ?int $userId = null,
        string $currency = 'IQD'
    ): InvestorTransaction {
        if ($amount <= 0) {
            throw new Exception('يجب أن يكون مبلغ السحب أكبر من الصفر.');
        }

        if (!in_array($withdrawFrom, ['capital', 'profit'], true)) {
            throw new Exception('جهة السحب المحددة غير صالحة.');
        }

        $cols = $this->resolveCurrencyColumns($currency);

        return DB::transaction(function () use ($investor, $amount, $withdrawFrom, $transactionDate, $notes, $userId, $cols) {
            $locked = Investor::where('id', $investor->id)->lockForUpdate()->firstOrFail();

            $capitalBefore = (float) $locked->{$cols['capital']};
            $profitBefore = (float) $locked->{$cols['profit']};
            $totalBefore = $capitalBefore + $profitBefore;

            if ($withdrawFrom === 'profit') {
                if ($profitBefore < $amount) {
                    throw new Exception('رصيد أرباح المساهم غير كافٍ. المتوفر: ' . number_format($profitBefore, 2) . ' ' . $cols['currency']);
                }

                $balanceBefore = $profitBefore;
                $balanceAfter = $profitBefore - $amount;
                $locked->{$cols['profit']} = $balanceAfter;
                $locked->{$cols['withdrawn_profits']} = (float) $locked->{$cols['withdrawn_profits']} + $amount;
                $type = 'profit_withdrawal';
                $totalAfter = $capitalBefore + $balanceAfter;
            } else {
                if ($capitalBefore < $amount) {
                    throw new Exception('رصيد رأس مال المساهم غير كافٍ. المتوفر: ' . number_format($capitalBefore, 2) . ' ' . $cols['currency']);
                }

                $balanceBefore = $capitalBefore;
                $balanceAfter = $capitalBefore - $amount;
                $locked->{$cols['capital']} = $balanceAfter;
                $locked->{$cols['withdrawn_capital']} = (float) $locked->{$cols['withdrawn_capital']} + $amount;
                $type = 'capital_withdrawal';
                $totalAfter = $balanceAfter + $profitBefore;
            }

            $locked->save();

            return InvestorTransaction::create([
                'investor_id' => $locked->id,
                'reference_no' => $this->generateReference(),
                'type' => $type,
                'amount' => $amount,
                'currency' => $cols['currency'],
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
     * Manual profit deposit into the investor's private vault (profit balance) in IQD or USD.
     */
    public function depositProfit(
        Investor $investor,
        float $amount,
        string $transactionDate,
        ?string $notes = null,
        ?int $userId = null,
        string $currency = 'IQD'
    ): InvestorTransaction {
        if ($amount <= 0) {
            throw new Exception('يجب أن يكون مبلغ إيداع الربح أكبر من الصفر.');
        }

        $cols = $this->resolveCurrencyColumns($currency);

        return DB::transaction(function () use ($investor, $amount, $transactionDate, $notes, $userId, $cols) {
            $locked = Investor::where('id', $investor->id)->lockForUpdate()->firstOrFail();

            $capitalBefore = (float) $locked->{$cols['capital']};
            $profitBefore = (float) $locked->{$cols['profit']};
            $totalBefore = $capitalBefore + $profitBefore;

            $profitAfter = $profitBefore + $amount;
            $totalAfter = $capitalBefore + $profitAfter;

            $locked->{$cols['profit']} = $profitAfter;
            $locked->save();

            return InvestorTransaction::create([
                'investor_id' => $locked->id,
                'reference_no' => $this->generateReference(),
                'type' => 'profit_deposit',
                'amount' => $amount,
                'currency' => $cols['currency'],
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
