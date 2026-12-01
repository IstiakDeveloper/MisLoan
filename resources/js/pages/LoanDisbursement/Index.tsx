import { Head } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/utils/dateUtils';
import {
    DisbursementFilterBar,
    DisbursementHeader,
    GbankerLoanTable,
    SharedDisbursementPageProps,
} from './components/DisbursementShared';

export default function LoanDisbursementIndex({
    rows,
    filters,
    branch,
    branches,
    canSelectBranch,
    dayState,
    samities,
}: SharedDisbursementPageProps) {
    return (
        <AdminLayout>
            <Head title="Loan Disbursements" />
            <div className="w-full space-y-4 p-4 md:p-6">
                <DisbursementHeader
                    title="Transactions — Loan Disbursements"
                    subtitle="বিতরণকৃত ঋণসমূহ, তৈরি হওয়া Loan Account নম্বর এবং পেমেন্ট মাধ্যম।"
                    branch={branch}
                    dayState={dayState}
                />

                <DisbursementFilterBar
                    baseUrl="/loan-disbursements"
                    filters={filters}
                    branches={branches}
                    canSelectBranch={canSelectBranch}
                    samities={samities}
                />

                <GbankerLoanTable
                    rows={rows}
                    useDisbursedAmount
                    extraColumnsHeader={<th className="px-3 py-2.5 whitespace-nowrap">Disburse Info</th>}
                    renderExtraColumns={(row) => (
                        <td className="px-3 py-2.5 whitespace-nowrap">
                            <div className="font-bold text-emerald-700">
                                {row.disbursed_at ? formatDate(row.disbursed_at) : '-'} ({row.disbursement_method || 'cash'})
                            </div>
                            {row.disbursement_reference && <div className="text-[10px] text-slate-500">Ref: {row.disbursement_reference}</div>}
                        </td>
                    )}
                    renderActions={(row) => (
                        <a
                            href={`/member/loan-applications/${row.id}`}
                            className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            <FileText className="h-3 w-3" /> দেখুন
                        </a>
                    )}
                />
            </div>
        </AdminLayout>
    );
}
