<?php

namespace App\Http\Controllers;

use App\Models\Fund;
use App\Models\TreasuryTransaction;
use App\Services\SimpleXlsxExporter;
use App\Services\TreasuryService;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TreasuryController extends Controller
{
    public function __construct(protected TreasuryService $treasuryService)
    {
    }

    /**
     * Get or initialize the two vault accounts (IQD & USD)
     */
    protected function getVaultAccounts(): array
    {
        // Check if old FUND-MAIN exists; migrate it to VAULT-IQD seamlessly
        $existingMain = Fund::where('code', 'FUND-MAIN')->first();
        if ($existingMain) {
            $existingMain->update([
                'code' => 'VAULT-IQD',
                'name' => 'الخزنة (دينار)',
                'currency' => 'IQD',
                'notes' => 'الخزنة بالدينار العراقي',
            ]);
        }

        $vaultIqd = Fund::firstOrCreate(
            ['code' => 'VAULT-IQD'],
            [
                'name' => 'الخزنة (دينار)',
                'type' => 'main',
                'currency' => 'IQD',
                'balance' => 0.00,
                'status' => 'active',
                'notes' => 'الخزنة بالدينار العراقي',
            ]
        );

        $vaultUsd = Fund::firstOrCreate(
            ['code' => 'VAULT-USD'],
            [
                'name' => 'الخزنة (دولار)',
                'type' => 'main',
                'currency' => 'USD',
                'balance' => 0.00,
                'status' => 'active',
                'notes' => 'الخزنة بالدولار الأمريكي',
            ]
        );

        return [$vaultIqd, $vaultUsd];
    }

    /**
     * Build a filtered query for vault transactions.
     */
    protected function buildTransactionsQuery(Request $request, array $vaultIds): Builder
    {
        $query = TreasuryTransaction::with(['creator'])
            ->where(function ($q) use ($vaultIds) {
                $q->where(function ($sub) use ($vaultIds) {
                    $sub->where('source_type', Fund::class)->whereIn('source_id', $vaultIds);
                })->orWhere(function ($sub) use ($vaultIds) {
                    $sub->where('destination_type', Fund::class)->whereIn('destination_id', $vaultIds);
                });
            })
            ->whereIn('type', ['deposit', 'withdrawal'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id');

        if ($request->filled('from_date')) {
            $query->whereDate('transaction_date', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('transaction_date', '<=', $request->to_date);
        }

        if ($request->filled('currency') && in_array($request->currency, ['IQD', 'USD'], true)) {
            $query->where('currency', $request->currency);
        }

        if ($request->filled('type') && in_array($request->type, ['deposit', 'withdrawal'], true)) {
            $query->where('type', $request->type);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function (Builder $q) use ($search) {
                $q->where('reference_no', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * Transform a treasury transaction into a consistent frontend payload.
     */
    protected function serializeTransaction(TreasuryTransaction $tx): array
    {
        return [
            'id' => $tx->id,
            'reference_no' => $tx->reference_no,
            'type' => $tx->type,
            'amount' => (float) $tx->amount,
            'currency' => $tx->currency,
            'balance_before' => (float) $tx->balance_before,
            'balance_after' => (float) $tx->balance_after,
            'description' => $tx->description,
            'transaction_date' => $tx->transaction_date->toISOString(),
            'created_at' => $tx->created_at?->toISOString(),
            'creator' => $tx->creator ? ['name' => $tx->creator->name] : null,
        ];
    }

    /**
     * Summarize totals for a filtered transactions query.
     */
    protected function summarizeTransactions(Builder $query): array
    {
        return [
            'totalDepositsIqd' => (float) (clone $query)->where('type', 'deposit')->where('currency', 'IQD')->sum('amount'),
            'totalDepositsUsd' => (float) (clone $query)->where('type', 'deposit')->where('currency', 'USD')->sum('amount'),
            'totalWithdrawalsIqd' => (float) (clone $query)->where('type', 'withdrawal')->where('currency', 'IQD')->sum('amount'),
            'totalWithdrawalsUsd' => (float) (clone $query)->where('type', 'withdrawal')->where('currency', 'USD')->sum('amount'),
            'transactionsCount' => (clone $query)->count(),
        ];
    }

    public function index(Request $request)
    {
        [$vaultIqd, $vaultUsd] = $this->getVaultAccounts();
        $vaultIds = [$vaultIqd->id, $vaultUsd->id];

        $transactionsQuery = $this->buildTransactionsQuery($request, $vaultIds);

        $transactions = (clone $transactionsQuery)
            ->paginate(25)
            ->through(fn (TreasuryTransaction $tx) => $this->serializeTransaction($tx))
            ->withQueryString();

        $allTransactions = (clone $transactionsQuery)
            ->get()
            ->map(fn (TreasuryTransaction $tx) => $this->serializeTransaction($tx));

        $periodStats = $this->summarizeTransactions($transactionsQuery);

        return Inertia::render('Treasury/Index', [
            'vaultIqd' => [
                'id' => $vaultIqd->id,
                'name' => 'الخزنة (دينار)',
                'currency' => 'IQD',
                'balance' => (float) $vaultIqd->balance,
            ],
            'vaultUsd' => [
                'id' => $vaultUsd->id,
                'name' => 'الخزنة (دولار)',
                'currency' => 'USD',
                'balance' => (float) $vaultUsd->balance,
            ],
            'transactions' => $transactions,
            'allTransactions' => $allTransactions,
            'filters' => [
                'from_date' => $request->input('from_date', ''),
                'to_date' => $request->input('to_date', ''),
                'currency' => $request->input('currency', ''),
                'type' => $request->input('type', ''),
                'search' => $request->input('search', ''),
            ],
            'stats' => [
                'balanceIqd' => (float) $vaultIqd->balance,
                'balanceUsd' => (float) $vaultUsd->balance,
                'totalDepositsIqd' => $periodStats['totalDepositsIqd'],
                'totalDepositsUsd' => $periodStats['totalDepositsUsd'],
                'totalWithdrawalsIqd' => $periodStats['totalWithdrawalsIqd'],
                'totalWithdrawalsUsd' => $periodStats['totalWithdrawalsUsd'],
                'transactionsCount' => $periodStats['transactionsCount'],
            ],
        ]);
    }

    /**
     * Export filtered vault transactions to Excel (.xlsx).
     */
    public function exportExcel(Request $request, SimpleXlsxExporter $exporter)
    {
        [$vaultIqd, $vaultUsd] = $this->getVaultAccounts();
        $vaultIds = [$vaultIqd->id, $vaultUsd->id];

        $query = $this->buildTransactionsQuery($request, $vaultIds);
        $transactions = (clone $query)->get();
        $summary = $this->summarizeTransactions($query);

        $headers = [
            '#',
            'رقم الحركة',
            'نوع العملية',
            'المبلغ',
            'العملة',
            'الرصيد قبل',
            'الرصيد بعد',
            'التفاصيل والبيان',
            'تاريخ العملية',
            'المسؤول',
            'وقت التسجيل',
        ];

        $rows = [];
        foreach ($transactions as $index => $tx) {
            $rows[] = [
                $index + 1,
                $tx->reference_no,
                $tx->type === 'deposit' ? 'إيداع' : 'سحب',
                (float) $tx->amount,
                $tx->currency,
                (float) $tx->balance_before,
                (float) $tx->balance_after,
                $tx->description ?: '-',
                $tx->transaction_date->format('Y-m-d'),
                $tx->creator?->name ?? 'النظام',
                $tx->created_at ? $tx->created_at->format('Y-m-d H:i') : '-',
            ];
        }

        // Append period summary rows matching the active currency filter
        $currencyFilter = $request->input('currency', '');
        $rows[] = [];
        if ($currencyFilter === '' || $currencyFilter === 'IQD') {
            $rows[] = ['', '', 'إجمالي الإيداعات (دينار)', $summary['totalDepositsIqd'], 'IQD'];
            $rows[] = ['', '', 'إجمالي السحوبات (دينار)', $summary['totalWithdrawalsIqd'], 'IQD'];
            $rows[] = ['', '', 'الرصيد الحالي في الخزنة (دينار)', (float) $vaultIqd->balance, 'IQD'];
        }
        if ($currencyFilter === '' || $currencyFilter === 'USD') {
            $rows[] = ['', '', 'إجمالي الإيداعات (دولار)', $summary['totalDepositsUsd'], 'USD'];
            $rows[] = ['', '', 'إجمالي السحوبات (دولار)', $summary['totalWithdrawalsUsd'], 'USD'];
            $rows[] = ['', '', 'الرصيد الحالي في الخزنة (دولار)', (float) $vaultUsd->balance, 'USD'];
        }

        $periodSuffix = '';
        if ($request->filled('from_date') || $request->filled('to_date')) {
            $periodSuffix = '_' . ($request->input('from_date') ?: 'start') . '_to_' . ($request->input('to_date') ?: 'now');
        }
        $currencySuffix = in_array($currencyFilter, ['IQD', 'USD'], true) ? '_' . $currencyFilter : '';

        return $exporter->download(
            'كشف_الخزنة' . $currencySuffix . $periodSuffix . '_' . date('Y-m-d'),
            'كشف الخزنة',
            $headers,
            $rows,
            [6, 20, 14, 16, 10, 16, 16, 36, 14, 18, 18]
        );
    }

    public function deposit(Request $request)
    {
        $validated = $request->validate([
            'currency' => 'required|in:IQD,USD',
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => 'required|date',
            'description' => 'required|string|max:1000',
        ], [
            'currency.required' => 'يرجى اختيار العملة (دينار أو دولار).',
            'amount.required' => 'يرجى إدخال مبلغ الإيداع.',
            'amount.min' => 'يجب أن يكون المبلغ أكبر من الصفر.',
            'transaction_date.required' => 'يرجى تحديد تاريخ العملية.',
            'description.required' => 'يرجى كتابة تفاصيل العملية.',
        ]);

        try {
            [$vaultIqd, $vaultUsd] = $this->getVaultAccounts();
            $targetVault = $validated['currency'] === 'USD' ? $vaultUsd : $vaultIqd;

            $this->treasuryService->deposit(
                $targetVault,
                (float) $validated['amount'],
                $validated['description'],
                auth()->id(),
                $validated['transaction_date']
            );

            return back()->with('success', 'تم تسجيل الإيداع في الخزنة بنجاح.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function withdraw(Request $request)
    {
        $validated = $request->validate([
            'currency' => 'required|in:IQD,USD',
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => 'required|date',
            'description' => 'required|string|max:1000',
        ], [
            'currency.required' => 'يرجى اختيار العملة (دينار أو دولار).',
            'amount.required' => 'يرجى إدخال مبلغ السحب.',
            'amount.min' => 'يجب أن يكون المبلغ أكبر من الصفر.',
            'transaction_date.required' => 'يرجى تحديد تاريخ العملية.',
            'description.required' => 'يرجى كتابة تفاصيل العملية.',
        ]);

        try {
            [$vaultIqd, $vaultUsd] = $this->getVaultAccounts();
            $sourceVault = $validated['currency'] === 'USD' ? $vaultUsd : $vaultIqd;

            $this->treasuryService->withdraw(
                $sourceVault,
                (float) $validated['amount'],
                $validated['description'],
                auth()->id(),
                $validated['transaction_date']
            );

            return back()->with('success', 'تم تسجيل السحب من الخزنة بنجاح.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
