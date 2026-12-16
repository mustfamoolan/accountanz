import { useState, useEffect, FormEventHandler } from 'react';
import { Head, useForm, Link, router, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { PageProps } from '@/types';
import {
    PageHeader,
    MoneyDisplay,
} from '@/components/common';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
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
    Users,
    PlusCircle,
    Edit3,
    Phone,
    Search,
    RotateCcw,
    Trash2,
    Vault,
    Calendar,
    Filter,
    FileSpreadsheet,
    Printer,
    StickyNote,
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
    transactions_count?: number;
    deposited_iqd?: number | string | null;
    deposited_usd?: number | string | null;
}

interface LogTransaction {
    id: number;
    reference_no: string;
    type: string;
    type_label?: string;
    amount: number;
    currency: string;
    balance_before: number;
    balance_after: number;
    total_balance_after: number;
    notes?: string | null;
    transaction_date: string;
    creator?: { name: string } | null;
    investor?: { id: number; name: string; code: string } | null;
}

interface Props {
    investors: Investor[];
    allLogTransactions?: LogTransaction[];
    periodStats?: {
        totalDeposits: number;
        totalProfitDeposits: number;
        totalWithdrawals: number;
        totalDepositsIqd?: number;
        totalDepositsUsd?: number;
        totalWithdrawalsIqd?: number;
        totalWithdrawalsUsd?: number;
        transactionsCount: number;
    };
    filters?: {
        search?: string;
        from_date?: string;
        to_date?: string;
        type?: string;
    };
    stats: {
        totalCapital: number;
        totalProfits: number;
        totalBalance: number;
        totalBalanceIqd?: number;
        totalBalanceUsd?: number;
        totalWithdrawnCapital: number;
        totalWithdrawnProfits: number;
        totalWithdrawn: number;
        investorsCount: number;
    };
}

export default function InvestorsIndex({
    investors,
    allLogTransactions = [],
    periodStats,
    filters,
    stats,
}: Props) {
    const { flash } = usePage<PageProps>().props;
    const [createOpen, setCreateOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);
    const [selectedInvestor, setSelectedInvestor] = useState<Investor | null>(null);

    const [search, setSearch] = useState(filters?.search || '');
    const [fromDate, setFromDate] = useState(filters?.from_date || '');
    const [toDate, setToDate] = useState(filters?.to_date || '');
    const [typeFilter, setTypeFilter] = useState(filters?.type || '');

    useEffect(() => {
        if (flash?.success) toast.success(flash.success);
        if (flash?.error) toast.error(flash.error);
    }, [flash?.success, flash?.error]);

    const createForm = useForm({
        name: '',
        phone: '',
        currency: 'IQD' as 'IQD' | 'USD',
        notes: '',
    });

    const editForm = useForm({
        name: '',
        phone: '',
        status: 'active' as 'active' | 'inactive',
        notes: '',
    });

    const openEdit = (inv: Investor) => {
        setSelectedInvestor(inv);
        editForm.setData({
            name: inv.name,
            phone: inv.phone || '',
            status: (inv.status as 'active' | 'inactive') || 'active',
            notes: inv.notes || '',
        });
        setEditOpen(true);
    };

    const handleCreate: FormEventHandler = (e) => {
        e.preventDefault();
        createForm.post('/investors', {
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const handleUpdate: FormEventHandler = (e) => {
        e.preventDefault();
        if (!selectedInvestor) return;
        editForm.put(`/investors/${selectedInvestor.id}`, {
            onSuccess: () => {
                setEditOpen(false);
            },
        });
    };

    const handleDelete = (inv: Investor) => {
        const hasIqd = Number(inv.capital_balance) > 0 || Number(inv.profit_balance) > 0;
        const hasUsd = Number(inv.capital_balance_usd || 0) > 0 || Number(inv.profit_balance_usd || 0) > 0;
        if (hasIqd || hasUsd) {
            toast.error('لا يمكن حذف مساهم لديه رصيد في خزنته الخاصة.');
            return;
        }
        if (window.confirm(`هل أنت متأكد من حذف المساهم "${inv.name}"؟`)) {
            router.delete(`/investors/${inv.id}`);
        }
    };

    const applyFilters = (nextType = typeFilter) => {
        router.get(
            '/investors',
            {
                search: search.trim() || undefined,
                from_date: fromDate || undefined,
                to_date: toDate || undefined,
                type: nextType || undefined,
            },
            { preserveState: true, preserveScroll: true }
        );
    };

    const handleFilterSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        applyFilters();
    };

    const resetFilters = () => {
        setSearch('');
        setFromDate('');
        setToDate('');
        setTypeFilter('');
        router.get('/investors', {}, { preserveState: true, preserveScroll: true });
    };

    const buildExportExcelUrl = () => {
        const params = new URLSearchParams();
        if (search.trim()) params.set('search', search.trim());
        if (fromDate) params.set('from_date', fromDate);
        if (toDate) params.set('to_date', toDate);
        if (typeFilter) params.set('type', typeFilter);
        const qs = params.toString();
        return `/investors/export-excel${qs ? `?${qs}` : ''}`;
    };

    const isCredit = (type: string) => type === 'deposit' || type === 'profit_deposit';

    const hasActiveFilters = Boolean(
        filters?.search || filters?.from_date || filters?.to_date || filters?.type
    );

    return (
        <AuthenticatedLayout header="أرصدة المساهمين" activeNav="investors">
            <Head title="أرصدة المساهمين" />

            <div className="space-y-6 print:hidden" dir="rtl">
                <PageHeader
                    title="أرصدة المساهمين"
                    description="متابعة أرصدة المساهمين وحساباتهم الخاصة المنفصلة عن الخزنة الرئيسية"
                    icon={Users}
                    badge={
                        <Badge variant="secondary" className="font-mono text-xs">
                            {investors.length} مساهم
                        </Badge>
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <a href={buildExportExcelUrl()}>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="gap-1.5 h-9 text-xs border-emerald-300 text-emerald-700 hover:bg-emerald-50 dark:border-emerald-800 dark:text-emerald-300"
                                >
                                    <FileSpreadsheet className="h-4 w-4" />
                                    <span>تصدير Excel للسجل</span>
                                </Button>
                            </a>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => window.print()}
                                className="gap-1.5 h-9 text-xs border-rose-300 text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300"
                            >
                                <Printer className="h-4 w-4" />
                                <span>تصدير PDF / طباعة</span>
                            </Button>
                            <Button onClick={() => setCreateOpen(true)} className="gap-1.5 h-9 text-xs">
                                <PlusCircle className="h-4 w-4" />
                                <span>إضافة مساهم جديد</span>
                            </Button>
                        </div>
                    }
                />

                {/* Search & Period Filter Bar (applies to Excel/PDF export too) */}
                <form
                    onSubmit={handleFilterSubmit}
                    className="bg-card p-3.5 rounded-xl border border-border shadow-xs space-y-3"
                >
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="flex-1 min-w-[200px] space-y-1">
                            <Label className="text-[11px] text-muted-foreground flex items-center gap-1">
                                <Search className="h-3 w-3" />
                                <span>بحث عن مستثمر</span>
                            </Label>
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="الاسم، الكود، أو رقم الهاتف..."
                                className="h-9 text-xs"
                            />
                        </div>

                        <div className="space-y-1 min-w-[140px]">
                            <Label className="text-[11px] text-muted-foreground flex items-center gap-1">
                                <Filter className="h-3 w-3" />
                                <span>نوع الحركة (للتصدير)</span>
                            </Label>
                            <select
                                className="w-full h-9 text-xs rounded-md border border-input bg-background px-2.5"
                                value={typeFilter}
                                onChange={(e) => {
                                    setTypeFilter(e.target.value);
                                    applyFilters(e.target.value);
                                }}
                            >
                                <option value="">كل الحركات</option>
                                <option value="deposit">إيداع</option>
                                <option value="withdrawal">سحب</option>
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
                            <Button type="submit" size="sm" variant="secondary" className="h-9 text-xs gap-1">
                                <Filter className="h-3.5 w-3.5" />
                                <span>تطبيق الفلتر</span>
                            </Button>
                            {hasActiveFilters && (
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

                    {periodStats && (
                        <div className="flex flex-wrap items-center gap-4 pt-2 border-t border-border/60 text-[11px] text-muted-foreground">
                            <span>
                                حركات السجل ضمن الفلتر: <strong className="font-mono text-foreground">{periodStats.transactionsCount}</strong>
                            </span>
                            <span>
                                إجمالي المودع: <strong className="font-mono text-emerald-600">{periodStats.totalDeposits.toLocaleString()}</strong>
                            </span>
                            <span>
                                إجمالي المسحوب: <strong className="font-mono text-rose-600">{periodStats.totalWithdrawals.toLocaleString()}</strong>
                            </span>
                        </div>
                    )}
                </form>

                {/* Shareholder Cards Grid */}
                {investors.length > 0 ? (
                    <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        {investors.map((inv) => {
                            const totalIqd = Number(inv.capital_balance) + Number(inv.profit_balance);
                            const totalUsd =
                                Number(inv.capital_balance_usd || 0) + Number(inv.profit_balance_usd || 0);
                            const canDelete = totalIqd <= 0 && totalUsd <= 0;

                            return (
                                <Card
                                    key={inv.id}
                                    className="flex flex-col justify-between shadow-xs hover:border-primary/40 hover:shadow-md transition-all"
                                >
                                    <CardHeader className="pb-3 space-y-2">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="flex items-center gap-2.5 min-w-0">
                                                <div className="h-10 w-10 rounded-xl bg-primary/10 text-primary flex items-center justify-center shrink-0">
                                                    <User className="h-5 w-5" />
                                                </div>
                                                <div className="min-w-0">
                                                    <Link
                                                        href={`/investors/${inv.id}`}
                                                        className="font-bold text-base text-foreground hover:text-primary hover:underline block truncate"
                                                    >
                                                        {inv.name}
                                                    </Link>
                                                    <div className="flex items-center gap-1.5 mt-0.5">
                                                        <Badge
                                                            variant="outline"
                                                            className="font-mono text-[10px] font-bold text-primary"
                                                        >
                                                            {inv.code}
                                                        </Badge>
                                                        <Badge
                                                            variant={inv.status === 'active' ? 'default' : 'secondary'}
                                                            className="text-[10px]"
                                                        >
                                                            {inv.status === 'active' ? 'نشط' : 'متوقف'}
                                                        </Badge>
                                                    </div>
                                                </div>
                                            </div>

                                            <div className="flex items-center gap-1 shrink-0">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => openEdit(inv)}
                                                    className="h-7 w-7 p-0 text-muted-foreground hover:text-foreground"
                                                    title="تعديل البيانات"
                                                >
                                                    <Edit3 className="h-3.5 w-3.5" />
                                                </Button>
                                                {canDelete && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => handleDelete(inv)}
                                                        className="h-7 w-7 p-0 text-muted-foreground hover:text-destructive"
                                                        title="حذف المساهم"
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                    </Button>
                                                )}
                                            </div>
                                        </div>

                                        {(inv.phone || inv.notes) && (
                                            <div className="space-y-1 pt-1">
                                                {inv.phone && (
                                                    <div className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                                                        <Phone className="h-3 w-3 text-primary/70 shrink-0" />
                                                        <span className="font-mono" dir="ltr">
                                                            {inv.phone}
                                                        </span>
                                                    </div>
                                                )}
                                                {inv.notes && (
                                                    <div className="flex items-start gap-1.5 text-[11px] text-muted-foreground bg-muted/40 px-2.5 py-1.5 rounded-md">
                                                        <StickyNote className="h-3 w-3 text-amber-600 mt-0.5 shrink-0" />
                                                        <span className="line-clamp-2">{inv.notes}</span>
                                                    </div>
                                                )}
                                            </div>
                                        )}
                                    </CardHeader>

                                    <CardContent className="space-y-3 pt-0">
                                        <div className="grid grid-cols-2 gap-2.5">
                                            <div className="p-2.5 rounded-lg bg-emerald-500/5 border border-emerald-500/20">
                                                <div className="text-[11px] text-muted-foreground mb-0.5">
                                                    رصيد الدينار (IQD)
                                                </div>
                                                <MoneyDisplay
                                                    amount={totalIqd}
                                                    currency="IQD"
                                                    size="md"
                                                    variant="emerald"
                                                />
                                            </div>

                                            <div className="p-2.5 rounded-lg bg-blue-500/5 border border-blue-500/20">
                                                <div className="text-[11px] text-muted-foreground mb-0.5">
                                                    رصيد الدولار (USD)
                                                </div>
                                                <MoneyDisplay
                                                    amount={totalUsd}
                                                    currency="USD"
                                                    size="md"
                                                    variant="blue"
                                                />
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-2 gap-2 text-[11px] text-muted-foreground bg-muted/30 rounded-lg px-2.5 py-2">
                                            <div>
                                                المودع:{' '}
                                                <strong className="font-mono text-emerald-600" dir="ltr">
                                                    {Number(inv.deposited_iqd || 0).toLocaleString()} د.ع
                                                </strong>
                                                {Number(inv.deposited_usd || 0) > 0 && (
                                                    <span className="block font-mono text-blue-600" dir="ltr">
                                                        ${Number(inv.deposited_usd).toLocaleString()}
                                                    </span>
                                                )}
                                            </div>
                                            <div>
                                                المسحوب:{' '}
                                                <strong className="font-mono text-rose-600" dir="ltr">
                                                    {(
                                                        Number(inv.total_withdrawn_capital || 0) +
                                                        Number(inv.total_withdrawn_profits || 0)
                                                    ).toLocaleString()}{' '}
                                                    د.ع
                                                </strong>
                                                {Number(inv.total_withdrawn_capital_usd || 0) +
                                                    Number(inv.total_withdrawn_profits_usd || 0) >
                                                    0 && (
                                                    <span className="block font-mono text-blue-600" dir="ltr">
                                                        $
                                                        {(
                                                            Number(inv.total_withdrawn_capital_usd || 0) +
                                                            Number(inv.total_withdrawn_profits_usd || 0)
                                                        ).toLocaleString()}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </CardContent>

                                    <CardFooter className="pt-0">
                                        <Link href={`/investors/${inv.id}`} className="w-full">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="w-full h-9 text-xs gap-1.5 font-semibold"
                                            >
                                                <Vault className="h-4 w-4 text-primary" />
                                                <span>فتح الخزنة الخاصة</span>
                                                <Badge variant="secondary" className="font-mono text-[10px] mr-1">
                                                    {inv.transactions_count ?? 0}
                                                </Badge>
                                            </Button>
                                        </Link>
                                    </CardFooter>
                                </Card>
                            );
                        })}
                    </div>
                ) : (
                    <Card className="p-10 text-center border-dashed">
                        <div className="flex flex-col items-center gap-3 max-w-md mx-auto">
                            <div className="h-12 w-12 rounded-full bg-muted flex items-center justify-center text-muted-foreground">
                                <Users className="h-6 w-6" />
                            </div>
                            <div className="space-y-1">
                                <h3 className="font-bold text-sm text-foreground">
                                    لا توجد حسابات مساهمين مطابقة
                                </h3>
                                <p className="text-xs text-muted-foreground">
                                    لا يوجد مساهمون مسجلون حالياً أو لا توجد نتائج مطابقة للبحث. اضغط على
                                    &quot;إضافة مساهم جديد&quot; للبدء.
                                </p>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                onClick={() => setCreateOpen(true)}
                                className="gap-1.5 text-xs"
                            >
                                <PlusCircle className="h-4 w-4" />
                                <span>إضافة مساهم جديد</span>
                            </Button>
                        </div>
                    </Card>
                )}
            </div>

            {/* ===================================================================== */}
            {/* Official Printable / PDF Report for All Investors & Filtered Log      */}
            {/* ===================================================================== */}
            <div className="hidden print:block text-black bg-white w-full text-xs" dir="rtl">
                <div className="border-b-2 border-slate-900 pb-3 mb-4">
                    <div className="flex justify-between items-start">
                        <div className="text-right">
                            <h1 className="text-xl font-black text-slate-900">كشف أرصدة المساهمين</h1>
                            <p className="text-xs font-semibold text-slate-700 mt-0.5">
                                أرصدة المساهمين وسجل الحركات المالية المنفصلة
                            </p>
                        </div>
                        <div className="text-center bg-slate-100 border border-slate-700 px-4 py-2 rounded">
                            <div className="font-bold text-slate-900">الفترة التاريخية</div>
                            <div className="font-mono text-[11px] text-slate-700 mt-0.5">
                                {filters?.from_date || filters?.to_date
                                    ? `من ${filters.from_date || 'البداية'} إلى ${filters.to_date || 'الآن'}`
                                    : 'كافة السجلات'}
                            </div>
                        </div>
                        <div className="text-left font-mono text-[11px] text-slate-600">
                            <div>تاريخ الطباعة: {new Date().toLocaleDateString('ar-IQ')}</div>
                            <div>عدد الحركات: {allLogTransactions.length}</div>
                        </div>
                    </div>

                    {periodStats && (
                        <table className="w-full mt-3 border-collapse border border-slate-700 text-xs">
                            <tbody>
                                <tr>
                                    <td className="border border-slate-700 p-1.5 font-bold bg-slate-100">إجمالي أرصدة الدينار (IQD):</td>
                                    <td className="border border-slate-700 p-1.5 font-mono font-bold" dir="ltr">
                                        {(stats.totalBalanceIqd ?? stats.totalBalance).toLocaleString()} IQD
                                    </td>
                                    <td className="border border-slate-700 p-1.5 font-bold bg-emerald-50">إجمالي المودع (دينار):</td>
                                    <td className="border border-slate-700 p-1.5 font-mono font-bold" dir="ltr">
                                        {(periodStats.totalDepositsIqd ?? 0).toLocaleString()} IQD
                                    </td>
                                    <td className="border border-slate-700 p-1.5 font-bold bg-rose-50">إجمالي المسحوب (دينار):</td>
                                    <td className="border border-slate-700 p-1.5 font-mono font-bold" dir="ltr">
                                        {(periodStats.totalWithdrawalsIqd ?? 0).toLocaleString()} IQD
                                    </td>
                                </tr>
                                <tr>
                                    <td className="border border-slate-700 p-1.5 font-bold bg-slate-100">إجمالي أرصدة الدولار (USD):</td>
                                    <td className="border border-slate-700 p-1.5 font-mono font-bold" dir="ltr">
                                        {(stats.totalBalanceUsd ?? 0).toLocaleString()} USD
                                    </td>
                                    <td className="border border-slate-700 p-1.5 font-bold bg-emerald-50">إجمالي المودع (دولار):</td>
                                    <td className="border border-slate-700 p-1.5 font-mono font-bold" dir="ltr">
                                        {(periodStats.totalDepositsUsd ?? 0).toLocaleString()} USD
                                    </td>
                                    <td className="border border-slate-700 p-1.5 font-bold bg-rose-50">إجمالي المسحوب (دولار):</td>
                                    <td className="border border-slate-700 p-1.5 font-mono font-bold" dir="ltr">
                                        {(periodStats.totalWithdrawalsUsd ?? 0).toLocaleString()} USD
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    )}
                </div>

                <h2 className="text-sm font-black mb-2">سجل حركات المستثمرين ({allLogTransactions.length})</h2>
                <table className="w-full border-collapse border border-slate-700 text-[10px] text-right">
                    <thead>
                        <tr className="bg-slate-200 border border-slate-700 font-bold text-slate-900 text-center">
                            <th className="border border-slate-700 p-1.5 w-8">#</th>
                            <th className="border border-slate-700 p-1.5">المستثمر</th>
                            <th className="border border-slate-700 p-1.5">نوع العملية</th>
                            <th className="border border-slate-700 p-1.5">المبلغ</th>
                            <th className="border border-slate-700 p-1.5">الرصيد بعد</th>
                            <th className="border border-slate-700 p-1.5">إجمالي الخزنة بعد</th>
                            <th className="border border-slate-700 p-1.5">الملاحظة</th>
                            <th className="border border-slate-700 p-1.5">التاريخ</th>
                            <th className="border border-slate-700 p-1.5">المسؤول</th>
                        </tr>
                    </thead>
                    <tbody>
                        {allLogTransactions.map((tx, idx) => {
                            const credit = isCredit(tx.type);
                            return (
                                <tr key={tx.id} className={idx % 2 === 1 ? 'bg-slate-50' : 'bg-white'}>
                                    <td className="border border-slate-700 p-1 text-center font-mono">{idx + 1}</td>
                                    <td className="border border-slate-700 p-1 font-semibold">
                                        {tx.investor ? `${tx.investor.name} (${tx.investor.code})` : '—'}
                                    </td>
                                    <td className="border border-slate-700 p-1 text-center">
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
                        {allLogTransactions.length === 0 && (
                            <tr>
                                <td colSpan={9} className="border border-slate-700 p-3 text-center text-slate-500">
                                    لا توجد حركات مسجلة ضمن الفترة المحددة.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            {/* Modal: Add Investor */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="sm:max-w-md" dir="rtl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <PlusCircle className="h-5 w-5 text-primary" />
                            <span>إضافة مستثمر جديد</span>
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            سيتم إنشاء خزنة خاصة منفصلة للمستثمر تلقائياً
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreate} className="space-y-3.5">
                        <div className="space-y-1.5">
                            <Label htmlFor="create-name" className="text-xs font-semibold">
                                اسم المستثمر <span className="text-destructive">*</span>
                            </Label>
                            <Input
                                id="create-name"
                                placeholder="مثال: أحمد عبد الله"
                                value={createForm.data.name}
                                onChange={(e) => createForm.setData('name', e.target.value)}
                                required
                            />
                            {createForm.errors.name && (
                                <p className="text-[11px] text-destructive">{createForm.errors.name}</p>
                            )}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="create-phone" className="text-xs font-semibold">
                                    رقم الهاتف <span className="text-muted-foreground font-normal">(اختياري)</span>
                                </Label>
                                <Input
                                    id="create-phone"
                                    placeholder="07XXXXXXXXX"
                                    dir="ltr"
                                    className="font-mono text-xs"
                                    value={createForm.data.phone}
                                    onChange={(e) => createForm.setData('phone', e.target.value)}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="create-currency" className="text-xs font-semibold">
                                    عملة الخزنة
                                </Label>
                                <select
                                    id="create-currency"
                                    className="w-full h-9 text-xs rounded-md border border-input bg-background px-2.5"
                                    value={createForm.data.currency}
                                    onChange={(e) => createForm.setData('currency', e.target.value as 'IQD' | 'USD')}
                                >
                                    <option value="IQD">دينار عراقي (IQD)</option>
                                    <option value="USD">دولار أمريكي (USD)</option>
                                </select>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="create-notes" className="text-xs font-semibold">
                                ملاحظة <span className="text-muted-foreground font-normal">(اختياري)</span>
                            </Label>
                            <Textarea
                                id="create-notes"
                                rows={3}
                                placeholder="ملاحظة إضافية حول المستثمر..."
                                value={createForm.data.notes}
                                onChange={(e) => createForm.setData('notes', e.target.value)}
                            />
                        </div>

                        <DialogFooter className="gap-2 sm:gap-0 pt-2">
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                إلغاء
                            </Button>
                            <Button type="submit" disabled={createForm.processing}>
                                {createForm.processing ? 'جاري الإضافة...' : 'إضافة المستثمر'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal: Edit Investor */}
            <Dialog open={editOpen} onOpenChange={setEditOpen}>
                <DialogContent className="sm:max-w-md" dir="rtl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Edit3 className="h-5 w-5 text-primary" />
                            <span>تعديل بيانات المستثمر</span>
                        </DialogTitle>
                    </DialogHeader>

                    <form onSubmit={handleUpdate} className="space-y-3.5">
                        <div className="space-y-1.5">
                            <Label htmlFor="edit-name" className="text-xs font-semibold">
                                اسم المستثمر <span className="text-destructive">*</span>
                            </Label>
                            <Input
                                id="edit-name"
                                value={editForm.data.name}
                                onChange={(e) => editForm.setData('name', e.target.value)}
                                required
                            />
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="edit-phone" className="text-xs font-semibold">
                                    رقم الهاتف <span className="text-muted-foreground font-normal">(اختياري)</span>
                                </Label>
                                <Input
                                    id="edit-phone"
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
                            <Label htmlFor="edit-notes" className="text-xs font-semibold">
                                ملاحظة <span className="text-muted-foreground font-normal">(اختياري)</span>
                            </Label>
                            <Textarea
                                id="edit-notes"
                                rows={3}
                                placeholder="ملاحظة إضافية..."
                                value={editForm.data.notes}
                                onChange={(e) => editForm.setData('notes', e.target.value)}
                            />
                        </div>

                        <DialogFooter className="gap-2 sm:gap-0 pt-2">
                            <Button type="button" variant="outline" onClick={() => setEditOpen(false)}>
                                إلغاء
                            </Button>
                            <Button type="submit" disabled={editForm.processing}>
                                {editForm.processing ? 'جاري التعديل...' : 'حفظ التعديلات'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
