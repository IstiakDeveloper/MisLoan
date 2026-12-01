import { Head, router, useForm } from '@inertiajs/react';
import { BookOpen, Plus, Search, X } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';
import { ComboSelect, ComboSelectItem } from '@/components/ComboSelect';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/utils/dateUtils';

interface BranchOption {
    id: number;
    name: string;
    code?: string | null;
    accounting_enabled: boolean;
}

interface BranchStockSummary extends BranchOption {
    total_books: number;
    in_stock_books: number;
    issued_books: number;
}

interface PassbookLotRow {
    id: number;
    lot_no: string;
    prefix?: string | null;
    book_no_from: number;
    book_no_to: number;
    total_books: number;
    in_stock_count: number;
    issued_count: number;
    damaged_count: number;
    issued_date: string;
    notes?: string | null;
    branch_id: number;
    branch_name?: string | null;
    branch_code?: string | null;
    branch_accounting_enabled: boolean;
    created_by_name?: string | null;
}

export default function HeadOfficePassbookStockIndex({
    lots,
    branchSummary,
    branches,
    filters,
}: {
    lots: PassbookLotRow[];
    branchSummary: BranchStockSummary[];
    branches: BranchOption[];
    filters: { branch_id?: number | null; search?: string };
}) {
    const [createOpen, setCreateOpen] = useState(false);
    const [filterBranchId, setFilterBranchId] = useState<number | null>(filters.branch_id ?? null);
    const [search, setSearch] = useState(filters.search ?? '');

    const [qty, setQty] = useState('100');
    const [startingNo, setStartingNo] = useState('');

    const form = useForm({
        branch_id: '' as string | number,
        lot_no: '',
        book_no_from: '',
        book_no_to: '',
    });

    const lastIssue = useMemo(() => {
        const s = Number(startingNo);
        const q = Number(qty);
        if (!s || !q || s < 1 || q < 1) return '';
        return String(s + q - 1);
    }, [startingNo, qty]);

    const branchItems = useMemo<ComboSelectItem<number>[]>(() => {
        const sorted = [...branches].sort((a, b) => Number(b.accounting_enabled) - Number(a.accounting_enabled));
        return sorted.map((b) => ({
            value: b.id,
            label: `${b.code ? `${b.code} — ` : ''}${b.name}${b.accounting_enabled ? ' (Pilot)' : ''}`,
            keywords: `${b.code ?? ''} ${b.name} ${b.accounting_enabled ? 'pilot' : ''}`,
        }));
    }, [branches]);

    const submitLot = (e: FormEvent) => {
        e.preventDefault();
        if (!lastIssue) return;
        form.transform((data) => ({
            ...data,
            book_no_from: Number(startingNo),
            book_no_to: Number(lastIssue),
        }));
        form.post('/head-office/passbook-stocks', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('lot_no');
                setStartingNo('');
                setCreateOpen(false);
            },
        });
    };

    const applyFilter = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/head-office/passbook-stocks',
            {
                branch_id: filterBranchId || undefined,
                search: search || undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const activeSummary = branchSummary.filter((b) => b.accounting_enabled || b.total_books > 0);

    return (
        <AdminLayout>
            <Head title="Passbook Stock Management" />
            <div className="w-full space-y-4 p-4 md:p-6">
                <div className="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="flex items-center gap-2 text-lg font-extrabold text-slate-900">
                            <BookOpen className="h-5 w-5 text-brand" />
                            Passbook Stock Management
                        </h1>
                        <p className="text-xs text-slate-500">
                            হেড অফিস থেকে ব্রাঞ্চ-ওয়াইজ পাসবই লট ও সিরিয়াল স্টক।
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setCreateOpen(true)}
                        className="inline-flex items-center gap-1.5 rounded-xl bg-brand px-4 py-2 text-xs font-bold text-white hover:bg-brand-dark"
                    >
                        <Plus className="h-4 w-4" /> নতুন স্টক লট
                    </button>
                </div>

                {activeSummary.length > 0 && (
                    <div className="flex flex-wrap gap-2">
                        {activeSummary.map((b) => (
                            <div
                                key={b.id}
                                className="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs shadow-2xs"
                            >
                                <span className="font-bold text-slate-800">
                                    {b.code ? `${b.code} ` : ''}
                                    {b.name}
                                </span>
                                <span className="rounded-md bg-emerald-50 px-1.5 py-0.5 text-[11px] font-bold text-emerald-700">
                                    স্টক: {b.in_stock_books}
                                </span>
                                <span className="text-[11px] text-slate-500">ইস্যু: {b.issued_books}</span>
                            </div>
                        ))}
                    </div>
                )}

                <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                    <form onSubmit={applyFilter} className="mb-3 flex flex-wrap items-center gap-2 text-xs">
                        <div className="w-60">
                            <ComboSelect<number>
                                value={filterBranchId}
                                onChange={(val) => setFilterBranchId(val)}
                                items={branchItems}
                                placeholder="সব শাখা..."
                                size="sm"
                            />
                        </div>
                        <div className="relative min-w-[200px] flex-1">
                            <Search className="absolute top-2 left-2.5 h-3.5 w-3.5 text-slate-400" />
                            <input
                                type="text"
                                placeholder="লট নম্বর বা শাখা দিয়ে খুঁজুন..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="w-full rounded-xl border border-slate-200 py-1.5 pr-3 pl-8"
                            />
                        </div>
                        <button type="submit" className="rounded-xl bg-slate-800 px-4 py-1.5 font-bold text-white hover:bg-slate-700">
                            ফিল্টার
                        </button>
                    </form>

                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-bold text-slate-600">
                                <tr>
                                    <th className="px-3 py-2.5">তারিখ</th>
                                    <th className="px-3 py-2.5">শাখা</th>
                                    <th className="px-3 py-2.5">লট নম্বর</th>
                                    <th className="px-3 py-2.5">বই রেঞ্জ</th>
                                    <th className="px-3 py-2.5 text-right">মোট বই</th>
                                    <th className="px-3 py-2.5 text-right">স্টকে আছে</th>
                                    <th className="px-3 py-2.5 text-right">ইস্যুকৃত</th>
                                    <th className="px-3 py-2.5 text-right">নষ্ট/হারানো</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {lots.length === 0 ? (
                                    <tr>
                                        <td colSpan={8} className="px-3 py-8 text-center text-slate-400">
                                            এখনো কোনো পাসবুক লট এন্ট্রি করা হয়নি।
                                        </td>
                                    </tr>
                                ) : (
                                    lots.map((lot) => (
                                        <tr key={lot.id} className="hover:bg-slate-50">
                                            <td className="px-3 py-2.5 whitespace-nowrap">{formatDate(lot.issued_date)}</td>
                                            <td className="px-3 py-2.5 font-semibold text-slate-800">
                                                {lot.branch_code ? `${lot.branch_code} — ` : ''}
                                                {lot.branch_name}
                                            </td>
                                            <td className="px-3 py-2.5 font-bold text-brand-dark">{lot.lot_no}</td>
                                            <td className="px-3 py-2.5 font-mono">
                                                {lot.prefix || ''}
                                                {lot.book_no_from} → {lot.prefix || ''}
                                                {lot.book_no_to}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-bold">{lot.total_books}</td>
                                            <td className="px-3 py-2.5 text-right font-bold text-emerald-700">{lot.in_stock_count}</td>
                                            <td className="px-3 py-2.5 text-right font-bold text-sky-700">{lot.issued_count}</td>
                                            <td className="px-3 py-2.5 text-right text-rose-600">{lot.damaged_count}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {createOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
                    <div className="w-full max-w-lg rounded-2xl border border-slate-200 bg-white shadow-2xl">
                        <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                            <h2 className="text-sm font-extrabold text-slate-900">নতুন পাসবুক লট ইস্যু (Branch Stock)</h2>
                            <button type="button" onClick={() => setCreateOpen(false)} className="rounded-lg p-1 text-slate-400 hover:bg-slate-100">
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        <form onSubmit={submitLot} className="space-y-3 p-5 text-xs">
                            <div>
                                <label className="mb-1 block font-bold text-slate-700">OfficeID *</label>
                                <ComboSelect<number>
                                    value={form.data.branch_id ? Number(form.data.branch_id) : null}
                                    onChange={(val) => form.setData('branch_id', val ?? '')}
                                    items={branchItems}
                                    placeholder="শাখা খুঁজুন বা নির্বাচন করুন..."
                                    portal={false}
                                    size="sm"
                                />
                                {form.errors.branch_id && <p className="mt-1 text-[11px] text-rose-600">{form.errors.branch_id}</p>}
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="mb-1 block font-bold text-slate-700">LotNo *</label>
                                    <input
                                        type="text"
                                        required
                                        placeholder="9"
                                        value={form.data.lot_no}
                                        onChange={(e) => form.setData('lot_no', e.target.value)}
                                        className="w-full rounded-xl border border-slate-200 px-3 py-2"
                                    />
                                    {form.errors.lot_no && <p className="mt-1 text-[11px] text-rose-600">{form.errors.lot_no}</p>}
                                </div>
                                <div>
                                    <label className="mb-1 block font-bold text-slate-700">Qty *</label>
                                    <input
                                        type="number"
                                        min={1}
                                        max={5000}
                                        required
                                        placeholder="100"
                                        value={qty}
                                        onChange={(e) => setQty(e.target.value)}
                                        className="w-full rounded-xl border border-slate-200 px-3 py-2"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="mb-1 block font-bold text-slate-700">StartingNo *</label>
                                    <input
                                        type="number"
                                        min={1}
                                        required
                                        placeholder="1001"
                                        value={startingNo}
                                        onChange={(e) => setStartingNo(e.target.value)}
                                        className="w-full rounded-xl border border-slate-200 px-3 py-2"
                                    />
                                    {form.errors.book_no_from && <p className="mt-1 text-[11px] text-rose-600">{form.errors.book_no_from}</p>}
                                </div>
                                <div>
                                    <label className="mb-1 block font-bold text-slate-700">LastIssue</label>
                                    <input
                                        type="text"
                                        readOnly
                                        value={lastIssue}
                                        placeholder="1100"
                                        className="w-full rounded-xl border border-slate-200 bg-slate-100 px-3 py-2 font-bold text-slate-700"
                                    />
                                    {form.errors.book_no_to && <p className="mt-1 text-[11px] text-rose-600">{form.errors.book_no_to}</p>}
                                </div>
                            </div>

                            <div className="flex justify-end gap-2 pt-2">
                                <button
                                    type="button"
                                    onClick={() => setCreateOpen(false)}
                                    className="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600"
                                >
                                    বন্ধ করুন
                                </button>
                                <button
                                    type="submit"
                                    disabled={form.processing || !form.data.branch_id || !lastIssue}
                                    className="rounded-xl bg-brand px-5 py-2 font-bold text-white hover:bg-brand-dark disabled:opacity-50"
                                >
                                    {form.processing ? 'সংরক্ষণ হচ্ছে...' : 'স্টক এন্ট্রি করুন'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
