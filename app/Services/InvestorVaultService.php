<?php

namespace App\Services;

use App\Models\Investor;
use App\Models\InvestorTransaction;
use App\Models\PeriodicInventory;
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
     * Manual withdrawal from the investor's private vault in IQD or USD.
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

        if (!in_array($withdrawFrom, ['auto', 'capital', 'profit'], true)) {
            throw new Exception('جهة السحب المحددة غير صالحة.');
        }

        $cols = $this->resolveCurrencyColumns($currency);

        return DB::transaction(function () use ($investor, $amount, $withdrawFrom, $transactionDate, $notes, $userId, $cols) {
            $locked = Investor::where('id', $investor->id)->lockForUpdate()->firstOrFail();

            $capitalBefore = (float) $locked->{$cols['capital']};
            $profitBefore = (float) $locked->{$cols['profit']};
            $totalBefore = $capitalBefore + $profitBefore;

            if ($withdrawFrom === 'auto') {
                if ($totalBefore < $amount) {
                    throw new Exception('الرصيد المتاح في خزنة المساهم غير كافٍ. المتوفر: ' . number_format($totalBefore, 2) . ' ' . $cols['currency']);
                }

                $fromProfit = min($profitBefore, $amount);
                $fromCapital = $amount - $fromProfit;

                $locked->{$cols['profit']} = $profitBefore - $fromProfit;
                $locked->{$cols['capital']} = $capitalBefore - $fromCapital;
                $locked->{$cols['withdrawn_profits']} = (float) $locked->{$cols['withdrawn_profits']} + $fromProfit;
                $locked->{$cols['withdrawn_capital']} = (float) $locked->{$cols['withdrawn_capital']} + $fromCapital;

                $balanceBefore = $totalBefore;
                $balanceAfter = $totalBefore - $amount;
                $totalAfter = $balanceAfter;
                $type = $fromCapital > 0 ? 'capital_withdrawal' : 'profit_withdrawal';
            } elseif ($withdrawFrom === 'profit') {
                if ($profitBefore < $amount) {
                    throw new Exception('الرصيد المتاح غير كافٍ. المتوفر: ' . number_format($profitBefore, 2) . ' ' . $cols['currency']);
                }

                $balanceBefore = $profitBefore;
                $balanceAfter = $profitBefore - $amount;
                $locked->{$cols['profit']} = $balanceAfter;
                $locked->{$cols['withdrawn_profits']} = (float) $locked->{$cols['withdrawn_profits']} + $amount;
                $type = 'profit_withdrawal';
                $totalAfter = $capitalBefore + $balanceAfter;
            } else {
                if ($capitalBefore < $amount) {
                    throw new Exception('الرصيد المتاح غير كافٍ. المتوفر: ' . number_format($capitalBefore, 2) . ' ' . $cols['currency']);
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
     * Manual or automatic profit deposit into the investor's private vault (profit balance) in IQD or USD.
     */
    public function depositProfit(
        Investor $investor,
        float $amount,
        string $transactionDate,
        ?string $notes = null,
        ?int $userId = null,
        string $currency = 'IQD',
        ?int $periodicInventoryId = null
    ): InvestorTransaction {
        if ($amount <= 0) {
            throw new Exception('يجب أن يكون مبلغ إيداع الربح أكبر من الصفر.');
        }

        $cols = $this->resolveCurrencyColumns($currency);

        return DB::transaction(function () use ($investor, $amount, $transactionDate, $notes, $userId, $cols, $periodicInventoryId) {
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
                'periodic_inventory_id' => $periodicInventoryId,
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

    /**
     * Automatically distribute a periodic inventory's profit (inventory_profit) equally
     * among all active shareholders at the time of inventory creation.
     * Each shareholder's ledger note only displays their own profit and inventory title/date.
     *
     * @return array{distributed: bool, count: int, share: float}
     */
    public function distributeInventoryProfit(PeriodicInventory $inventory, ?int $userId = null): array
    {
        return DB::transaction(function () use ($inventory, $userId) {
            $locked = PeriodicInventory::where('id', $inventory->id)->lockForUpdate()->firstOrFail();

            $totalProfit = round((float) $locked->inventory_profit, 2);
            if ($locked->profit_distributed || $totalProfit <= 0) {
                return [
                    'distributed' => false,
                    'count' => (int) $locked->distributed_investors_count,
                    'share' => (float) $locked->distributed_share_amount,
                ];
            }

            $activeInvestors = Investor::where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $count = $activeInvestors->count();
            if ($count === 0) {
                return [
                    'distributed' => false,
                    'count' => 0,
                    'share' => 0.0,
                ];
            }

            $dateStr = $locked->inventory_date->format('Y-m-d');
            $title = trim((string) ($locked->title ?: "جرد بتاريخ {$dateStr}"));
            $note = str_contains($title, $dateStr)
                ? "ربح {$title}"
                : "ربح {$title} - بتاريخ {$dateStr}";

            $totalUnits = (int) round($totalProfit * 100);
            $baseUnit = intdiv($totalUnits, $count);
            $remainderUnits = $totalUnits % $count;

            foreach ($activeInvestors->values() as $idx => $investor) {
                $share = ($baseUnit + ($idx < $remainderUnits ? 1 : 0)) / 100;
                if ($share > 0) {
                    $this->depositProfit(
                        $investor,
                        $share,
                        $dateStr,
                        $note,
                        $userId,
                        'IQD',
                        $locked->id
                    );
                }
            }

            $averageShare = round($totalProfit / $count, 2);
            $locked->update([
                'profit_distributed' => true,
                'distributed_at' => now(),
                'distributed_investors_count' => $count,
                'distributed_share_amount' => $averageShare,
            ]);

            return [
                'distributed' => true,
                'count' => $count,
                'share' => $averageShare,
            ];
        });
    }
}
