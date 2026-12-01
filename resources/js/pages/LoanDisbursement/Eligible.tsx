import { Head } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '@/layouts/admin-layout';
import {
    CancelRequestModal,
    DeferModal,
    DisbursementFilterBar,
    DisbursementHeader,
    DisbursementRow,
    DisburseModal,
    GbankerLoanTable,
    SharedDisbursementPageProps,
} from './components/DisbursementShared';

export default function LoanApprovalsEligiblePage({
    rows,
    filters,
    branch,
    branches,
    canSelectBranch,
    dayState,
    bankAccounts,
    samities,
    canOperate,
}: SharedDisbursementPageProps) {
    const [disbursingRow, setDisbursingRow] = useState<DisbursementRow | null>(null);
    const [deferringRow, setDeferringRow] = useState<DisbursementRow | null>(null);
    const [cancellingRow, setCancellingRow] = useState<DisbursementRow | null>(null);

    return (
        <AdminLayout>
            <Head title="Loan Approvals Eligible" />
            <div className="w-full space-y-4 p-4 md:p-6">
                <DisbursementHeader
                    title="Transactions — Loan Approvals Eligible"
                    subtitle="অনুমোদিত ও বিতরণের অপেক্ষায় (Disbursement Waiting) থাকা ঋণসমূহ। এখান থেকে ডিসবার্স, «পরে নিবে» বা বাতিল করতে পারবেন।"
                    branch={branch}
                    dayState={dayState}
                />

                <DisbursementFilterBar
                    baseUrl="/loan-disbursements/eligible"
                    filters={filters}
                    branches={branches}
                    canSelectBranch={canSelectBranch}
                    samities={samities}
                />

                <GbankerLoanTable
                    rows={rows}
                    renderActions={(row) => (
                        <div className="inline-flex items-center justify-end gap-1.5">
                            <a
                                href={`/member/loan-applications/${row.id}`}
                                className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-100"
                            >
                                <FileText className="h-3 w-3" /> দেখুন
                            </a>
                            {canOperate && !row.has_pending_amount_change && (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => setDisbursingRow(row)}
                                        className="rounded-lg bg-brand px-2.5 py-1 text-[11px] font-bold text-white hover:bg-brand-dark"
                                    >
                                        Disburse
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setDeferringRow(row)}
                                        className="rounded-lg border border-amber-300 bg-amber-50 px-2 py-1 text-[11px] font-semibold text-amber-800 hover:bg-amber-100"
                                    >
                                        পরে নিবে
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

            {disbursingRow && (
                <DisburseModal
                    row={disbursingRow}
                    onClose={() => setDisbursingRow(null)}
                    dayState={dayState}
                    bankAccounts={bankAccounts}
                />
            )}
            {deferringRow && <DeferModal row={deferringRow} onClose={() => setDeferringRow(null)} />}
            {cancellingRow && <CancelRequestModal row={cancellingRow} onClose={() => setCancellingRow(null)} />}
        </AdminLayout>
    );
}
