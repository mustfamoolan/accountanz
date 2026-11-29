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
    MoneyDisplay,
} from '@/components/common';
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
    TrendingUp,
    Users,
    PlusCircle,
    Edit3,
    Wallet,
    PiggyBank,
    ArrowUpRight,
    Phone,
    Search,
    RotateCcw,
    Trash2,
    Vault,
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
    total_withdrawn_capital: number | string;
    total_withdrawn_profits: number | string;
    status: 'active' | 'inactive' | string;
    notes?: string | null;
    transactions_count?: number;
}

interface Props {
    investors: Investor[];
    filters?: {
        search?: string;
    };
    stats: {
        totalCapital: number;
        totalProfits: number;
        totalBalance: number;
        totalWithdrawnCapital: number;
        totalWithdrawnProfits: number;
        totalWithdrawn: number;
        investorsCount: number;
    };
}

export default function InvestorsIndex({ investors, filters, stats }: Props) {
    const { flash } = usePage<PageProps>().props;
    const [createOpen, setCreateOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);
    const [selectedInvestor, setSelectedInvestor] = useState<Investor | null>(null);
    const [search, setSearch] = useState(filters?.search || '');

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
        if (Number(inv.capital_balance) > 0 || Number(inv.profit_balance) > 0) {
            toast.error('لا يمكن حذف مستثمر لديه رصيد في خزنته الخاصة.');
            return;
        }
        if (window.confirm(`هل أنت متأكد من حذف المستثمر "${inv.name}"؟`)) {
            router.delete(`/investors/${inv.id}`);
        }
    };

    const handleSearch: FormEventHandler = (e) => {
        e.preventDefault();
        router.get(
            '/investors',
            { search: search.trim() || undefined },
            { preserveState: true, preserveScroll: true }
        );
    };

    const resetSearch = () => {
        setSearch('');
        router.get('/investors', {}, { preserveState: true, preserveScroll: true });
    };

    const columns: Column<Investor>[] = [
        {
            header: 'الكود',
            accessorKey: 'code',
            className: 'font-mono font-bold text-xs text-primary whitespace-nowrap',
        },
        {
            header: 'اسم المستثمر',
            cell: (inv) => (
                <Link
                    href={`/investors/${inv.id}`}
                    className="font-semibold text-foreground hover:underline hover:text-primary transition-colors text-xs whitespace-nowrap"
                >
                    {inv.name}
                </Link>
            ),
        },
        {
            header: 'رقم الهاتف',
            cell: (inv) => (
                <span className="text-xs font-mono text-muted-foreground whitespace-nowrap" dir="ltr">
                    {inv.phone || '—'}
                </span>
            ),
        },
        {
            header: 'رأس المال',
            align: 'left',
            cell: (inv) => (
                <MoneyDisplay amount={inv.capital_balance} currency={inv.currency} size="sm" variant="purple" />
            ),
        },
        {
            header: 'الأرباح المتوفرة',
            align: 'left',
            cell: (inv) => (
                <MoneyDisplay amount={inv.profit_balance} currency={inv.currency} size="sm" variant="emerald" />
            ),
        },
        {
            header: 'رصيد الخزنة الخاصة',
            align: 'left',
            cell: (inv) => {
                const totalVault = Number(inv.capital_balance) + Number(inv.profit_balance);
                return <MoneyDisplay amount={totalVault} currency={inv.currency} size="sm" variant="default" />;
            },
        },
        {
            header: 'ملاحظة',
            cell: (inv) => (
                <span className="text-xs text-muted-foreground max-w-[180px] block truncate" title={inv.notes || ''}>
                    {inv.notes || '—'}
                </span>
            ),
        },
        {
            header: 'الحركات',
            align: 'center',
            cell: (inv) => (
                <Badge variant="outline" className="font-mono text-[10px]">
                    {inv.transactions_count ?? 0}
                </Badge>
            ),
        },
        {
            header: 'الحالة',
            align: 'center',
            cell: (inv) => (
                <Badge
                    variant={inv.status === 'active' ? 'default' : 'secondary'}
                    className="text-[10px]"
                >
                    {inv.status === 'active' ? 'نشط' : 'متوقف'}
                </Badge>
            ),
        },
        {
            header: 'الإجراءات',
            align: 'center',
            cell: (inv) => {
                const canDelete = Number(inv.capital_balance) <= 0 && Number(inv.profit_balance) <= 0;
                return (
                    <div className="flex items-center justify-center gap-1">
                        <Link href={`/investors/${inv.id}`}>
                            <Button size="sm" variant="outline" className="h-7 text-xs gap-1">
                                <Vault className="h-3 w-3" />
                                <span>الخزنة الخاصة</span>
                            </Button>
                        </Link>
                        <Button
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
                                size="sm"
                                variant="ghost"
                                onClick={() => handleDelete(inv)}
                                className="h-7 w-7 p-0 text-muted-foreground hover:text-destructive"
                                title="حذف المستثمر"
                            >
                                <Trash2 className="h-3.5 w-3.5" />
                            </Button>
                        )}
                    </div>
                );
            },
        },
    ];

    const renderMobileCard = (inv: Investor) => {
        const totalVault = Number(inv.capital_balance) + Number(inv.profit_balance);
        const canDelete = Number(inv.capital_balance) <= 0 && Number(inv.profit_balance) <= 0;

        return (
            <div className="space-y-2 text-xs">
                <div className="flex items-center justify-between">
                    <div className="flex items-center gap-2">
                        <span className="font-mono font-bold text-primary">{inv.code}</span>
                        <Link
                            href={`/investors/${inv.id}`}
                            className="font-bold text-foreground hover:underline text-sm"
                        >
                            {inv.name}
                        </Link>
                    </div>
                    <Badge
                        variant={inv.status === 'active' ? 'default' : 'secondary'}
                        className="text-[10px]"
                    >
                        {inv.status === 'active' ? 'نشط' : 'متوقف'}
                    </Badge>
                </div>

                {inv.phone && (
                    <div className="flex items-center gap-1 text-[11px] text-muted-foreground">
                        <Phone className="h-3 w-3" />
                        <span className="font-mono" dir="ltr">{inv.phone}</span>
                    </div>
                )}

                {inv.notes && (
                    <p className="text-[11px] text-muted-foreground bg-muted/40 px-2 py-1 rounded">
                        {inv.notes}
                    </p>
                )}

                <div className="grid grid-cols-2 gap-2 pt-1">
                    <div className="p-2 rounded-lg bg-purple-500/5 border border-purple-500/10">
                        <div className="text-[10px] text-muted-foreground">رأس المال</div>
                        <MoneyDisplay amount={inv.capital_balance} currency={inv.currency} size="sm" variant="purple" />
                    </div>
                    <div className="p-2 rounded-lg bg-emerald-500/5 border border-emerald-500/10">
                        <div className="text-[10px] text-muted-foreground">الأرباح المتوفرة</div>
                        <MoneyDisplay amount={inv.profit_balance} currency={inv.currency} size="sm" variant="emerald" />
                    </div>
                </div>

                <div className="flex justify-between items-center text-xs pt-1 border-t border-border/50">
                    <span className="text-muted-foreground">رصيد الخزنة الخاصة:</span>
                    <MoneyDisplay amount={totalVault} currency={inv.currency} size="sm" variant="default" />
                </div>

                <div className="flex items-center gap-2 pt-1">
                    <Link href={`/investors/${inv.id}`} className="flex-1">
                        <Button size="sm" variant="outline" className="w-full text-xs h-8 gap-1">
                            <Vault className="h-3.5 w-3.5" />
                            <span>فتح الخزنة الخاصة ({inv.transactions_count ?? 0})</span>
                        </Button>
                    </Link>
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => openEdit(inv)}
                        className="h-8 w-8 p-0 text-muted-foreground hover:text-foreground shrink-0"
                    >
                        <Edit3 className="h-4 w-4" />
                    </Button>
                    {canDelete && (
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() => handleDelete(inv)}
                            className="h-8 w-8 p-0 text-muted-foreground hover:text-destructive shrink-0"
                        >
                            <Trash2 className="h-4 w-4" />
                        </Button>
                    )}
                </div>
            </div>
        );
    };

    return (
        <AuthenticatedLayout header="المستثمرون وخزائنهم الخاصة" activeNav="investors">
            <Head title="المستثمرون وخزائنهم الخاصة" />

            <div className="space-y-6" dir="rtl">
                <PageHeader
                    title="المستثمرون والخزائن الخاصة"
                    description="نظام مستقل للمستثمرين — كل مستثمر يمتلك خزنته الخاصة المنفصلة تماماً عن الخزنة الرئيسية"
                    icon={Users}
                    badge={
                        <Badge variant="secondary" className="font-mono text-xs">
                            {stats.investorsCount} مستثمر
                        </Badge>
                    }
                    actions={
                        <Button onClick={() => setCreateOpen(true)} className="gap-1.5 h-9 text-xs">
                            <PlusCircle className="h-4 w-4" />
                            <span>إضافة مستثمر جديد</span>
                        </Button>
                    }
                />

                <StatGrid columns={4}>
                    <StatCard
                        title="إجمالي رؤوس أموال المستثمرين"
                        value={stats.totalCapital}
                        color="purple"
                        icon={PiggyBank}
                        description="مجموع إيداعات رؤوس الأموال النشطة"
                    />

                    <StatCard
                        title="إجمالي أرباح المستثمرين"
                        value={stats.totalProfits}
                        color="emerald"
                        icon={TrendingUp}
                        description="الأرباح المتوفرة في خزائن المستثمرين"
                    />

                    <StatCard
                        title="إجمالي أرصدة الخزائن الخاصة"
                        value={stats.totalBalance}
                        color="blue"
                        icon={Wallet}
                        description="رؤوس الأموال + الأرباح المتوفرة"
                    />

                    <StatCard
                        title="إجمالي المسحوبات"
                        value={stats.totalWithdrawn}
                        color="amber"
                        icon={ArrowUpRight}
                        description="مجموع المبالغ المسحوبة تاريخياً"
                    />
                </StatGrid>

                {/* Search bar */}
                <form onSubmit={handleSearch} className="flex flex-wrap items-center gap-2 bg-card p-3 rounded-xl border border-border shadow-xs">
                    <div className="relative flex-1 min-w-[220px]">
                        <Search className="h-4 w-4 text-muted-foreground absolute right-3 top-1/2 -translate-y-1/2" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="بحث بالاسم، الكود، أو رقم الهاتف..."
                            className="pr-9 h-9 text-xs"
                        />
                    </div>
                    <Button type="submit" size="sm" variant="secondary" className="h-9 text-xs gap-1">
                        <Search className="h-3.5 w-3.5" />
                        <span>بحث</span>
                    </Button>
                    {filters?.search && (
                        <Button type="button" size="sm" variant="ghost" onClick={resetSearch} className="h-9 text-xs gap-1">
                            <RotateCcw className="h-3.5 w-3.5" />
                            <span>إعادة تعيين</span>
                        </Button>
                    )}
                </form>

                <DataGrid<Investor>
                    title="قائمة المستثمرين وخزائنهم الخاصة"
                    description="اضغط على (الخزنة الخاصة) للدخول إلى خزنة المستثمر وإجراء الإيداع والسحب وإيداع الأرباح مع سجل التتبع"
                    icon={Users}
                    columns={columns}
                    data={investors}
                    total={investors.length}
                    renderMobileCard={renderMobileCard}
                    emptyMessage="لا يوجد مستثمرون مسجلون حالياً. اضغط على 'إضافة مستثمر جديد' للبدء."
                />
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
