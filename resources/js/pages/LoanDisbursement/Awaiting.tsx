import { Head, router } from '@inertiajs/react';
import { FileText, RotateCw } from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/utils/dateUtils';
import {
    CancelRequestModal,
    DisbursementFilterBar,
    DisbursementHeader,
    DisbursementRow,
    GbankerLoanTable,
    SharedDisbursementPageProps,
} from './components/DisbursementShared';

export default function AwaitingTakeupPage({
    rows,
    filters,
    branch,
    branches,
    canSelectBranch,
    dayState,
    samities,
    canOperate,
}: SharedDisbursementPageProps) {
    const [cancellingRow, setCancellingRow] = useState<DisbursementRow | null>(null);

    const markReadyForHo = (row: DisbursementRow) => {
        router.patch(`/member/loan-applications/${row.id}/ready-from-awaiting`, {}, { preserveScroll: true });
    };

    return (
        <AdminLayout>
            <Head title="Awaiting Takeup (পরে নিবে)" />
            <div className="w-full space-y-4 p-4 md:p-6">
                <DisbursementHeader
                    title="Transactions — Awaiting Takeup (পরে নিবে)"
                    subtitle="সদস্য পরবর্তীতে নিতে চান এমন ঋণসমূহ। নিতে চাইলে «HO পাঠানোর জন্য রেডি» করুন অথবা বাতিল করুন।"
                    branch={branch}
                    dayState={dayState}
                />

                <DisbursementFilterBar
                    baseUrl="/loan-disbursements/awaiting"
                    filters={filters}
                    branches={branches}
                    canSelectBranch={canSelectBranch}
                    samities={samities}
                />

                <GbankerLoanTable
                    rows={rows}
                    extraColumnsHeader={<th className="px-3 py-2.5 whitespace-nowrap">সম্ভাব্য তারিখ ও নোট</th>}
                    renderExtraColumns={(row) => (
                        <td className="px-3 py-2.5">
                            <div className="font-semibold text-slate-800">
                                {row.planned_disbursement_date ? formatDate(row.planned_disbursement_date) : 'নির্ধারিত নয়'}
                            </div>
                            {row.awaiting_note && <div className="max-w-[160px] truncate text-[10px] text-slate-500" title={row.awaiting_note}>{row.awaiting_note}</div>}
                        </td>
                    )}
                    renderActions={(row) => (
                        <div className="inline-flex items-center justify-end gap-1.5">
                            <a
                                href={`/member/loan-applications/${row.id}`}
                                className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-100"
                            >
                                <FileText className="h-3 w-3" /> দেখুন
                            </a>
                            {canOperate && (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => markReadyForHo(row)}
                                        className="inline-flex items-center gap-1 rounded-lg bg-slate-800 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-brand"
                                    >
                                        <RotateCw className="h-3 w-3" /> HO পাঠানোর জন্য রেডি
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setCancellingRow(row)}
                                        className="rounded-lg border border-rose-200 bg-rose-50 px-2 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-100"
                                    >
                                        বাতিল
                                    </button>
                                </>
                            )}
                        </div>
                    )}
                />
            </div>

            {cancellingRow && <CancelRequestModal row={cancellingRow} onClose={() => setCancellingRow(null)} />}
        </AdminLayout>
    );
}
