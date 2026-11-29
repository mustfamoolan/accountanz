<?php

namespace App\Http\Controllers;

use App\Models\Investor;
use App\Models\InvestorTransaction;
use App\Services\InvestorVaultService;
use Exception;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InvestorController extends Controller
{
    public function __construct(protected InvestorVaultService $vaultService)
    {
    }

    public function index(Request $request)
    {
        $query = Investor::withCount('transactions')->orderBy('name');

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $investors = $query->get();

        $totalCapital = (float) Investor::sum('capital_balance');
        $totalProfits = (float) Investor::sum('profit_balance');
        $totalWithdrawnCapital = (float) Investor::sum('total_withdrawn_capital');
        $totalWithdrawnProfits = (float) Investor::sum('total_withdrawn_profits');
        $investorsCount = Investor::count();

        return Inertia::render('Investors/Index', [
            'investors' => $investors,
            'filters' => [
                'search' => $request->input('search', ''),
            ],
            'stats' => [
                'totalCapital' => $totalCapital,
                'totalProfits' => $totalProfits,
                'totalBalance' => $totalCapital + $totalProfits,
                'totalWithdrawnCapital' => $totalWithdrawnCapital,
                'totalWithdrawnProfits' => $totalWithdrawnProfits,
                'totalWithdrawn' => $totalWithdrawnCapital + $totalWithdrawnProfits,
                'investorsCount' => $investorsCount,
            ],
        ]);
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
            'total_withdrawn_capital' => 0.00,
            'total_withdrawn_profits' => 0.00,
            'profit_rate' => 0.00,
            'status' => 'active',
        ]);

        return back()->with('success', "تمت إضافة المستثمر [{$investor->name}] وإنشاء خزنته الخاصة بكود {$investor->code} بنجاح.");
    }

    public function show(Request $request, Investor $investor)
    {
        $transactionsQuery = InvestorTransaction::where('investor_id', $investor->id)
            ->with('creator')
            ->orderByDesc('transaction_date')
            ->orderByDesc('id');

        if ($request->filled('from_date')) {
            $transactionsQuery->whereDate('transaction_date', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $transactionsQuery->whereDate('transaction_date', '<=', $request->to_date);
        }

        if ($request->filled('type')) {
            if ($request->type === 'withdrawal') {
                $transactionsQuery->whereIn('type', ['capital_withdrawal', 'profit_withdrawal']);
            } elseif (in_array($request->type, ['deposit', 'profit_deposit', 'capital_withdrawal', 'profit_withdrawal'], true)) {
                $transactionsQuery->where('type', $request->type);
            }
        }

        $transactions = $transactionsQuery->paginate(25)->through(function ($tx) {
            return [
                'id' => $tx->id,
                'reference_no' => $tx->reference_no,
                'type' => $tx->type,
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
            ];
        })->withQueryString();

        $summaryBase = InvestorTransaction::where('investor_id', $investor->id);
        $totalDeposits = (float) (clone $summaryBase)->where('type', 'deposit')->sum('amount');
        $totalProfitDeposits = (float) (clone $summaryBase)->where('type', 'profit_deposit')->sum('amount');
        $totalWithdrawals = (float) (clone $summaryBase)->whereIn('type', ['capital_withdrawal', 'profit_withdrawal'])->sum('amount');

        return Inertia::render('Investors/Show', [
            'investor' => $investor,
            'transactions' => $transactions,
            'filters' => [
                'from_date' => $request->input('from_date', ''),
                'to_date' => $request->input('to_date', ''),
                'type' => $request->input('type', ''),
            ],
            'vaultStats' => [
                'totalDeposits' => $totalDeposits,
                'totalProfitDeposits' => $totalProfitDeposits,
                'totalWithdrawals' => $totalWithdrawals,
                'transactionsCount' => (clone $summaryBase)->count(),
            ],
        ]);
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
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ], [
            'amount.required' => 'يرجى إدخال مبلغ الإيداع.',
            'amount.min' => 'يجب أن يكون مبلغ الإيداع أكبر من الصفر.',
            'transaction_date.required' => 'يرجى تحديد تاريخ العملية.',
        ]);

        try {
            $this->vaultService->deposit(
                $investor,
                (float) $validated['amount'],
                $validated['transaction_date'],
                $validated['notes'] ?? null
            );

            return back()->with('success', 'تم تسجيل الإيداع في خزنة المستثمر الخاصة بنجاح.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function withdraw(Request $request, Investor $investor)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'withdraw_from' => 'required|in:capital,profit',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ], [
            'amount.required' => 'يرجى إدخال مبلغ السحب.',
            'amount.min' => 'يجب أن يكون مبلغ السحب أكبر من الصفر.',
            'withdraw_from.required' => 'يرجى تحديد مصدر السحب (رأس المال أو الأرباح).',
            'transaction_date.required' => 'يرجى تحديد تاريخ العملية.',
        ]);

        try {
            $this->vaultService->withdraw(
                $investor,
                (float) $validated['amount'],
                $validated['withdraw_from'],
                $validated['transaction_date'],
                $validated['notes'] ?? null
            );

            return back()->with('success', 'تم تسجيل السحب من خزنة المستثمر الخاصة بنجاح.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function depositProfit(Request $request, Investor $investor)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
        ], [
            'amount.required' => 'يرجى إدخال مبلغ الربح.',
            'amount.min' => 'يجب أن يكون مبلغ الربح أكبر من الصفر.',
            'transaction_date.required' => 'يرجى تحديد تاريخ العملية.',
        ]);

        try {
            $this->vaultService->depositProfit(
                $investor,
                (float) $validated['amount'],
                $validated['transaction_date'],
                $validated['notes'] ?? null
            );

            return back()->with('success', 'تم إيداع الربح في خزنة المستثمر الخاصة بنجاح.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(Investor $investor)
    {
        if ((float) $investor->capital_balance > 0 || (float) $investor->profit_balance > 0) {
            return back()->with('error', 'لا يمكن حذف مستثمر لديه رصيد في خزنته الخاصة.');
        }

        $investor->delete();

        return redirect()->route('investors.index')->with('success', 'تم حذف المستثمر بنجاح.');
    }
}
