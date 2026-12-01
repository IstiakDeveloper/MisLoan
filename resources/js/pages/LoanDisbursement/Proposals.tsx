import { Head, router } from '@inertiajs/react';
import { Clock, FileText, Send } from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '@/layouts/admin-layout';
import {
    DisbursementFilterBar,
    DisbursementHeader,
    DisbursementRow,
    GbankerLoanTable,
    SharedDisbursementPageProps,
} from './components/DisbursementShared';

interface Props extends SharedDisbursementPageProps {
    proposalTab: 'ready_for_ho' | 'ho_pending';
    proposalCounts: {
        ready_for_ho: number;
        ho_pending: number;
    };
}

export default function LoanProposalsPage({
    proposalTab,
    proposalCounts,
    rows,
    filters,
    branch,
    branches,
    canSelectBranch,
    dayState,
    samities,
    canOperate,
}: Props) {
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [sending, setSending] = useState(false);

    const switchTab = (nextTab: 'ready_for_ho' | 'ho_pending') => {
        setSelectedIds([]);
        router.get(
            '/loan-disbursements/proposals',
            {
                tab: nextTab,
                branch_id: filters.branch_id || undefined,
                samity_id: filters.samity_id || undefined,
                search: filters.search || undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const toggleId = (id: number) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const toggleAll = (checked: boolean) => {
        setSelectedIds(checked ? rows.map((r) => r.id) : []);
    };

    const sendSingleToHo = (row: DisbursementRow) => {
        if (sending) return;
        setSending(true);
        router.patch(
            `/member/loan-applications/${row.id}/send-to-head-office`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => setSelectedIds((prev) => prev.filter((id) => id !== row.id)),
                onFinish: () => setSending(false),
            },
        );
    };

    const sendBulkToHo = () => {
        if (sending || selectedIds.length === 0) return;
        setSending(true);
        if (selectedIds.length === 1) {
            router.patch(
                `/member/loan-applications/${selectedIds[0]}/send-to-head-office`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => setSelectedIds([]),
                    onFinish: () => setSending(false),
                },
            );
            return;
        }
        router.post(
            '/member/loan-applications/send-to-head-office-bulk',
            { ids: selectedIds },
            {
                preserveScroll: true,
                onSuccess: () => setSelectedIds([]),
                onFinish: () => setSending(false),
            },
        );
    };

    const isReadyTab = proposalTab === 'ready_for_ho';

    return (
        <AdminLayout>
            <Head title="Loan Proposal" />
            <div className="w-full space-y-4 p-4 md:p-6">
                <DisbursementHeader
                    title="Transactions — Loan Proposal"
                    subtitle="Head Office-এ পাঠানোর জন্য প্রস্তুত (Ready for HO) এবং সাবমিট করা পেন্ডিং আবেদনসমূহ।"
                    branch={branch}
                    dayState={dayState}
                />

                <div className="border-b border-slate-200">
                    <nav className="-mb-px flex flex-wrap gap-6" aria-label="Proposal tabs">
                        <button
                            type="button"
                            onClick={() => switchTab('ready_for_ho')}
                            className={`inline-flex items-center gap-2 border-b-2 px-1 py-2.5 text-xs font-bold transition-colors ${
                                isReadyTab
                                    ? 'border-brand text-brand'
                                    : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'
                            }`}
                        >
                            <Send className="h-3.5 w-3.5" />
                            <span>Ready for Head Office</span>
                            <span
                                className={`rounded-full px-2 py-0.5 text-[10px] font-extrabold ${
                                    isReadyTab ? 'bg-brand/10 text-brand' : 'bg-slate-100 text-slate-600'
                                }`}
                            >
                                {proposalCounts.ready_for_ho}
                            </span>
                        </button>
                        <button
                            type="button"
                            onClick={() => switchTab('ho_pending')}
                            className={`inline-flex items-center gap-2 border-b-2 px-1 py-2.5 text-xs font-bold transition-colors ${
                                !isReadyTab
                                    ? 'border-brand text-brand'
                                    : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'
                            }`}
                        >
                            <Clock className="h-3.5 w-3.5" />
                            <span>Sent to HO (Pending Approval)</span>
                            <span
                                className={`rounded-full px-2 py-0.5 text-[10px] font-extrabold ${
                                    !isReadyTab ? 'bg-brand/10 text-brand' : 'bg-slate-100 text-slate-600'
                                }`}
                            >
                                {proposalCounts.ho_pending}
                            </span>
                        </button>
                    </nav>
                </div>

                <DisbursementFilterBar
                    baseUrl="/loan-disbursements/proposals"
                    extraParams={{ tab: proposalTab }}
                    filters={filters}
                    branches={branches}
                    canSelectBranch={canSelectBranch}
                    samities={samities}
                />

                {isReadyTab && canOperate && selectedIds.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-brand/30 bg-brand-softer px-4 py-2.5">
                        <span className="text-xs font-bold text-brand-dark">
                            {selectedIds.length}টি ঋণ আবেদন নির্বাচিত হয়েছে
                        </span>
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => setSelectedIds([])}
                                className="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                            >
                                বাতিল
                            </button>
                            <button
                                type="button"
                                disabled={sending}
                                onClick={sendBulkToHo}
                                className="inline-flex items-center gap-1.5 rounded-xl bg-brand px-4 py-1.5 text-xs font-bold text-white hover:bg-brand-dark disabled:opacity-50"
                            >
                                <Send className="h-3.5 w-3.5" />
                                {sending ? 'পাঠানো হচ্ছে...' : `HO পাঠান (${selectedIds.length})`}
                            </button>
                        </div>
                    </div>
                )}

                <GbankerLoanTable
                    rows={rows}
                    storageKey="loan_proposals_table"
                    tableTitle={isReadyTab ? 'Ready for Head Office তালিকা' : 'Sent to HO (Pending Approval) তালিকা'}
                    selectable={isReadyTab && canOperate}
                    selectedIds={selectedIds}
                    onToggleId={toggleId}
                    onToggleAll={toggleAll}
                    extraColumnsHeader={<th className="px-3 py-2.5 whitespace-nowrap">Status</th>}
                    renderExtraColumns={(row) => (
                        <td className="px-3 py-2.5 whitespace-nowrap">
                            <span className="inline-flex rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-800">
                                {row.status}
                            </span>
                        </td>
                    )}
                    renderActions={(row) => (
                        <div className="inline-flex items-center justify-end gap-1.5">
                            <a
                                href={`/member/loan-applications/${row.id}`}
                                className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-100"
                            >
                                <FileText className="h-3 w-3" /> দেখুন
                            </a>
                            {isReadyTab && canOperate && (
                                <button
                                    type="button"
                                    disabled={sending}
                                    onClick={() => sendSingleToHo(row)}
                                    className="inline-flex items-center gap-1 rounded-lg bg-brand px-2.5 py-1 text-[11px] font-bold text-white hover:bg-brand-dark disabled:opacity-50"
                                >
                                    <Send className="h-3 w-3" /> HO পাঠান
                                </button>
                            )}
                        </div>
                    )}
                />
            </div>
        </AdminLayout>
    );
}
