import { Head, router } from '@inertiajs/react';
import { AlertTriangle, BookOpen, CheckCircle2, ChevronDown, ChevronRight, Search, UserPlus, X } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';
import { ComboSelect, ComboSelectItem } from '@/components/ComboSelect';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, formatDateTime } from '@/utils/dateUtils';

interface PassbookRow {
    id: number;
    passbook_lot_id: number;
    book_code: string;
    book_number: number;
    lot_no?: string | null;
    lot_issued_date?: string | null;
    branch_id: number;
    branch_name?: string | null;
    status: string;
    fee_amount: number;
    member_admission_id?: number | null;
    member_name?: string | null;
    member_code?: string | null;
    mobile_number?: string | null;
    issued_at?: string | null;
    issued_by_name?: string | null;
    remarks?: string | null;
}

interface PassbookLotSummary {
    id: number;
    lot_no: string;
    prefix?: string | null;
    book_no_from: number;
    book_no_to: number;
    total_books: number;
    in_stock_count: number;
    issued_count: number;
    damaged_count: number;
    issued_date?: string | null;
    branch_name?: string | null;
}

interface MemberWithoutPassbook {
    id: number;
    application_no: string;
    name: string;
    mobile_number?: string | null;
}

export default function MemberPassbooksIndex({
    passbooks,
    lots,
    stats,
    membersWithoutPassbook,
    nextAvailableBook,
    branch,
    branches,
    canSelectBranch,
    dayState,
    filters,
}: {
    passbooks: PassbookRow[];
    lots: PassbookLotSummary[];
    stats: { total: number; in_stock: number; issued: number; damaged_lost: number };
    membersWithoutPassbook: MemberWithoutPassbook[];
    nextAvailableBook?: { id: number; book_code: string; book_number: number } | null;
    branch?: { id: number; name: string; code?: string | null; accounting_enabled: boolean } | null;
    branches: Array<{ id: number; name: string; code?: string | null }>;
    canSelectBranch: boolean;
    dayState?: { has_open_day?: boolean; business_date?: string | null } | null;
    filters: { branch_id?: number | null; status?: string; search?: string };
}) {
    const [issueOpen, setIssueOpen] = useState(false);
    const [branchId, setBranchId] = useState<number | null>(filters.branch_id ?? null);
    const [status, setStatus] = useState(filters.status ?? 'all');
    const [search, setSearch] = useState(filters.search ?? '');
    const [selectedMemberId, setSelectedMemberId] = useState<number | null>(null);
    const [issuing, setIssuing] = useState(false);

    const autoExpand = Boolean((filters.search && filters.search.trim() !== '') || (filters.status && filters.status !== 'all'));
    const [expandedLotIds, setExpandedLotIds] = useState<Record<number, boolean>>({});

    const toggleLot = (lotId: number) => {
        setExpandedLotIds((prev) => ({
            ...prev,
            [lotId]: !(prev[lotId] ?? autoExpand),
        }));
    };

    const branchOptions = useMemo<ComboSelectItem<number>[]>(
        () =>
            branches.map((b) => ({
                value: b.id,
                label: `${b.code ? `${b.code} — ` : ''}${b.name}`,
                keywords: `${b.code ?? ''} ${b.name}`,
            })),
        [branches],
    );

    const memberOptions = useMemo<ComboSelectItem<number>[]>(
        () =>
            membersWithoutPassbook.map((m) => ({
                value: m.id,
                label: `${m.application_no} — ${m.name}${m.mobile_number ? ` (${m.mobile_number})` : ''}`,
                keywords: `${m.application_no} ${m.name} ${m.mobile_number ?? ''}`,
            })),
        [membersWithoutPassbook],
    );

    const passbooksByLot = useMemo(() => {
        const grouped = new Map<number, PassbookRow[]>();
        for (const pb of passbooks) {
            const list = grouped.get(pb.passbook_lot_id) ?? [];
            list.push(pb);
            grouped.set(pb.passbook_lot_id, list);
        }
        return grouped;
    }, [passbooks]);

    const visibleLots = useMemo(() => {
        if (!autoExpand) return lots;
        return lots.filter((l) => (passbooksByLot.get(l.id)?.length ?? 0) > 0);
    }, [lots, passbooksByLot, autoExpand]);

    const applyFilter = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/member-passbooks',
            {
                branch_id: branchId || undefined,
                status,
                search: search || undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const issuePassbook = (e: FormEvent) => {
        e.preventDefault();
        if (!selectedMemberId) return;
        setIssuing(true);
        router.post(
            '/member-passbooks/issue',
            { member_admission_id: selectedMemberId },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelectedMemberId(null);
                    setIssueOpen(false);
                },
                onFinish: () => setIssuing(false),
            },
        );
    };

    const markStatus = (id: number, newStatus: 'damaged' | 'lost') => {
        if (!confirm(`আপনি কি নিশ্চিত এই পাসবুকটি ${newStatus} হিসেবে চিহ্নিত করতে চান?`)) return;
        router.patch(`/member-passbooks/${id}/status`, { status: newStatus }, { preserveScroll: true });
    };

    return (
        <AdminLayout>
            <Head title="Member Passbooks" />
            <div className="w-full space-y-4 p-4 md:p-6">
                <div className="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="flex items-center gap-2 text-lg font-extrabold text-slate-900">
                            <BookOpen className="h-5 w-5 text-brand" />
                            Member Passbooks {branch ? `— ${branch.name}` : ''}
                        </h1>
                        <div className="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-slate-600">
                            <span>মোট: <strong>{stats.total}</strong></span>
                            <span className="text-emerald-700">স্টকে: <strong>{stats.in_stock}</strong></span>
                            <span className="text-sky-700">ইস্যু: <strong>{stats.issued}</strong></span>
                            <span className="text-rose-600">নষ্ট/হারানো: <strong>{stats.damaged_lost}</strong></span>
                            {nextAvailableBook ? (
                                <span className="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-2 py-0.5 font-bold text-emerald-700">
                                    <CheckCircle2 className="h-3 w-3" /> পরবর্তী: {nextAvailableBook.book_code}
                                </span>
                            ) : (
                                <span className="inline-flex items-center gap-1 rounded-md bg-rose-50 px-2 py-0.5 font-bold text-rose-700">
                                    <AlertTriangle className="h-3 w-3" /> স্টক খালি
                                </span>
                            )}
                        </div>
                    </div>
                    {membersWithoutPassbook.length > 0 && (
                        <button
                            type="button"
                            onClick={() => setIssueOpen(true)}
                            className="inline-flex items-center gap-1.5 rounded-xl bg-brand px-4 py-2 text-xs font-bold text-white hover:bg-brand-dark"
                        >
                            <UserPlus className="h-4 w-4" /> পাসবুক ইস্যু ({membersWithoutPassbook.length})
                        </button>
                    )}
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                    <form onSubmit={applyFilter} className="mb-3 flex flex-wrap items-center gap-2 text-xs">
                        {canSelectBranch && (
                            <div className="w-60">
                                <ComboSelect<number>
                                    value={branchId}
                                    onChange={(val) => setBranchId(val)}
                                    items={branchOptions}
                                    placeholder="সব শাখা..."
                                    size="sm"
                                />
                            </div>
                        )}
                        <select value={status} onChange={(e) => setStatus(e.target.value)} className="rounded-xl border border-slate-200 px-3 py-1.5">
                            <option value="all">সব স্ট্যাটাস</option>
                            <option value="issued">ইস্যুকৃত (Issued)</option>
                            <option value="in_stock">স্টকে আছে (In Stock)</option>
                            <option value="damaged">নষ্ট (Damaged)</option>
                            <option value="lost">হারানো (Lost)</option>
                        </select>
                        <div className="relative min-w-[200px] flex-1">
                            <Search className="absolute top-2 left-2.5 h-3.5 w-3.5 text-slate-400" />
                            <input
                                type="text"
                                placeholder="বই নম্বর, লট, বা সদস্যের নাম/কোড..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="w-full rounded-xl border border-slate-200 py-1.5 pr-3 pl-8"
                            />
                        </div>
                        <button type="submit" className="rounded-xl bg-slate-800 px-4 py-1.5 font-bold text-white hover:bg-slate-700">
                            খুঁজুন
                        </button>
                    </form>

                    <div className="space-y-2.5">
                        {visibleLots.length === 0 ? (
                            <div className="py-8 text-center text-xs text-slate-400">কোনো পাসবুক লট পাওয়া যায়নি।</div>
                        ) : (
                            visibleLots.map((lot) => {
                                const lotRows = passbooksByLot.get(lot.id) ?? [];
                                const isExpanded = expandedLotIds[lot.id] ?? autoExpand;

                                return (
                                    <div key={lot.id} className="overflow-hidden rounded-xl border border-slate-200">
                                        <button
                                            type="button"
                                            onClick={() => toggleLot(lot.id)}
                                            className="flex w-full flex-wrap items-center justify-between gap-2 bg-slate-50 px-3.5 py-2.5 text-left text-xs hover:bg-slate-100"
                                        >
                                            <div className="flex items-center gap-2">
                                                {isExpanded ? (
                                                    <ChevronDown className="h-4 w-4 text-slate-500" />
                                                ) : (
                                                    <ChevronRight className="h-4 w-4 text-slate-500" />
                                                )}
                                                <span className="font-extrabold text-brand-dark">{lot.lot_no}</span>
                                                <span className="font-mono text-[11px] text-slate-600">
                                                    ({lot.prefix || ''}
                                                    {lot.book_no_from} → {lot.prefix || ''}
                                                    {lot.book_no_to})
                                                </span>
                                                {lot.issued_date && (
                                                    <span className="text-[11px] text-slate-500">• {formatDate(lot.issued_date)}</span>
                                                )}
                                                {lot.branch_name && canSelectBranch && (
                                                    <span className="text-[11px] font-semibold text-slate-600">• {lot.branch_name}</span>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-2 text-[11px]">
                                                <span className="rounded-md bg-white px-2 py-0.5 font-bold text-slate-700">মোট: {lot.total_books}</span>
                                                <span className="rounded-md bg-emerald-100 px-2 py-0.5 font-bold text-emerald-800">স্টকে: {lot.in_stock_count}</span>
                                                <span className="rounded-md bg-sky-100 px-2 py-0.5 font-bold text-sky-800">ইস্যু: {lot.issued_count}</span>
                                                {lot.damaged_count > 0 && (
                                                    <span className="rounded-md bg-rose-100 px-2 py-0.5 font-bold text-rose-700">নষ্ট: {lot.damaged_count}</span>
                                                )}
                                            </div>
                                        </button>

                                        {isExpanded && (
                                            <div className="overflow-x-auto border-t border-slate-200 bg-white">
                                                <table className="w-full text-left text-xs">
                                                    <thead className="border-b border-slate-100 bg-slate-50/50 text-[11px] font-bold text-slate-500">
                                                        <tr>
                                                            <th className="px-3 py-2">বই নম্বর</th>
                                                            <th className="px-3 py-2">সদস্য</th>
                                                            <th className="px-3 py-2">স্ট্যাটাস</th>
                                                            <th className="px-3 py-2 text-right">মূল্য (৳)</th>
                                                            <th className="px-3 py-2">ইস্যুর তারিখ</th>
                                                            <th className="px-3 py-2 text-right">অ্যাকশন</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-slate-100">
                                                        {lotRows.length === 0 ? (
                                                            <tr>
                                                                <td colSpan={6} className="px-3 py-4 text-center text-slate-400">
                                                                    এই ফিল্টারে কোনো পাসবুক নেই।
                                                                </td>
                                                            </tr>
                                                        ) : (
                                                            lotRows.map((pb) => (
                                                                <tr key={pb.id} className="hover:bg-slate-50">
                                                                    <td className="px-3 py-2 font-mono font-extrabold text-slate-900">{pb.book_code}</td>
                                                                    <td className="px-3 py-2">
                                                                        {pb.member_name ? (
                                                                            <div>
                                                                                <div className="font-bold text-slate-800">{pb.member_name}</div>
                                                                                <div className="text-[10px] text-slate-500">{pb.member_code}</div>
                                                                            </div>
                                                                        ) : (
                                                                            <span className="text-slate-400">—</span>
                                                                        )}
                                                                    </td>
                                                                    <td className="px-3 py-2">
                                                                        <span
                                                                            className={`rounded-md px-2 py-0.5 text-[10px] font-bold ${
                                                                                pb.status === 'issued'
                                                                                    ? 'bg-sky-100 text-sky-800'
                                                                                    : pb.status === 'in_stock'
                                                                                      ? 'bg-emerald-100 text-emerald-800'
                                                                                      : 'bg-rose-100 text-rose-700'
                                                                            }`}
                                                                        >
                                                                            {pb.status}
                                                                        </span>
                                                                    </td>
                                                                    <td className="px-3 py-2 text-right font-semibold">৳{pb.fee_amount.toFixed(2)}</td>
                                                                    <td className="px-3 py-2 whitespace-nowrap text-slate-600">
                                                                        {pb.issued_at ? formatDateTime(pb.issued_at) : '-'}
                                                                    </td>
                                                                    <td className="px-3 py-2 text-right">
                                                                        {(pb.status === 'in_stock' || pb.status === 'issued') && (
                                                                            <div className="inline-flex gap-1">
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => markStatus(pb.id, 'damaged')}
                                                                                    className="rounded-lg border border-amber-200 px-2 py-0.5 text-[10px] font-semibold text-amber-700 hover:bg-amber-50"
                                                                                >
                                                                                    Damaged
                                                                                </button>
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => markStatus(pb.id, 'lost')}
                                                                                    className="rounded-lg border border-rose-200 px-2 py-0.5 text-[10px] font-semibold text-rose-700 hover:bg-rose-50"
                                                                                >
                                                                                    Lost
                                                                                </button>
                                                                            </div>
                                                                        )}
                                                                    </td>
                                                                </tr>
                                                            ))
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        )}
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            </div>

            {issueOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
                    <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white shadow-2xl">
                        <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                            <h2 className="text-sm font-extrabold text-slate-900">সদস্যকে পাসবুক ইস্যু (ফি: ৳10.00)</h2>
                            <button type="button" onClick={() => setIssueOpen(false)} className="rounded-lg p-1 text-slate-400 hover:bg-slate-100">
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        <form onSubmit={issuePassbook} className="space-y-3 p-5 text-xs">
                            {branch?.accounting_enabled && !dayState?.has_open_day && (
                                <div className="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 p-2.5 text-amber-800">
                                    <AlertTriangle className="h-4 w-4 shrink-0" />
                                    <span>ম্যানুয়ালি ইস্যু করতে শাখার Business Day ওপেন থাকতে হবে।</span>
                                </div>
                            )}

                            <div>
                                <label className="mb-1 block font-bold text-slate-700">সদস্য নির্বাচন করুন *</label>
                                <ComboSelect<number>
                                    value={selectedMemberId}
                                    onChange={(val) => setSelectedMemberId(val)}
                                    items={memberOptions}
                                    placeholder={`সদস্য খুঁজুন বা নির্বাচন করুন (${membersWithoutPassbook.length} জন)...`}
                                    portal={false}
                                    size="sm"
                                />
                            </div>

                            <div className="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                                <span>অটো-সিরিয়াল: <strong>{nextAvailableBook?.book_code ?? 'স্টক নেই'}</strong></span>
                                <span className="font-bold text-slate-800">মূল্য: ৳10.00</span>
                            </div>

                            <div className="flex justify-end gap-2 pt-2">
                                <button
                                    type="button"
                                    onClick={() => setIssueOpen(false)}
                                    className="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600"
                                >
                                    বন্ধ করুন
                                </button>
                                <button
                                    type="submit"
                                    disabled={issuing || !selectedMemberId || !nextAvailableBook || (branch?.accounting_enabled && !dayState?.has_open_day)}
                                    className="rounded-xl bg-brand px-4 py-2 font-bold text-white hover:bg-brand-dark disabled:opacity-50"
                                >
                                    {issuing ? 'ইস্যু হচ্ছে...' : 'Confirm Issue'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
