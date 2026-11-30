import { useState, useEffect, FormEventHandler } from 'react';
import { Head, useForm, Link, router, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageProps } from '@/types';
import {
    PageHeader,
    StatCard,
    StatGrid,
    DataGrid,
    Column,
    TransactionBadge,
    MoneyDisplay,
} from '@/components/common';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Textarea } from '@/components/ui/textarea';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    User,
    ArrowLeft,
    TrendingUp,
    ArrowUpRight,
    ArrowDownLeft,
    FileText,
    Phone,
    PlusCircle,
    MinusCircle,
    Edit3,
    Filter,
    RotateCcw,
    Calendar,
    StickyNote,
    FileSpreadsheet,
    Printer,
    Coins,
    DollarSign,
} from 'lucide-react';
import { toast } from 'sonner';

interface Investor {
    id: number;
    code: string;
    name: string;
    phone?: string | null;
    currency: 'IQD' | 'USD' | string;
    capital_balance: number | string;
    profit_balance: number | string;
    capital_balance_usd?: number | string;
    profit_balance_usd?: number | string;
    total_withdrawn_capital: number | string;
    total_withdrawn_profits: number | string;
    total_withdrawn_capital_usd?: number | string;
    total_withdrawn_profits_usd?: number | string;
    status: 'active' | 'inactive' | string;
    notes?: string | null;
    created_at?: string;
}

interface Transaction {
    id: number;
    reference_no: string;
    type: 'deposit' | 'capital_withdrawal' | 'profit_deposit' | 'profit_withdrawal' | string;
    type_label?: string;
    amount: number;
    currency: string;
    balance_before: number;
    balance_after: number;
    total_balance_before: number;
    total_balance_after: number;
    notes?: string | null;
    transaction_date: string;
    created_at?: string | null;
    creator?: { name: string } | null;
}

interface PeriodSummary {
    totalDeposits: number;
    totalProfitDeposits: number;
    totalWithdrawals: number;
    totalDepositsIqd?: number;
    totalDepositsUsd?: number;
    totalProfitDepositsIqd?: number;
    totalProfitDepositsUsd?: number;
    totalWithdrawalsIqd?: number;
    totalWithdrawalsUsd?: number;
    transactionsCount: number;
}

interface Props {
    investor: Investor;
    transactions: {
        data: Transaction[];
        links: any[];
        total: number;
    };
    allTransactions?: Transaction[];
    filters: {
        from_date?: string;
        to_date?: string;
        type?: string;
        currency?: string;
    };
    periodStats?: PeriodSummary;
    vaultStats: PeriodSummary;
}

export default function InvestorShow({
    investor,
    transactions,
    allTransactions = [],
    filters,
    periodStats,
    vaultStats,
}: Props) {
    const { flash } = usePage<PageProps>().props;
    const today = new Date().toISOString().split('T')[0];

    const [depositOpen, setDepositOpen] = useState(false);
    const [withdrawOpen, setWithdrawOpen] = useState(false);
    const [depositProfitOpen, setDepositProfitOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);

    // Filter state
    const [fromDate, setFromDate] = useState(filters?.from_date || '');
    const [toDate, setToDate] = useState(filters?.to_date || '');
    const [typeFilter, setTypeFilter] = useState(filters?.type || '');
    const [currencyFilter, setCurrencyFilter] = useState(filters?.currency || '');

    useEffect(() => {
        if (flash?.success) toast.success(flash.success);
        if (flash?.error) toast.error(flash.error);
    }, [flash?.success, flash?.error]);

    const capitalBalance = Number(investor.capital_balance || 0);
    const profitBalance = Number(investor.profit_balance || 0);
    const totalVaultBalanceIqd = capitalBalance + profitBalance;

    const capitalBalanceUsd = Number(investor.capital_balance_usd || 0);
    const profitBalanceUsd = Number(investor.profit_balance_usd || 0);
    const totalVaultBalanceUsd = capitalBalanceUsd + profitBalanceUsd;

    const totalAnyBalance = totalVaultBalanceIqd + totalVaultBalanceUsd;

    const totalWithdrawnIqd =
        Number(investor.total_withdrawn_capital || 0) + Number(investor.total_withdrawn_profits || 0);
    const totalWithdrawnUsd =
        Number(investor.total_withdrawn_capital_usd || 0) + Number(investor.total_withdrawn_profits_usd || 0);

    // 1. Deposit form
    const depositForm = useForm({
        currency: 'IQD' as 'IQD' | 'USD',
        amount: '',
        transaction_date: today,
        notes: '',
    });

    // 2. Withdraw form
    const defaultWithdrawCurrency: 'IQD' | 'USD' =
        totalVaultBalanceIqd <= 0 && totalVaultBalanceUsd > 0 ? 'USD' : 'IQD';
    const defaultWithdrawSource: 'capital' | 'profit' =
        defaultWithdrawCurrency === 'USD'
            ? profitBalanceUsd > 0 && capitalBalanceUsd <= 0
                ? 'profit'
                : 'capital'
            : profitBalance > 0 && capitalBalance <= 0
              ? 'profit'
              : 'capital';

    const withdrawForm = useForm({
        currency: defaultWithdrawCurrency,
        amount: '',
        withdraw_from: defaultWithdrawSource as 'capital' | 'profit',
        transaction_date: today,
        notes: '',
    });

    // 3. Deposit Profit form
    const depositProfitForm = useForm({
        currency: 'IQD' as 'IQD' | 'USD',
        amount: '',
        transaction_date: today,
        notes: '',
    });

    // Edit Investor form
    const editForm = useForm({
        name: investor.name,
        phone: investor.phone || '',
        status: (investor.status as 'active' | 'inactive') || 'active',
        notes: investor.notes || '',
    });

    const openWithdrawModal = () => {
        const preferredCurrency: 'IQD' | 'USD' =
            totalVaultBalanceIqd > 0 ? 'IQD' : totalVaultBalanceUsd > 0 ? 'USD' : 'IQD';
        const cap = preferredCurrency === 'USD' ? capitalBalanceUsd : capitalBalance;
        const prof = preferredCurrency === 'USD' ? profitBalanceUsd : profitBalance;
        const preferredSource: 'capital' | 'profit' =
            cap > 0 ? 'capital' : prof > 0 ? 'profit' : 'capital';

        withdrawForm.setData({
            currency: preferredCurrency,
            amount: '',
            withdraw_from: preferredSource,
            transaction_date: today,
            notes: '',
        });
        setWithdrawOpen(true);
    };

    const handleWithdrawCurrencyChange = (nextCurrency: 'IQD' | 'USD') => {
        const cap = nextCurrency === 'USD' ? capitalBalanceUsd : capitalBalance;
        const prof = nextCurrency === 'USD' ? profitBalanceUsd : profitBalance;
        const nextSource: 'capital' | 'profit' =
            withdrawForm.data.withdraw_from === 'profit'
                ? prof > 0
                    ? 'profit'
                    : cap > 0
                      ? 'capital'
                      : 'profit'
                : cap > 0
                  ? 'capital'
                  : prof > 0
                    ? 'profit'
                    : 'capital';

        withdrawForm.setData({
            ...withdrawForm.data,
            currency: nextCurrency,
            withdraw_from: nextSource,
        });
    };

    const handleDeposit: FormEventHandler = (e) => {
        e.preventDefault();
        depositForm.post(`/investors/${investor.id}/deposit`, {
            onSuccess: () => {
                setDepositOpen(false);
                depositForm.setData({ currency: depositForm.data.currency, amount: '', transaction_date: today, notes: '' });
            },
        });
    };

    const handleWithdraw: FormEventHandler = (e) => {
        e.preventDefault();
        withdrawForm.post(`/investors/${investor.id}/withdraw`, {
            onSuccess: () => {
                setWithdrawOpen(false);
                withdrawForm.setData({
                    currency: withdrawForm.data.currency,
                    amount: '',
                    withdraw_from: defaultWithdrawSource,
                    transaction_date: today,
                    notes: '',
                });
            },
        });
    };

    const handleDepositProfit: FormEventHandler = (e) => {
        e.preventDefault();
        depositProfitForm.post(`/investors/${investor.id}/deposit-profit`, {
            onSuccess: () => {
                setDepositProfitOpen(false);
                depositProfitForm.setData({ currency: depositProfitForm.data.currency, amount: '', transaction_date: today, notes: '' });
            },
        });
    };

    const handleEditSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        editForm.put(`/investors/${investor.id}`, {
            onSuccess: () => setEditOpen(false),
        });
    };

    const applyFilters = (nextType = typeFilter, nextCurrency = currencyFilter) => {
        router.get(
            `/investors/${investor.id}`,
            {
                from_date: fromDate || undefined,
                to_date: toDate || undefined,
                type: nextType || undefined,
                currency: nextCurrency || undefined,
            },
            { preserveState: true, preserveScroll: true }
        );
    };

    const resetFilters = () => {
        setFromDate('');
        setToDate('');
        setTypeFilter('');
        setCurrencyFilter('');
        router.get(`/investors/${investor.id}`, {}, { preserveState: true, preserveScroll: true });
    };

    const buildExportExcelUrl = () => {
        const params = new URLSearchParams();
        if (fromDate) params.set('from_date', fromDate);
        if (toDate) params.set('to_date', toDate);
        if (typeFilter) params.set('type', typeFilter);
        if (currencyFilter) params.set('currency', currencyFilter);
        const qs = params.toString();
        return `/investors/${investor.id}/export-excel${qs ? `?${qs}` : ''}`;
    };

    const handleExportPdf = () => {
        window.print();
    };

    const isCredit = (type: string) => type === 'deposit' || type === 'profit_deposit';

    const columns: Column<Transaction>[] = [
        {
            header: 'رقم المرجع',
            accessorKey: 'reference_no',
            className: 'font-mono font-bold text-xs text-primary whitespace-nowrap',
        },
        {
            header: 'نوع العملية',
            align: 'center',
            cell: (tx) => <TransactionBadge type={tx.type} />,
        },
        {
            header: 'المبلغ',
            align: 'left',
            cell: (tx) => {
                const credit = isCredit(tx.type);
                return (
                    <span
                        className={`font-mono font-bold text-xs sm:text-sm whitespace-nowrap ${
                            credit
                                ? 'text-emerald-600 dark:text-emerald-400'
                                : 'text-rose-600 dark:text-rose-400'
                        }`}
                        dir="ltr"
                    >
                        {credit ? '+' : '-'}
                        {Number(tx.amount).toLocaleString()} {tx.currency}
                    </span>
                );
            },
        },
        {
            header: 'الرصيد قبل ← بعد',
            align: 'left',
            cell: (tx) => (
                <div className="font-mono text-[11px] whitespace-nowrap" dir="ltr">
                    <span className="text-muted-foreground">{Number(tx.balance_before).toLocaleString()}</span>
                    <span className="mx-1 text-muted-foreground">→</span>
                    <span className="font-bold text-foreground">{Number(tx.balance_after).toLocaleString()}</span>
                </div>
            ),
        },
        {
            header: 'إجمالي الخزنة بعد',
            align: 'left',
            cell: (tx) => (
                <MoneyDisplay amount={tx.total_balance_after} currency={tx.currency} size="sm" />
            ),
        },
        {
            header: 'الملاحظة',
            cell: (tx) => (
                <span className="text-xs text-foreground/90 max-w-xs block truncate" title={tx.notes || ''}>
                    {tx.notes || '—'}
                </span>
            ),
        },
        {
            header: 'تاريخ العملية',
            align: 'center',
            cell: (tx) => (
                <span className="font-mono text-[11px] text-muted-foreground whitespace-nowrap" dir="ltr">
                    {new Date(tx.transaction_date).toLocaleDateString('ar-IQ', {
                        year: 'numeric',
                        month: 'short',
                        day: 'numeric',
                    })}
                </span>
            ),
        },
        {
            header: 'سجل التتبع',
            align: 'center',
            cell: (tx) => (
                <div className="text-center whitespace-nowrap">
                    <div className="text-xs font-medium text-foreground">
                        {tx.creator?.name || 'النظام'}
                    </div>
                    {tx.created_at && (
                        <div className="text-[10px] text-muted-foreground font-mono" dir="ltr">
                            {new Date(tx.created_at).toLocaleTimeString('ar-IQ', {
                                hour: '2-digit',
                                minute: '2-digit',
                            })}
                        </div>
                    )}
                </div>
            ),
        },
    ];

    const renderMobileCard = (tx: Transaction) => {
        const credit = isCredit(tx.type);
        return (
            <div className="space-y-1.5 text-xs">
                <div className="flex items-center justify-between">
                    <span className="font-mono font-bold text-primary">{tx.reference_no}</span>
                    <TransactionBadge type={tx.type} />
                </div>
                <div className="flex justify-between items-center font-bold">
                    <span
                        className={`font-mono text-sm ${
                            credit ? 'text-emerald-600' : 'text-rose-600'
                        }`}
                        dir="ltr"
                    >
                        {credit ? '+' : '-'}
                        {Number(tx.amount).toLocaleString()} {tx.currency}
                    </span>
                    <span className="font-mono text-[11px] text-muted-foreground" dir="ltr">
                        {new Date(tx.transaction_date).toLocaleDateString('ar-IQ')}
                    </span>
                </div>
                {tx.notes && (
                    <p className="text-muted-foreground bg-muted/40 px-2 py-1 rounded text-[11px]">
                        {tx.notes}
                    </p>
                )}
                <div className="flex justify-between items-center text-[10px] text-muted-foreground pt-1 border-t border-border/50">
                    <span>
                        الخزنة بعد: <strong className="font-mono">{Number(tx.total_balance_after).toLocaleString()} {tx.currency}</strong>
                    </span>
                    <span>بواسطة: {tx.creator?.name || 'النظام'}</span>
                </div>
            </div>
        );
    };

    const activeCapitalBalance =
        withdrawForm.data.currency === 'USD' ? capitalBalanceUsd : capitalBalance;
    const activeProfitBalance =
        withdrawForm.data.currency === 'USD' ? profitBalanceUsd : profitBalance;
    const availableForWithdraw =
        withdrawForm.data.withdraw_from === 'profit' ? activeProfitBalance : activeCapitalBalance;

    const printRows = allTransactions.length > 0 ? allTransactions : transactions.data;
    const activePeriodStats = periodStats ?? vaultStats;

    return (
        <AuthenticatedLayout header={`خزنة المساهم: ${investor.name}`} activeNav="investors">
            <Head title={`خزنة المساهم: ${investor.name}`} />

            <div className="space-y-6 print:hidden" dir="rtl">
                {/* 1. Header */}
                <PageHeader
                    title={investor.name}
                    description={`خزنة خاصة منفصلة تدعم الدينار (IQD) والدولار (USD)${
                        investor.phone ? ` • الهاتف: ${investor.phone}` : ''
                    }`}
                    icon={User}
                    badge={
                        <div className="flex items-center gap-1.5">
                            <Badge variant="outline" className="font-mono text-xs font-bold text-primary">
                                {investor.code}
                            </Badge>
                            <Badge
                                variant={investor.status === 'active' ? 'default' : 'secondary'}
                                className="text-[10px]"
                            >
                                {investor.status === 'active' ? 'نشط' : 'متوقف'}
                            </Badge>
                        </div>
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                size="sm"
                                onClick={() => setDepositOpen(true)}
                                className="gap-1.5 text-xs h-9 bg-emerald-600 hover:bg-emerald-700 text-white"
                            >
                                <ArrowDownLeft className="h-4 w-4" />
                                <span>إيداع</span>
                            </Button>

                            <Button
                                size="sm"
                                onClick={openWithdrawModal}
                                disabled={totalAnyBalance <= 0}
                                className="gap-1.5 text-xs h-9 bg-rose-600 hover:bg-rose-700 text-white"
                            >
                                <ArrowUpRight className="h-4 w-4" />
                                <span>سحب</span>
                            </Button>

                            <Button
                                size="sm"
                                onClick={() => setDepositProfitOpen(true)}
                                className="gap-1.5 text-xs h-9 bg-teal-600 hover:bg-teal-700 text-white"
                            >
                                <TrendingUp className="h-4 w-4" />
                                <span>إيداع ربح</span>
                            </Button>

                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                    editForm.setData({
                                        name: investor.name,
                                        phone: investor.phone || '',
                                        status: (investor.status as 'active' | 'inactive') || 'active',
                                        notes: investor.notes || '',
                                    });
                                    setEditOpen(true);
                                }}
                                className="gap-1.5 text-xs h-9"
                            >
                                <Edit3 className="h-3.5 w-3.5" />
                                <span>تعديل</span>
                            </Button>

                            <Link href="/investors">
                                <Button variant="ghost" size="sm" className="gap-1.5 text-xs h-9">
                                    <ArrowLeft className="h-3.5 w-3.5" />
                                    <span>رجوع</span>
                                </Button>
                            </Link>
                        </div>
                    }
                />

                {/* Optional investor notes banner */}
                {(investor.notes || investor.phone) && (
                    <Card className="shadow-xs border-border/70 bg-muted/20">
                        <CardContent className="py-3 px-4 flex flex-wrap items-center gap-4 text-xs">
                            {investor.phone && (
                                <div className="flex items-center gap-1.5 text-muted-foreground">
                                    <Phone className="h-3.5 w-3.5 text-primary" />
                                    <span>الهاتف:</span>
                                    <span className="font-mono font-semibold text-foreground" dir="ltr">
                                        {investor.phone}
                                    </span>
                                </div>
                            )}
                            {investor.notes && (
                                <div className="flex items-center gap-1.5 text-muted-foreground">
                                    <StickyNote className="h-3.5 w-3.5 text-amber-600" />
                                    <span>ملاحظة:</span>
                                    <span className="text-foreground font-medium">{investor.notes}</span>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* 2. Dual-Currency Private Vault StatCards */}
                <StatGrid columns={5}>
                    <StatCard
                        title="رصيد الدينار (IQD)"
                        value={totalVaultBalanceIqd}
                        currency="د.ع"
                        color="emerald"
                        icon={Coins}
                        description={`رأس مال: ${capitalBalance.toLocaleString()} | أرباح: ${profitBalance.toLocaleString()}`}
                    />

                    <StatCard
                        title="رصيد الدولار (USD)"
                        value={totalVaultBalanceUsd}
                        currency="$"
                        color="blue"
                        icon={DollarSign}
                        description={`رأس مال: $${capitalBalanceUsd.toLocaleString()} | أرباح: $${profitBalanceUsd.toLocaleString()}`}
                    />

                    <StatCard
                        title="إجمالي المودع"
                        value={vaultStats.totalDepositsIqd ?? vaultStats.totalDeposits}
                        currency="د.ع"
                        color="purple"
                        icon={ArrowDownLeft}
                        description={`وبالدولار: $${(vaultStats.totalDepositsUsd ?? 0).toLocaleString()}`}
                    />

                    <StatCard
                        title="إجمالي المسحوب"
                        value={totalWithdrawnIqd}
                        currency="د.ع"
                        color="amber"
                        icon={ArrowUpRight}
                        description={`وبالدولار: $${totalWithdrawnUsd.toLocaleString()}`}
                    />

                    <StatCard
                        title="إجمالي الأرباح"
                        value={vaultStats.totalProfitDepositsIqd ?? vaultStats.totalProfitDeposits}
                        currency="د.ع"
                        color="primary"
                        icon={TrendingUp}
                        description={`وبالدولار: $${(vaultStats.totalProfitDepositsUsd ?? 0).toLocaleString()}`}
                    />
                </StatGrid>

                {/* 3. Filter Bar & Export Actions */}
                <div className="bg-card p-3.5 rounded-xl border border-border shadow-xs space-y-3">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="space-y-1 min-w-[140px]">
                                <Label className="text-[11px] text-muted-foreground flex items-center gap-1">
                                    <Coins className="h-3 w-3" />
                                    <span>العملة</span>
                                </Label>
                                <select
                                    className="w-full h-9 text-xs rounded-md border border-input bg-background px-2.5"
                                    value={currencyFilter}
                                    onChange={(e) => {
                                        setCurrencyFilter(e.target.value);
                                        applyFilters(typeFilter, e.target.value);
                                    }}
                                >
                                    <option value="">كل العملات</option>
                                    <option value="IQD">دينار عراقي (IQD)</option>
                                    <option value="USD">دولار أمريكي (USD)</option>
                                </select>
                            </div>

                            <div className="space-y-1 min-w-[160px]">
                                <Label className="text-[11px] text-muted-foreground flex items-center gap-1">
                                    <Filter className="h-3 w-3" />
                                    <span>نوع العملية</span>
                                </Label>
                                <select
                                    className="w-full h-9 text-xs rounded-md border border-input bg-background px-2.5"
                                    value={typeFilter}
                                    onChange={(e) => {
                                        setTypeFilter(e.target.value);
                                        applyFilters(e.target.value, currencyFilter);
                                    }}
                                >
                                    <option value="">كل العمليات</option>
                                    <option value="deposit">إيداع</option>
                                    <option value="withdrawal">سحب (الكل)</option>
                                    <option value="profit_deposit">إيداع ربح</option>
                                </select>
                            </div>

                            <div className="space-y-1">
                                <Label className="text-[11px] text-muted-foreground flex items-center gap-1">
                                    <Calendar className="h-3 w-3" />
                                    <span>من تاريخ</span>
                                </Label>
                                <Input
                                    type="date"
                                    value={fromDate}
                                    onChange={(e) => setFromDate(e.target.value)}
                                    className="h-9 text-xs font-mono"
                                    dir="ltr"
                                />
                            </div>

                            <div className="space-y-1">
                                <Label className="text-[11px] text-muted-foreground flex items-center gap-1">
                                    <Calendar className="h-3 w-3" />
                                    <span>إلى تاريخ</span>
                                </Label>
                                <Input
                                    type="date"
                                    value={toDate}
                                    onChange={(e) => setToDate(e.target.value)}
                                    className="h-9 text-xs font-mono"
                                    dir="ltr"
                                />
                            </div>

                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    onClick={() => applyFilters()}
                                    className="h-9 text-xs gap-1"
                                >
                                    <Filter className="h-3.5 w-3.5" />
                                    <span>تصفية</span>
                                </Button>

                                {(fromDate || toDate || typeFilter || currencyFilter) && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={resetFilters}
                                        className="h-9 text-xs gap-1"
                                    >
                                        <RotateCcw className="h-3.5 w-3.5" />
                                        <span>إعادة تعيين</span>
                                    </Button>
                                )}
                            </div>
                        </div>

                        {/* Export Excel & PDF buttons (respecting active filters) */}
                        <div className="flex items-center gap-2">
                            <a href={buildExportExcelUrl()}>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="h-9 text-xs gap-1.5 border-emerald-300 text-emerald-700 hover:bg-emerald-50 dark:border-emerald-800 dark:text-emerald-300"
                                >
                                    <FileSpreadsheet className="h-3.5 w-3.5" />
                                    <span>تصدير Excel</span>
                                </Button>
                            </a>

                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={handleExportPdf}
                                className="h-9 text-xs gap-1.5 border-rose-300 text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300"
                            >
                                <Printer className="h-3.5 w-3.5" />
                                <span>تصدير PDF / طباعة</span>
                            </Button>
                        </div>
                    </div>
                </div>

                {/* 4. Tracking Ledger */}
                <DataGrid<Transaction>
                    title="سجل تتبع خزنة المستثمر الخاصة"
                    description="توثيق كامل لكل عمليات الإيداع والسحب وإيداع الأرباح مع التاريخ والملاحظة والمستخدم المسؤول"
                    icon={FileText}
                    columns={columns}
                    data={transactions.data}
                    total={transactions.total}
                    links={transactions.links}
                    renderMobileCard={renderMobileCard}
                    emptyMessage="لا توجد عمليات مسجلة في خزنة هذا المستثمر ضمن هذه الفترة."
                />
            </div>

            {/* ===================================================================== */}
            {/* Official Printable / PDF Statement for Investor Vault                 */}
            {/* ===================================================================== */}
            <div className="hidden print:block text-black bg-white w-full text-xs" dir="rtl">
                <div className="border-b-2 border-slate-900 pb-3 mb-4">
                    <div className="flex justify-between items-start">
                        <div className="text-right">
                            <h1 className="text-xl font-black text-slate-900">كشف حساب خزنة المستثمر الخاصة</h1>
                            <p className="text-xs font-semibold text-slate-700 mt-0.5">
                                المستثمر: {investor.name} ({investor.code})
                                {investor.phone ? ` | الهاتف: ${investor.phone}` : ''}
                            </p>
                            {investor.notes && (
                                <p className="text-[11px] text-slate-600 mt-0.5">ملاحظة: {investor.notes}</p>
                            )}
                        </div>
                        <div className="text-center bg-slate-100 border border-slate-700 px-4 py-2 rounded">
                            <div className="font-bold text-slate-900">الفترة المحددة</div>
                            <div className="font-mono text-[11px] text-slate-700 mt-0.5">
                                {filters?.from_date || filters?.to_date
                                    ? `من ${filters.from_date || 'البداية'} إلى ${filters.to_date || 'الآن'}`
                                    : 'كافة السجلات'}
                            </div>
                        </div>
                        <div className="text-left font-mono text-[11px] text-slate-600">
                            <div>تاريخ الطباعة: {new Date().toLocaleDateString('ar-IQ')}</div>
                            <div>عدد الحركات: {printRows.length}</div>
                        </div>
                    </div>

                    <table className="w-full mt-3 border-collapse border border-slate-700 text-xs">
                        <tbody>
                            <tr>
                                <td className="border border-slate-700 p-1.5 font-bold bg-slate-100">رصيد الدينار الحالي (IQD):</td>
                                <td className="border border-slate-700 p-1.5 font-mono font-black" dir="ltr">
                                    {totalVaultBalanceIqd.toLocaleString()} IQD
                                </td>
                                <td className="border border-slate-700 p-1.5 font-bold bg-emerald-50">إيداعات الفترة (دينار):</td>
                                <td className="border border-slate-700 p-1.5 font-mono font-bold text-emerald-900" dir="ltr">
                                    {(activePeriodStats.totalDepositsIqd ?? 0).toLocaleString()} IQD
                                </td>
                                <td className="border border-slate-700 p-1.5 font-bold bg-teal-50">أرباح الفترة (دينار):</td>
                                <td className="border border-slate-700 p-1.5 font-mono font-bold text-teal-900" dir="ltr">
                                    {(activePeriodStats.totalProfitDepositsIqd ?? 0).toLocaleString()} IQD
                                </td>
                                <td className="border border-slate-700 p-1.5 font-bold bg-rose-50">مسحوبات الفترة (دينار):</td>
                                <td className="border border-slate-700 p-1.5 font-mono font-bold text-rose-900" dir="ltr">
                                    {(activePeriodStats.totalWithdrawalsIqd ?? 0).toLocaleString()} IQD
                                </td>
                            </tr>
                            <tr>
                                <td className="border border-slate-700 p-1.5 font-bold bg-slate-100">رصيد الدولار الحالي (USD):</td>
                                <td className="border border-slate-700 p-1.5 font-mono font-black" dir="ltr">
                                    {totalVaultBalanceUsd.toLocaleString()} USD
                                </td>
                                <td className="border border-slate-700 p-1.5 font-bold bg-emerald-50">إيداعات الفترة (دولار):</td>
                                <td className="border border-slate-700 p-1.5 font-mono font-bold text-emerald-900" dir="ltr">
                                    {(activePeriodStats.totalDepositsUsd ?? 0).toLocaleString()} USD
                                </td>
                                <td className="border border-slate-700 p-1.5 font-bold bg-teal-50">أرباح الفترة (دولار):</td>
                                <td className="border border-slate-700 p-1.5 font-mono font-bold text-teal-900" dir="ltr">
                                    {(activePeriodStats.totalProfitDepositsUsd ?? 0).toLocaleString()} USD
                                </td>
                                <td className="border border-slate-700 p-1.5 font-bold bg-rose-50">مسحوبات الفترة (دولار):</td>
                                <td className="border border-slate-700 p-1.5 font-mono font-bold text-rose-900" dir="ltr">
                                    {(activePeriodStats.totalWithdrawalsUsd ?? 0).toLocaleString()} USD
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <table className="w-full border-collapse border border-slate-700 text-[10px] text-right">
                    <thead>
                        <tr className="bg-slate-200 border border-slate-700 font-bold text-slate-900 text-center">
                            <th className="border border-slate-700 p-1.5 w-8">#</th>
                            <th className="border border-slate-700 p-1.5">رقم المرجع</th>
                            <th className="border border-slate-700 p-1.5">نوع العملية</th>
                            <th className="border border-slate-700 p-1.5">المبلغ</th>
                            <th className="border border-slate-700 p-1.5">الرصيد قبل</th>
                            <th className="border border-slate-700 p-1.5">الرصيد بعد</th>
                            <th className="border border-slate-700 p-1.5">إجمالي الخزنة بعد</th>
                            <th className="border border-slate-700 p-1.5">الملاحظة</th>
                            <th className="border border-slate-700 p-1.5">تاريخ العملية</th>
                            <th className="border border-slate-700 p-1.5">المسؤول</th>
                        </tr>
                    </thead>
                    <tbody>
                        {printRows.map((tx, idx) => {
                            const credit = isCredit(tx.type);
                            return (
                                <tr key={tx.id} className={idx % 2 === 1 ? 'bg-slate-50' : 'bg-white'}>
                                    <td className="border border-slate-700 p-1 text-center font-mono">{idx + 1}</td>
                                    <td className="border border-slate-700 p-1 font-mono">{tx.reference_no}</td>
                                    <td className="border border-slate-700 p-1 text-center font-semibold">
                                        {tx.type_label || tx.type}
                                    </td>
                                    <td
                                        className={`border border-slate-700 p-1 font-mono font-bold text-left ${
                                            credit ? 'text-emerald-800' : 'text-rose-800'
                                        }`}
                                        dir="ltr"
                                    >
                                        {credit ? '+' : '-'}
                                        {Number(tx.amount).toLocaleString()} {tx.currency}
                                    </td>
                                    <td className="border border-slate-700 p-1 font-mono text-left" dir="ltr">
                                        {Number(tx.balance_before).toLocaleString()}
                                    </td>
                                    <td className="border border-slate-700 p-1 font-mono text-left font-bold" dir="ltr">
                                        {Number(tx.balance_after).toLocaleString()}
                                    </td>
                                    <td className="border border-slate-700 p-1 font-mono text-left font-bold" dir="ltr">
                                        {Number(tx.total_balance_after).toLocaleString()}
                                    </td>
                                    <td className="border border-slate-700 p-1">{tx.notes || '—'}</td>
                                    <td className="border border-slate-700 p-1 font-mono text-center" dir="ltr">
                                        {new Date(tx.transaction_date).toLocaleDateString('ar-IQ')}
                                    </td>
                                    <td className="border border-slate-700 p-1 text-center">{tx.creator?.name || 'النظام'}</td>
                                </tr>
                            );
                        })}
                        {printRows.length === 0 && (
                            <tr>
                                <td colSpan={10} className="border border-slate-700 p-3 text-center text-slate-500">
                                    لا توجد حركات مسجلة ضمن الفترة المحددة.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            {/* Modal 1: Manual Deposit (إيداع) */}
            <Dialog open={depositOpen} onOpenChange={setDepositOpen}>
                <DialogContent className="sm:max-w-md" dir="rtl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-emerald-600">
                            <PlusCircle className="h-5 w-5" />
                            <span>إيداع في خزنة المستثمر - {investor.name}</span>
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            يضاف المبلغ إلى خزنة المستثمر الخاصة فقط ولا يؤثر على الخزنة الرئيسية
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleDeposit} className="space-y-3.5">
                        <div className="space-y-1.5">
                            <Label className="text-xs font-semibold">العملة <span className="text-destructive">*</span></Label>
                            <div className="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    onClick={() => depositForm.setData('currency', 'IQD')}
                                    className={`p-2.5 rounded-lg border text-xs font-bold transition-all flex items-center justify-center gap-2 ${
                                        depositForm.data.currency === 'IQD'
                                            ? 'border-emerald-500 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 ring-2 ring-emerald-500/20'
                                            : 'border-border bg-background text-muted-foreground hover:bg-muted/50'
                                    }`}
                                >
                                    <Coins className="h-4 w-4" />
                                    <span>دينار عراقي (IQD)</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => depositForm.setData('currency', 'USD')}
                                    className={`p-2.5 rounded-lg border text-xs font-bold transition-all flex items-center justify-center gap-2 ${
                                        depositForm.data.currency === 'USD'
                                            ? 'border-blue-500 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300 ring-2 ring-blue-500/20'
                                            : 'border-border bg-background text-muted-foreground hover:bg-muted/50'
                                    }`}
                                >
                                    <DollarSign className="h-4 w-4" />
                                    <span>دولار أمريكي (USD)</span>
                                </button>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="dep-amount" className="text-xs font-semibold">
                                المبلغ ({depositForm.data.currency}) <span className="text-destructive">*</span>
                            </Label>
                            <Input
                                id="dep-amount"
                                type="number"
                                step="any"
                                min="0.01"
                                placeholder="0.00"
                                dir="ltr"
                                className="text-lg font-mono font-bold"
                                value={depositForm.data.amount}
                                onChange={(e) => depositForm.setData('amount', e.target.value)}
                                required
                            />
                            {depositForm.errors.amount && (
                                <p className="text-[11px] text-destructive">{depositForm.errors.amount}</p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="dep-date" className="text-xs font-semibold">
                                التاريخ <span className="text-destructive">*</span>
                            </Label>
                            <Input
                                id="dep-date"
                                type="date"
                                dir="ltr"
                                className="font-mono text-xs"
                                value={depositForm.data.transaction_date}
                                onChange={(e) => depositForm.setData('transaction_date', e.target.value)}
                                required
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="dep-notes" className="text-xs font-semibold">
                                ملاحظة <span className="text-muted-foreground font-normal">(اختياري)</span>
                            </Label>
                            <Textarea
                                id="dep-notes"
                                rows={3}
                                placeholder="أضف ملاحظة اختيارية..."
                                value={depositForm.data.notes}
                                onChange={(e) => depositForm.setData('notes', e.target.value)}
                            />
                        </div>

                        <DialogFooter className="gap-2 sm:gap-0 pt-2">
                            <Button type="button" variant="outline" onClick={() => setDepositOpen(false)}>
                                إلغاء
                            </Button>
                            <Button
                                type="submit"
                                disabled={depositForm.processing}
                                className="bg-emerald-600 hover:bg-emerald-700 text-white"
                            >
                                {depositForm.processing ? 'جاري التنفيذ...' : 'تأكيد الإيداع'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal 2: Manual Withdraw (سحب) */}
            <Dialog open={withdrawOpen} onOpenChange={setWithdrawOpen}>
                <DialogContent className="sm:max-w-md" dir="rtl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-rose-600">
                            <MinusCircle className="h-5 w-5" />
                            <span>سحب من خزنة المستثمر - {investor.name}</span>
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            يُخصم المبلغ من خزنة المستثمر الخاصة فقط ولا يؤثر على الخزنة الرئيسية
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleWithdraw} className="space-y-3.5">
                        <div className="space-y-1.5">
                            <Label className="text-xs font-semibold">العملة <span className="text-destructive">*</span></Label>
                            <div className="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    onClick={() => handleWithdrawCurrencyChange('IQD')}
                                    className={`p-2.5 rounded-lg border text-xs font-bold transition-all flex items-center justify-center gap-2 ${
                                        withdrawForm.data.currency === 'IQD'
                                            ? 'border-emerald-500 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 ring-2 ring-emerald-500/20'
                                            : 'border-border bg-background text-muted-foreground hover:bg-muted/50'
                                    }`}
                                >
                                    <Coins className="h-4 w-4" />
                                    <span>دينار ({totalVaultBalanceIqd.toLocaleString()})</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => handleWithdrawCurrencyChange('USD')}
                                    className={`p-2.5 rounded-lg border text-xs font-bold transition-all flex items-center justify-center gap-2 ${
                                        withdrawForm.data.currency === 'USD'
                                            ? 'border-blue-500 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300 ring-2 ring-blue-500/20'
                                            : 'border-border bg-background text-muted-foreground hover:bg-muted/50'
                                    }`}
                                >
                                    <DollarSign className="h-4 w-4" />
                                    <span>دولار (${totalVaultBalanceUsd.toLocaleString()})</span>
                                </button>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label className="text-xs font-semibold">السحب من</Label>
                            <div className="grid grid-cols-2 gap-2 text-xs">
                                <label
                                    className={`flex flex-col gap-1 p-2.5 rounded-lg border cursor-pointer transition-colors ${
                                        withdrawForm.data.withdraw_from === 'capital'
                                            ? 'border-purple-500 bg-purple-500/10'
                                            : 'border-border bg-background'
                                    } ${activeCapitalBalance <= 0 ? 'opacity-50 cursor-not-allowed' : ''}`}
                                >
                                    <div className="flex items-center gap-2 font-semibold">
                                        <input
                                            type="radio"
                                            name="withdraw_from"
                                            value="capital"
                                            disabled={activeCapitalBalance <= 0}
                                            checked={withdrawForm.data.withdraw_from === 'capital'}
                                            onChange={() => withdrawForm.setData('withdraw_from', 'capital')}
                                        />
                                        <span>رأس المال</span>
                                    </div>
                                    <span className="font-mono text-[11px] text-purple-600 font-bold" dir="ltr">
                                        {activeCapitalBalance.toLocaleString()} {withdrawForm.data.currency}
                                    </span>
                                </label>

                                <label
                                    className={`flex flex-col gap-1 p-2.5 rounded-lg border cursor-pointer transition-colors ${
                                        withdrawForm.data.withdraw_from === 'profit'
                                            ? 'border-emerald-500 bg-emerald-500/10'
                                            : 'border-border bg-background'
                                    } ${activeProfitBalance <= 0 ? 'opacity-50 cursor-not-allowed' : ''}`}
                                >
                                    <div className="flex items-center gap-2 font-semibold">
                                        <input
                                            type="radio"
                                            name="withdraw_from"
                                            value="profit"
                                            disabled={activeProfitBalance <= 0}
                                            checked={withdrawForm.data.withdraw_from === 'profit'}
                                            onChange={() => withdrawForm.setData('withdraw_from', 'profit')}
                                        />
                                        <span>الأرباح</span>
                                    </div>
                                    <span className="font-mono text-[11px] text-emerald-600 font-bold" dir="ltr">
                                        {activeProfitBalance.toLocaleString()} {withdrawForm.data.currency}
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="with-amount" className="text-xs font-semibold">
                                المبلغ ({withdrawForm.data.currency}) <span className="text-destructive">*</span>
                            </Label>
                            <Input
                                id="with-amount"
                                type="number"
                                step="any"
                                min="0.01"
                                max={availableForWithdraw}
                                placeholder="0.00"
                                dir="ltr"
                                className="text-lg font-mono font-bold"
                                value={withdrawForm.data.amount}
                                onChange={(e) => withdrawForm.setData('amount', e.target.value)}
                                required
                            />
                            <p className="text-[11px] text-muted-foreground">
                                المتوفر للسحب: <strong className="font-mono">{availableForWithdraw.toLocaleString()} {withdrawForm.data.currency}</strong>
                            </p>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="with-date" className="text-xs font-semibold">
                                التاريخ <span className="text-destructive">*</span>
                            </Label>
                            <Input
                                id="with-date"
                                type="date"
                                dir="ltr"
                                className="font-mono text-xs"
                                value={withdrawForm.data.transaction_date}
                                onChange={(e) => withdrawForm.setData('transaction_date', e.target.value)}
                                required
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="with-notes" className="text-xs font-semibold">
                                ملاحظة <span className="text-muted-foreground font-normal">(اختياري)</span>
                            </Label>
                            <Textarea
                                id="with-notes"
                                rows={3}
                                placeholder="أضف ملاحظة اختيارية..."
                                value={withdrawForm.data.notes}
                                onChange={(e) => withdrawForm.setData('notes', e.target.value)}
                            />
                        </div>

                        <DialogFooter className="gap-2 sm:gap-0 pt-2">
                            <Button type="button" variant="outline" onClick={() => setWithdrawOpen(false)}>
                                إلغاء
                            </Button>
                            <Button
                                type="submit"
                                disabled={withdrawForm.processing || availableForWithdraw <= 0}
                                className="bg-rose-600 hover:bg-rose-700 text-white"
                            >
                                {withdrawForm.processing ? 'جاري التنفيذ...' : 'تأكيد السحب'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal 3: Manual Profit Deposit (إيداع ربح) */}
            <Dialog open={depositProfitOpen} onOpenChange={setDepositProfitOpen}>
                <DialogContent className="sm:max-w-md" dir="rtl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-teal-600">
                            <TrendingUp className="h-5 w-5" />
                            <span>إيداع ربح في خزنة المستثمر - {investor.name}</span>
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            إضافة ربح يدوياً إلى رصيد أرباح المستثمر في خزنته الخاصة
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleDepositProfit} className="space-y-3.5">
                        <div className="space-y-1.5">
                            <Label className="text-xs font-semibold">العملة <span className="text-destructive">*</span></Label>
                            <div className="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    onClick={() => depositProfitForm.setData('currency', 'IQD')}
                                    className={`p-2.5 rounded-lg border text-xs font-bold transition-all flex items-center justify-center gap-2 ${
                                        depositProfitForm.data.currency === 'IQD'
                                            ? 'border-emerald-500 bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 ring-2 ring-emerald-500/20'
                                            : 'border-border bg-background text-muted-foreground hover:bg-muted/50'
                                    }`}
                                >
                                    <Coins className="h-4 w-4" />
                                    <span>دينار عراقي (IQD)</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => depositProfitForm.setData('currency', 'USD')}
                                    className={`p-2.5 rounded-lg border text-xs font-bold transition-all flex items-center justify-center gap-2 ${
                                        depositProfitForm.data.currency === 'USD'
                                            ? 'border-blue-500 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300 ring-2 ring-blue-500/20'
                                            : 'border-border bg-background text-muted-foreground hover:bg-muted/50'
                                    }`}
                                >
                                    <DollarSign className="h-4 w-4" />
                                    <span>دولار أمريكي (USD)</span>
                                </button>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="prof-amount" className="text-xs font-semibold">
                                مبلغ الربح ({depositProfitForm.data.currency}) <span className="text-destructive">*</span>
                            </Label>
                            <Input
                                id="prof-amount"
                                type="number"
                                step="any"
                                min="0.01"
                                placeholder="0.00"
                                dir="ltr"
                                className="text-lg font-mono font-bold"
                                value={depositProfitForm.data.amount}
                                onChange={(e) => depositProfitForm.setData('amount', e.target.value)}
                                required
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="prof-date" className="text-xs font-semibold">
                                التاريخ <span className="text-destructive">*</span>
                            </Label>
                            <Input
                                id="prof-date"
                                type="date"
                                dir="ltr"
                                className="font-mono text-xs"
                                value={depositProfitForm.data.transaction_date}
                                onChange={(e) => depositProfitForm.setData('transaction_date', e.target.value)}
                                required
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="prof-notes" className="text-xs font-semibold">
                                ملاحظة <span className="text-muted-foreground font-normal">(اختياري)</span>
                            </Label>
                            <Textarea
                                id="prof-notes"
                                rows={3}
                                placeholder="أضف ملاحظة اختيارية..."
                                value={depositProfitForm.data.notes}
                                onChange={(e) => depositProfitForm.setData('notes', e.target.value)}
                            />
                        </div>

                        <DialogFooter className="gap-2 sm:gap-0 pt-2">
                            <Button type="button" variant="outline" onClick={() => setDepositProfitOpen(false)}>
                                إلغاء
                            </Button>
                            <Button
                                type="submit"
                                disabled={depositProfitForm.processing}
                                className="bg-teal-600 hover:bg-teal-700 text-white"
                            >
                                {depositProfitForm.processing ? 'جاري التنفيذ...' : 'تأكيد إيداع الربح'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal 4: Edit Investor */}
            <Dialog open={editOpen} onOpenChange={setEditOpen}>
                <DialogContent className="sm:max-w-md" dir="rtl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Edit3 className="h-5 w-5 text-primary" />
                            <span>تعديل بيانات المستثمر</span>
                        </DialogTitle>
                    </DialogHeader>

                    <form onSubmit={handleEditSubmit} className="space-y-3.5">
                        <div className="space-y-1.5">
                            <Label htmlFor="show-edit-name" className="text-xs font-semibold">
                                اسم المستثمر <span className="text-destructive">*</span>
                            </Label>
                            <Input
                                id="show-edit-name"
                                value={editForm.data.name}
                                onChange={(e) => editForm.setData('name', e.target.value)}
                                required
                            />
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="show-edit-phone" className="text-xs font-semibold">
                                    رقم الهاتف <span className="text-muted-foreground font-normal">(اختياري)</span>
                                </Label>
                                <Input
                                    id="show-edit-phone"
                                    dir="ltr"
                                    className="font-mono text-xs"
                                    value={editForm.data.phone}
                                    onChange={(e) => editForm.setData('phone', e.target.value)}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label className="text-xs font-semibold">حالة الحساب</Label>
                                <select
                                    className="w-full h-9 text-xs rounded-md border border-input bg-background px-2.5"
                                    value={editForm.data.status}
                                    onChange={(e) => editForm.setData('status', e.target.value as 'active' | 'inactive')}
                                >
                                    <option value="active">نشط (فعال)</option>
                                    <option value="inactive">متوقف مؤقتاً</option>
                                </select>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="show-edit-notes" className="text-xs font-semibold">
                                ملاحظة <span className="text-muted-foreground font-normal">(اختياري)</span>
                            </Label>
                            <Textarea
                                id="show-edit-notes"
                                rows={3}
                                value={editForm.data.notes}
                                onChange={(e) => editForm.setData('notes', e.target.value)}
                            />
                        </div>

                        <DialogFooter className="gap-2 sm:gap-0 pt-2">
                            <Button type="button" variant="outline" onClick={() => setEditOpen(false)}>
                                إلغاء
                            </Button>
                            <Button type="submit" disabled={editForm.processing}>
                                {editForm.processing ? 'جاري الحفظ...' : 'حفظ التعديلات'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
