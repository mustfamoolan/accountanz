<?php

namespace App\Http\Controllers;

use App\Models\Investor;
use App\Models\InvestorTransaction;
use App\Services\InvestorVaultService;
use App\Services\SimpleXlsxExporter;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InvestorController extends Controller
{
    public function __construct(protected InvestorVaultService $vaultService)
    {
    }

    /**
     * Build a filtered query for investor transactions (single investor or all investors).
     */
    protected function buildTransactionsQuery(Request $request, ?Investor $investor = null): Builder
    {
        $query = InvestorTransaction::with(['creator', 'investor'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id');

        if ($investor) {
            $query->where('investor_id', $investor->id);
        } elseif ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function (Builder $q) use ($search) {
                $q->where('reference_no', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('investor', function (Builder $invQ) use ($search) {
                        $invQ->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('from_date')) {
            $query->whereDate('transaction_date', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('transaction_date', '<=', $request->to_date);
        }

        if ($request->filled('type')) {
            if ($request->type === 'withdrawal') {
                $query->whereIn('type', ['capital_withdrawal', 'profit_withdrawal']);
            } elseif (in_array($request->type, ['deposit', 'profit_deposit', 'capital_withdrawal', 'profit_withdrawal'], true)) {
                $query->where('type', $request->type);
            }
        }

        if ($request->filled('currency') && in_array($request->currency, ['IQD', 'USD'], true)) {
            $query->where('currency', $request->currency);
        }

        return $query;
    }

    /**
     * Transform a transaction model into a consistent frontend payload.
     */
    protected function serializeTransaction(InvestorTransaction $tx): array
    {
        return [
            'id' => $tx->id,
            'reference_no' => $tx->reference_no,
            'type' => $tx->type,
            'type_label' => $tx->type_label,
            'amount' => (float) $tx->amount,
            'currency' => $tx->currency,
            'balance_before' => (float) $tx->balance_before,
            'balance_after' => (float) $tx->balance_after,
            'total_balance_before' => (float) $tx->total_balance_before,
            'total_balance_after' => (float) $tx->total_balance_after,
            'notes' => $tx->notes,
            'transaction_date' => $tx->transaction_date->toISOString(),
            'created_at' => $tx->created_at?->toISOString(),
            'creator' => $tx->creator ? ['name' => $tx->creator->name] : null,
            'investor' => $tx->investor ? [
                'id' => $tx->investor->id,
                'name' => $tx->investor->name,
                'code' => $tx->investor->code,
            ] : null,
        ];
    }

    /**
     * Summarize totals for a filtered transactions query.
     */
    protected function summarizeTransactions(Builder $query): array
    {
        return [
            'totalDeposits' => (float) (clone $query)->where('type', 'deposit')->sum('amount'),
            'totalProfitDeposits' => (float) (clone $query)->where('type', 'profit_deposit')->sum('amount'),
            'totalWithdrawals' => (float) (clone $query)->whereIn('type', ['capital_withdrawal', 'profit_withdrawal'])->sum('amount'),
            'totalDepositsIqd' => (float) (clone $query)->where('type', 'deposit')->where('currency', 'IQD')->sum('amount'),
            'totalDepositsUsd' => (float) (clone $query)->where('type', 'deposit')->where('currency', 'USD')->sum('amount'),
            'totalProfitDepositsIqd' => (float) (clone $query)->where('type', 'profit_deposit')->where('currency', 'IQD')->sum('amount'),
            'totalProfitDepositsUsd' => (float) (clone $query)->where('type', 'profit_deposit')->where('currency', 'USD')->sum('amount'),
            'totalWithdrawalsIqd' => (float) (clone $query)->whereIn('type', ['capital_withdrawal', 'profit_withdrawal'])->where('currency', 'IQD')->sum('amount'),
            'totalWithdrawalsUsd' => (float) (clone $query)->whereIn('type', ['capital_withdrawal', 'profit_withdrawal'])->where('currency', 'USD')->sum('amount'),
            'transactionsCount' => (clone $query)->count(),
        ];
    }

    public function index(Request $request)
    {
        $investorsQuery = Investor::withCount('transactions')
            ->withSum([
                'transactions as deposited_iqd' => fn ($q) => $q->where('type', 'deposit')->where('currency', 'IQD'),
            ], 'amount')
            ->withSum([
                'transactions as deposited_usd' => fn ($q) => $q->where('type', 'deposit')->where('currency', 'USD'),
            ], 'amount')
            ->orderBy('name');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $investorsQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $investors = $investorsQuery->get();

        $totalCapital = (float) Investor::sum('capital_balance');
        $totalProfits = (float) Investor::sum('profit_balance');
        $totalCapitalUsd = (float) Investor::sum('capital_balance_usd');
        $totalProfitsUsd = (float) Investor::sum('profit_balance_usd');
        $totalWithdrawnCapital = (float) Investor::sum('total_withdrawn_capital');
        $totalWithdrawnProfits = (float) Investor::sum('total_withdrawn_profits');
        $investorsCount = Investor::count();

        // Filtered log across all investors (used for PDF/Print & period summary)
        $logQuery = $this->buildTransactionsQuery($request);
        $allLogTransactions = (clone $logQuery)->get()->map(fn (InvestorTransaction $tx) => $this->serializeTransaction($tx));
        $periodStats = $this->summarizeTransactions($logQuery);

        return Inertia::render('Investors/Index', [
            'investors' => $investors,
            'allLogTransactions' => $allLogTransactions,
            'periodStats' => $periodStats,
            'filters' => [
                'search' => $request->input('search', ''),
                'from_date' => $request->input('from_date', ''),
                'to_date' => $request->input('to_date', ''),
                'type' => $request->input('type', ''),
            ],
            'stats' => [
                'totalCapital' => $totalCapital,
                'totalProfits' => $totalProfits,
                'totalBalance' => $totalCapital + $totalProfits,
                'totalBalanceIqd' => $totalCapital + $totalProfits,
                'totalBalanceUsd' => $totalCapitalUsd + $totalProfitsUsd,
                'totalWithdrawnCapital' => $totalWithdrawnCapital,
                'totalWithdrawnProfits' => $totalWithdrawnProfits,
                'totalWithdrawn' => $totalWithdrawnCapital + $totalWithdrawnProfits,
                'investorsCount' => $investorsCount,
            ],
        ]);
    }

    /**
     * Export filtered log across all investors to Excel (.xlsx).
     */
    public function exportExcel(Request $request, SimpleXlsxExporter $exporter)
    {
        $transactions = $this->buildTransactionsQuery($request)->get();

        $headers = [
            '#',
            'كود المستثمر',
            'اسم المستثمر',
            'نوع العملية',
            'المبلغ',
            'العملة',
            'الرصيد قبل',
            'الرصيد بعد',
            'إجمالي الخزنة بعد',
            'الملاحظة',
            'تاريخ العملية',
            'المسؤول',
            'وقت التسجيل',
        ];

        $rows = [];
        foreach ($transactions as $index => $tx) {
            $rows[] = [
                $index + 1,
                $tx->investor?->code ?? '-',
                $tx->investor?->name ?? '-',
                $tx->type_label,
                (float) $tx->amount,
                $tx->currency,
                (float) $tx->balance_before,
                (float) $tx->balance_after,
                (float) $tx->total_balance_after,
                $tx->notes ?: '-',
                $tx->transaction_date->format('Y-m-d'),
                $tx->creator?->name ?? 'النظام',
                $tx->created_at ? $tx->created_at->format('Y-m-d H:i') : '-',
            ];
        }

        $periodSuffix = '';
        if ($request->filled('from_date') || $request->filled('to_date')) {
            $periodSuffix = '_' . ($request->input('from_date') ?: 'start') . '_to_' . ($request->input('to_date') ?: 'now');
        }

        return $exporter->download(
            'سجل_المستثمرين' . $periodSuffix . '_' . date('Y-m-d'),
            'سجل المستثمرين',
            $headers,
            $rows,
            [6, 14, 24, 18, 16, 10, 16, 16, 18, 32, 14, 18, 18]
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'currency' => 'nullable|in:IQD,USD',
            'notes' => 'nullable|string|max:1000',
        ], [
            'name.required' => 'يرجى إدخال اسم المستثمر.',
        ]);

        // Generate unique code (e.g. INV-001)
        $nextNumber = (int) (Investor::max('id') ?? 0) + 1;
        do {
            $code = 'INV-' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
            $nextNumber++;
        } while (Investor::where('code', $code)->exists());

        $investor = Investor::create([
            'name' => trim($validated['name']),
            'phone' => !empty($validated['phone']) ? trim($validated['phone']) : null,
            'currency' => $validated['currency'] ?? 'IQD',
            'notes' => !empty($validated['notes']) ? trim($validated['notes']) : null,
            'code' => $code,
            'capital_balance' => 0.00,
            'profit_balance' => 0.00,
            'capital_balance_usd' => 0.00,
            'profit_balance_usd' => 0.00,
            'total_withdrawn_capital' => 0.00,
            'total_withdrawn_profits' => 0.00,
            'total_withdrawn_capital_usd' => 0.00,
            'total_withdrawn_profits_usd' => 0.00,
            'profit_rate' => 0.00,
            'status' => 'active',
        ]);

        return back()->with('success', "تمت إضافة المستثمر [{$investor->name}] وإنشاء خزنته الخاصة بكود {$investor->code} بنجاح.");
    }

    public function show(Request $request, Investor $investor)
    {
        $transactionsQuery = $this->buildTransactionsQuery($request, $investor);

        $transactions = (clone $transactionsQuery)
            ->paginate(25)
            ->through(fn (InvestorTransaction $tx) => $this->serializeTransaction($tx))
            ->withQueryString();

        $allTransactions = (clone $transactionsQuery)
            ->get()
            ->map(fn (InvestorTransaction $tx) => $this->serializeTransaction($tx));

        $overallBase = InvestorTransaction::where('investor_id', $investor->id);

        return Inertia::render('Investors/Show', [
            'investor' => $investor,
            'transactions' => $transactions,
            'allTransactions' => $allTransactions,
            'filters' => [
                'from_date' => $request->input('from_date', ''),
                'to_date' => $request->input('to_date', ''),
                'type' => $request->input('type', ''),
                'currency' => $request->input('currency', ''),
            ],
            'periodStats' => $this->summarizeTransactions($transactionsQuery),
            'vaultStats' => $this->summarizeTransactions($overallBase),
        ]);
    }

    /**
     * Export single investor's filtered vault log to Excel (.xlsx).
     */
    public function exportInvestorExcel(Request $request, Investor $investor, SimpleXlsxExporter $exporter)
    {
        $query = $this->buildTransactionsQuery($request, $investor);
        $transactions = (clone $query)->get();
        $summary = $this->summarizeTransactions($query);

        $headers = [
            '#',
            'نوع العملية',
            'المبلغ',
            'العملة',
            'الرصيد قبل',
            'الرصيد بعد',
            'إجمالي الخزنة بعد',
            'الملاحظة',
            'تاريخ العملية',
            'المسؤول',
            'وقت التسجيل',
        ];

        $rows = [];
        foreach ($transactions as $index => $tx) {
            $rows[] = [
                $index + 1,
                $tx->type_label,
                (float) $tx->amount,
                $tx->currency,
                (float) $tx->balance_before,
                (float) $tx->balance_after,
                (float) $tx->total_balance_after,
                $tx->notes ?: '-',
                $tx->transaction_date->format('Y-m-d'),
                $tx->creator?->name ?? 'النظام',
                $tx->created_at ? $tx->created_at->format('Y-m-d H:i') : '-',
            ];
        }

        // Append period totals summary rows (both IQD & USD respecting active currency filter)
        $currencyFilter = $request->input('currency', '');
        $rows[] = [];
        if ($currencyFilter === '' || $currencyFilter === 'IQD') {
            $rows[] = ['', 'إجمالي الإيداعات في الفترة (دينار)', $summary['totalDepositsIqd'], 'IQD'];
            $rows[] = ['', 'إجمالي السحوبات في الفترة (دينار)', $summary['totalWithdrawalsIqd'], 'IQD'];
        }
        if ($currencyFilter === '' || $currencyFilter === 'USD') {
            $rows[] = ['', 'إجمالي الإيداعات في الفترة (دولار)', $summary['totalDepositsUsd'], 'USD'];
            $rows[] = ['', 'إجمالي السحوبات في الفترة (دولار)', $summary['totalWithdrawalsUsd'], 'USD'];
        }

        $periodSuffix = '';
        if ($request->filled('from_date') || $request->filled('to_date')) {
            $periodSuffix = '_' . ($request->input('from_date') ?: 'start') . '_to_' . ($request->input('to_date') ?: 'now');
        }

        return $exporter->download(
            "كشف_حساب_{$investor->code}_{$investor->name}" . $periodSuffix,
            $investor->name,
            $headers,
            $rows,
            [6, 20, 16, 10, 16, 16, 18, 32, 14, 18, 18]
        );
    }

    public function update(Request $request, Investor $investor)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'status' => 'required|in:active,inactive',
            'notes' => 'nullable|string|max:1000',
        ], [
            'name.required' => 'يرجى إدخال اسم المستثمر.',
        ]);

        $investor->update([
            'name' => trim($validated['name']),
            'phone' => !empty($validated['phone']) ? trim($validated['phone']) : null,
            'status' => $validated['status'],
            'notes' => !empty($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        return back()->with('success', 'تم تحديث بيانات المستثمر بنجاح.');
    }

    public function deposit(Request $request, Investor $investor)
    {
        $validated = $request->validate([
            'currency' => 'nullable|in:IQD,USD',
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ], [
            'currency.in' => 'العملة يجب أن تكون دينار (IQD) أو دولار (USD).',
            'amount.required' => 'يرجى إدخال مبلغ الإيداع.',
            'amount.min' => 'يجب أن يكون مبلغ الإيداع أكبر من الصفر.',
            'transaction_date.required' => 'يرجى تحديد تاريخ العملية.',
        ]);

        try {
            $currency = $validated['currency'] ?? ($investor->currency ?: 'IQD');

            $this->vaultService->deposit(
                $investor,
                (float) $validated['amount'],
                $validated['transaction_date'],
                $validated['notes'] ?? null,
                auth()->id(),
                $currency
            );

            return back()->with('success', 'تم تسجيل الإيداع في خزنة المساهم بنجاح.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function withdraw(Request $request, Investor $investor)
    {
        $validated = $request->validate([
            'currency' => 'nullable|in:IQD,USD',
            'amount' => 'required|numeric|min:0.01',
            'withdraw_from' => 'nullable|in:auto,capital,profit',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ], [
            'currency.in' => 'العملة يجب أن تكون دينار (IQD) أو دولار (USD).',
            'amount.required' => 'يرجى إدخال مبلغ السحب.',
            'amount.min' => 'يجب أن يكون مبلغ السحب أكبر من الصفر.',
            'transaction_date.required' => 'يرجى تحديد تاريخ العملية.',
        ]);

        try {
            $currency = $validated['currency'] ?? ($investor->currency ?: 'IQD');

            $this->vaultService->withdraw(
                $investor,
                (float) $validated['amount'],
                $validated['withdraw_from'] ?? 'auto',
                $validated['transaction_date'],
                $validated['notes'] ?? null,
                auth()->id(),
                $currency
            );

            return back()->with('success', 'تم تسجيل السحب من خزنة المساهم بنجاح.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function depositProfit(Request $request, Investor $investor)
    {
        $validated = $request->validate([
            'currency' => 'nullable|in:IQD,USD',
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ], [
            'currency.in' => 'العملة يجب أن تكون دينار (IQD) أو دولار (USD).',
            'amount.required' => 'يرجى إدخال مبلغ الربح.',
            'amount.min' => 'يجب أن يكون مبلغ الربح أكبر من الصفر.',
            'transaction_date.required' => 'يرجى تحديد تاريخ العملية.',
        ]);

        try {
            $currency = $validated['currency'] ?? ($investor->currency ?: 'IQD');

            $this->vaultService->depositProfit(
                $investor,
                (float) $validated['amount'],
                $validated['transaction_date'],
                $validated['notes'] ?? null,
                auth()->id(),
                $currency
            );

            return back()->with('success', 'تم إيداع الربح في خزنة المساهم بنجاح.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(Investor $investor)
    {
        if ($investor->hasAnyBalance()) {
            return back()->with('error', 'لا يمكن حذف مساهم لديه رصيد في خزنته الخاصة.');
        }

        $investor->delete();

        return redirect()->route('investors.index')->with('success', 'تم حذف المساهم بنجاح.');
    }
}
