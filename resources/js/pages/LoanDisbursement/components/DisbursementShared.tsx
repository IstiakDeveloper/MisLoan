import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    Building2,
    CalendarDays,
    Search,
    X,
    XCircle,
} from 'lucide-react';
import { FormEvent, ReactNode, useMemo, useState } from 'react';
import AutoFitTableContainer from '@/components/AutoFitTableContainer';
import { formatDate } from '@/utils/dateUtils';

export interface DisbursementRow {
    id: number;
    application_no: string;
    status: string;
    branch_id: number;
    branch_code?: string | null;
    branch_name?: string | null;
    branch_accounting_enabled: boolean;
    samity_code?: string | null;
    samity_name?: string | null;
    member_name: string;
    member_code?: string | null;
    mobile_number?: string | null;
    product_id: number;
    product_name?: string | null;
    product_code?: string | null;
    purpose_of_loan?: string | null;
    loan_term_months?: number;
    requested_amount: number;
    approved_amount: number;
    disbursed_amount: number;
    installment_amount: number;
    has_pending_amount_change: boolean;
    installment_type: string;
    interest_calculation_type: string;
    interest_rate: number;
    number_of_installments: number;
    reviewed_at?: string | null;
    approved_start_date?: string | null;
    planned_disbursement_date?: string | null;
    awaiting_note?: string | null;
    disbursed_at?: string | null;
    disbursement_method?: string | null;
    disbursement_reference?: string | null;
    submitted_at?: string | null;
    head_office_sent_at?: string | null;
    loan_account_id?: number | null;
    loan_account_no?: string | null;
    member_passbook_code?: string | null;
    member_passbook_lot?: string | null;
    next_available_passbook_code?: string | null;
    next_available_passbook_lot?: string | null;
    branch_passbook_in_stock_count?: number;
}

export interface BankAccountOption {
    id: number;
    bank_name: string;
    branch_name?: string | null;
    account_number: string;
    is_default: boolean;
}

export interface SharedDisbursementPageProps {
    rows: DisbursementRow[];
    filters: {
        branch_id?: number | null;
        samity_id?: number | null;
        search?: string;
    };
    branch?: { id: number; name: string; code?: string | null; accounting_enabled?: boolean } | null;
    branches: Array<{ id: number; name: string; code?: string | null }>;
    canSelectBranch: boolean;
    dayState?: {
        has_open_day?: boolean;
        business_date?: string | null;
        status?: string | null;
    } | null;
    bankAccounts: BankAccountOption[];
    samities: Array<{ id: number; name: string; code?: string | null }>;
    canOperate: boolean;
}

export const fmtMoney = (n: number) =>
    `৳${Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export function DisbursementHeader({
    title,
    subtitle,
    branch,
    dayState,
}: {
    title: string;
    subtitle: string;
    branch?: SharedDisbursementPageProps['branch'];
    dayState?: SharedDisbursementPageProps['dayState'];
}) {
    return (
        <div className="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs md:flex-row md:items-center md:justify-between">
            <div>
                <h1 className="text-lg font-extrabold text-slate-900">{title}</h1>
                <p className="text-xs text-slate-500">{subtitle}</p>
            </div>
            {branch?.accounting_enabled && (
                <span
                    className={`inline-flex items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-bold ${
                        dayState?.has_open_day
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                            : 'border-amber-200 bg-amber-50 text-amber-700'
                    }`}
                >
                    <CalendarDays className="h-3.5 w-3.5" />
                    {dayState?.has_open_day ? `Open Day: ${formatDate(dayState.business_date)}` : 'Business Day Closed'}
                </span>
            )}
        </div>
    );
}

export function DisbursementFilterBar({
    baseUrl,
    extraParams,
    filters,
    branches,
    canSelectBranch,
    samities,
}: {
    baseUrl: string;
    extraParams?: Record<string, string | number | undefined>;
    filters: SharedDisbursementPageProps['filters'];
    branches: SharedDisbursementPageProps['branches'];
    canSelectBranch: boolean;
    samities: SharedDisbursementPageProps['samities'];
}) {
    const [search, setSearch] = useState(filters.search || '');

    const applyFilters = (next: Record<string, string | number | undefined | null>) => {
        router.get(
            baseUrl,
            {
                ...extraParams,
                branch_id: next.branch_id !== undefined ? next.branch_id : filters.branch_id || undefined,
                samity_id: next.samity_id !== undefined ? next.samity_id : filters.samity_id || undefined,
                search: next.search !== undefined ? next.search : search || undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <div className="flex flex-wrap items-center gap-2.5 rounded-2xl border border-slate-200 bg-white p-3 shadow-xs">
            {canSelectBranch && (
                <div className="flex items-center gap-1.5">
                    <Building2 className="h-4 w-4 text-slate-400" />
                    <select
                        value={filters.branch_id ?? ''}
                        onChange={(e) => applyFilters({ branch_id: e.target.value ? Number(e.target.value) : null, samity_id: null })}
                        className="rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-medium text-slate-700"
                    >
                        <option value="">সকল শাখা (All Branches)</option>
                        {branches.map((b) => (
                            <option key={b.id} value={b.id}>
                                {b.code ? `${b.code} - ` : ''}
                                {b.name}
                            </option>
                        ))}
                    </select>
                </div>
            )}
            {samities.length > 0 && (
                <select
                    value={filters.samity_id ?? ''}
                    onChange={(e) => applyFilters({ samity_id: e.target.value ? Number(e.target.value) : null })}
                    className="rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-medium text-slate-700"
                >
                    <option value="">সকল সমিতি</option>
                    {samities.map((s) => (
                        <option key={s.id} value={s.id}>
                            {s.code ? `${s.code} - ` : ''}
                            {s.name}
                        </option>
                    ))}
                </select>
            )}
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    applyFilters({ search });
                }}
                className="relative flex min-w-[200px] flex-1 items-center"
            >
                <Search className="pointer-events-none absolute left-2.5 h-3.5 w-3.5 text-slate-400" />
                <input
                    type="text"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Loan No, Member Code বা নাম খুঁজুন..."
                    className="w-full rounded-xl border border-slate-200 bg-slate-50 py-1.5 pr-3 pl-8 text-xs text-slate-700 focus:border-brand focus:bg-white focus:outline-none"
                />
            </form>
        </div>
    );
}

export function GbankerLoanTable({
    rows,
    amountColumnLabel = 'PrincipalLoan',
    useDisbursedAmount = false,
    extraColumnsHeader,
    renderExtraColumns,
    renderActions,
    emptyText = 'No data available!',
    storageKey = 'loan_disbursements_table',
    tableTitle = 'ঋণ তালিকা',
    selectable = false,
    selectedIds = [],
    onToggleId,
    onToggleAll,
}: {
    rows: DisbursementRow[];
    amountColumnLabel?: string;
    useDisbursedAmount?: boolean;
    extraColumnsHeader?: ReactNode;
    renderExtraColumns?: (row: DisbursementRow) => ReactNode;
    renderActions: (row: DisbursementRow) => ReactNode;
    emptyText?: string;
    storageKey?: string;
    tableTitle?: string;
    selectable?: boolean;
    selectedIds?: number[];
    onToggleId?: (id: number) => void;
    onToggleAll?: (checked: boolean) => void;
}) {
    const allSelected = selectable && rows.length > 0 && rows.every((r) => selectedIds.includes(r.id));

    return (
        <AutoFitTableContainer
            minWidth={1180}
            storageKey={storageKey}
            title={tableTitle}
            subtitle={`(মোট ${rows.length} টি)`}
        >
            <table className="w-full text-left text-xs">
                    <thead className="border-b border-slate-200 bg-slate-50 text-[11px] font-bold text-slate-700">
                        <tr>
                            {selectable && (
                                <th className="w-9 px-3 py-2.5 text-center">
                                    <input
                                        type="checkbox"
                                        checked={allSelected}
                                        onChange={(e) => onToggleAll?.(e.target.checked)}
                                        className="h-3.5 w-3.5 rounded border-slate-300 text-brand focus:ring-brand"
                                        aria-label="Select all"
                                    />
                                </th>
                            )}
                            <th className="px-3 py-2.5 whitespace-nowrap">Loan No</th>
                            <th className="px-3 py-2.5 whitespace-nowrap">Office Code</th>
                            <th className="px-3 py-2.5 whitespace-nowrap">Samity Code</th>
                            <th className="px-3 py-2.5 whitespace-nowrap">Member Code</th>
                            <th className="px-3 py-2.5 whitespace-nowrap">Product Code</th>
                            <th className="px-3 py-2.5 whitespace-nowrap">LoanTerm</th>
                            <th className="px-3 py-2.5 whitespace-nowrap">Purpose</th>
                            <th className="px-3 py-2.5 whitespace-nowrap">Approve Date</th>
                            <th className="px-3 py-2.5 text-right whitespace-nowrap">{amountColumnLabel}</th>
                            <th className="px-3 py-2.5 text-right whitespace-nowrap">SC Rate</th>
                            <th className="px-3 py-2.5 text-right whitespace-nowrap">Loan Inst.</th>
                            {extraColumnsHeader}
                            <th className="px-3 py-2.5 text-right whitespace-nowrap">Action</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {rows.length === 0 ? (
                            <tr>
                                <td colSpan={15} className="px-4 py-10 text-center text-slate-400">
                                    {emptyText}
                                </td>
                            </tr>
                        ) : (
                            rows.map((row) => (
                                <tr key={row.id} className="hover:bg-slate-50/70">
                                    {selectable && (
                                        <td className="w-9 px-3 py-2.5 text-center">
                                            <input
                                                type="checkbox"
                                                checked={selectedIds.includes(row.id)}
                                                onChange={() => onToggleId?.(row.id)}
                                                className="h-3.5 w-3.5 rounded border-slate-300 text-brand focus:ring-brand"
                                                aria-label={`Select ${row.application_no}`}
                                            />
                                        </td>
                                    )}
                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                        <div className="font-bold text-slate-900">{row.loan_account_no || row.application_no}</div>
                                        {row.loan_account_no && <div className="text-[10px] text-slate-400">{row.application_no}</div>}
                                    </td>
                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                        <div className="font-semibold text-slate-800">{row.branch_code || '-'}</div>
                                        <div className="text-[10px] text-slate-500">{row.branch_name || '-'}</div>
                                    </td>
                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                        <div className="font-semibold text-slate-800">{row.samity_code || '-'}</div>
                                        <div className="text-[10px] text-slate-500">{row.samity_name || '-'}</div>
                                    </td>
                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                        <div className="font-semibold text-slate-900">{row.member_code || '-'}</div>
                                        <div className="text-[10px] text-slate-500">{row.member_name}</div>
                                    </td>
                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                        <div className="font-semibold text-slate-800">{row.product_code || '-'}</div>
                                        <div className="text-[10px] text-slate-500">{row.product_name || '-'}</div>
                                    </td>
                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                        <div>{row.loan_term_months || 12}M</div>
                                        <div className="text-[10px] text-slate-500">
                                            {row.number_of_installments} ({row.installment_type})
                                        </div>
                                    </td>
                                    <td className="px-3 py-2.5 max-w-[140px] truncate" title={row.purpose_of_loan || ''}>
                                        {row.purpose_of_loan || '-'}
                                    </td>
                                    <td className="px-3 py-2.5 whitespace-nowrap text-slate-600">
                                        {row.reviewed_at ? formatDate(row.reviewed_at) : '-'}
                                    </td>
                                    <td className="px-3 py-2.5 text-right font-bold text-slate-900 whitespace-nowrap">
                                        {fmtMoney(useDisbursedAmount ? row.disbursed_amount : row.approved_amount)}
                                    </td>
                                    <td className="px-3 py-2.5 text-right whitespace-nowrap text-slate-700">{row.interest_rate}%</td>
                                    <td className="px-3 py-2.5 text-right whitespace-nowrap font-semibold text-slate-800">
                                        {row.installment_amount > 0 ? fmtMoney(row.installment_amount) : '-'}
                                    </td>
                                    {renderExtraColumns?.(row)}
                                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{renderActions(row)}</td>
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
        </AutoFitTableContainer>
    );
}

export function DisburseModal({
    row,
    onClose,
    dayState,
    bankAccounts,
}: {
    row: DisbursementRow;
    onClose: () => void;
    dayState?: SharedDisbursementPageProps['dayState'];
    bankAccounts: BankAccountOption[];
}) {
    const freq = row.installment_type?.toLowerCase() === 'monthly' ? 'monthly' : 'weekly';
    const openDate = dayState?.has_open_day && dayState.business_date ? dayState.business_date : new Date().toISOString().slice(0, 10);
    const initialDue =
        row.approved_start_date ||
        (() => {
            const d = new Date(openDate);
            if (freq === 'monthly') d.setMonth(d.getMonth() + 1);
            else d.setDate(d.getDate() + 7);
            return d.toISOString().slice(0, 10);
        })();

    const [submitting, setSubmitting] = useState(false);
    const [disbDate, setDisbDate] = useState(openDate);
    const [disbAmount, setDisbAmount] = useState(String(row.approved_amount || row.requested_amount || 0));
    const [paymentMode, setPaymentMode] = useState<'cash' | 'bank' | 'cheque'>('cash');
    const [bankAccountId, setBankAccountId] = useState(String(bankAccounts.find((b) => b.is_default)?.id ?? bankAccounts[0]?.id ?? ''));
    const [bankRef, setBankRef] = useState('');
    const [pricingMethod, setPricingMethod] = useState<'flat' | 'declining'>(
        row.interest_calculation_type?.toLowerCase() === 'declining' ? 'declining' : 'flat',
    );
    const [installmentCount, setInstallmentCount] = useState(String(row.number_of_installments || 45));
    const [annualRate, setAnnualRate] = useState(String(row.interest_rate || 0));
    const [firstDueDate, setFirstDueDate] = useState(initialDue);
    const [formFee, setFormFee] = useState('0');
    const needsAutoPassbook = Boolean(row.branch_accounting_enabled && !row.member_passbook_code);
    const missingPassbookStock = needsAutoPassbook && !row.next_available_passbook_code;
    const [passbookFee, setPassbookFee] = useState('0');
    const [riskFund, setRiskFund] = useState('0');
    const [mandatorySavings, setMandatorySavings] = useState('0');
    const [narration, setNarration] = useState(`Loan disbursement ${row.application_no} - ${row.member_name}`);

    const totalDeductions = useMemo(
        () => (Number(formFee) || 0) + (Number(passbookFee) || 0) + (Number(riskFund) || 0) + (Number(mandatorySavings) || 0),
        [formFee, passbookFee, riskFund, mandatorySavings],
    );
    const netDisbursed = useMemo(() => Math.max(0, (Number(disbAmount) || 0) - totalDeductions), [disbAmount, totalDeductions]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setSubmitting(true);
        router.post(
            `/loan-disbursements/${row.id}/disburse`,
            {
                disbursement_date: disbDate,
                disbursed_amount: Number(disbAmount),
                payment_mode: paymentMode,
                disbursement_method: paymentMode,
                branch_bank_account_id: paymentMode !== 'cash' && bankAccountId ? Number(bankAccountId) : null,
                disbursement_reference: paymentMode !== 'cash' ? bankRef : null,
                pricing_method: pricingMethod,
                installment_frequency: freq,
                installment_count: Number(installmentCount),
                annual_rate: Number(annualRate),
                first_due_date: firstDueDate,
                form_fee_amount: Number(formFee) || 0,
                passbook_fee_amount: Number(passbookFee) || 0,
                risk_fund_amount: Number(riskFund) || 0,
                mandatory_savings_amount: Number(mandatorySavings) || 0,
                disbursement_narration: narration,
            },
            {
                preserveScroll: true,
                onSuccess: () => onClose(),
                onFinish: () => setSubmitting(false),
            },
        );
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
            <div className="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div className="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                    <div>
                        <h2 className="text-sm font-extrabold text-slate-900">ঋণ বিতরণ ও Accounting Auto-Entry</h2>
                        <p className="text-[11px] text-slate-500">
                            {row.application_no} • {row.member_name} ({row.product_name})
                        </p>
                    </div>
                    <button type="button" onClick={onClose} className="rounded-lg p-1 text-slate-400 hover:bg-slate-100">
                        <X className="h-4 w-4" />
                    </button>
                </div>
                <form onSubmit={submit} className="space-y-4 p-5 text-xs">
                    {row.branch_accounting_enabled && !dayState?.has_open_day && (
                        <div className="flex items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-800">
                            <AlertTriangle className="h-4 w-4 shrink-0" />
                            <span>এই শাখায় Business Day ওপেন নেই। ডিসবার্স করার আগে Work Process থেকে দিন শুরু করুন।</span>
                        </div>
                    )}

                    {row.branch_accounting_enabled && (
                        row.member_passbook_code ? (
                            <div className="flex items-center justify-between rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-emerald-800">
                                <span>
                                    সদস্যের পাসবই: <strong>{row.member_passbook_code}</strong>
                                    {row.member_passbook_lot ? ` (Lot: ${row.member_passbook_lot})` : ''}
                                </span>
                                <span className="font-bold">পাসবুক ফি: ৳0.00</span>
                            </div>
                        ) : row.next_available_passbook_code ? (
                            <div className="flex items-center justify-between rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-sky-900">
                                <span>
                                    সদস্যের পাসবই নেই — অটো-অ্যাসাইন হবে: <strong>{row.next_available_passbook_code}</strong>
                                    {row.next_available_passbook_lot ? ` (Lot: ${row.next_available_passbook_lot})` : ''}
                                </span>
                                <span className="font-bold">আলাদা নগদ ফি: ৳10.00</span>
                            </div>
                        ) : (
                            <div className="flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-rose-800">
                                <AlertTriangle className="h-4 w-4 shrink-0" />
                                <span>এই শাখায় কোনো পাসবুক স্টক নেই! পাসবুক ছাড়া ঋণ বিতরণ সম্ভব নয় — হেড অফিস থেকে স্টক সংগ্রহ করুন।</span>
                            </div>
                        )
                    )}

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label className="mb-1 block font-bold text-slate-700">বিতরণের তারিখ *</label>
                            <input type="date" required value={disbDate} onChange={(e) => setDisbDate(e.target.value)} className="w-full rounded-xl border border-slate-200 px-3 py-2" />
                        </div>
                        <div>
                            <label className="mb-1 block font-bold text-slate-700">বিতরণকৃত পরিমাণ (৳) *</label>
                            <input type="number" step="0.01" required value={disbAmount} onChange={(e) => setDisbAmount(e.target.value)} className="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold" />
                        </div>
                        <div>
                            <label className="mb-1 block font-bold text-slate-700">পেমেন্ট মাধ্যম *</label>
                            <select value={paymentMode} onChange={(e) => setPaymentMode(e.target.value as 'cash' | 'bank' | 'cheque')} className="w-full rounded-xl border border-slate-200 px-3 py-2">
                                <option value="cash">Cash in Hand (নগদ)</option>
                                <option value="bank">Bank Transfer (ব্যাংক)</option>
                                <option value="cheque">Cheque (চেক)</option>
                            </select>
                        </div>
                    </div>

                    {paymentMode !== 'cash' && (
                        <div className="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block font-bold text-slate-700">শাখা ব্যাংক অ্যাকাউন্ট</label>
                                <select value={bankAccountId} onChange={(e) => setBankAccountId(e.target.value)} className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2">
                                    <option value="">ডিফল্ট ব্যাংক লেজার</option>
                                    {bankAccounts.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.bank_name} — {b.account_number}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label className="mb-1 block font-bold text-slate-700">চেক / ব্যাংক রেফারেন্স নং</label>
                                <input type="text" value={bankRef} onChange={(e) => setBankRef(e.target.value)} placeholder="CHQ-12345 / Ref" className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2" />
                            </div>
                        </div>
                    )}

                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div>
                            <label className="mb-1 block font-bold text-slate-700">প্রথম কিস্তির তারিখ *</label>
                            <input type="date" required value={firstDueDate} onChange={(e) => setFirstDueDate(e.target.value)} className="w-full rounded-xl border border-slate-200 px-2.5 py-2" />
                        </div>
                        <div>
                            <label className="mb-1 block font-bold text-slate-700">কিস্তির সংখ্যা</label>
                            <input type="number" min={1} value={installmentCount} onChange={(e) => setInstallmentCount(e.target.value)} className="w-full rounded-xl border border-slate-200 px-2.5 py-2" />
                        </div>
                        <div>
                            <label className="mb-1 block font-bold text-slate-700">সার্ভিস চার্জ (%)</label>
                            <input type="number" step="0.01" value={annualRate} onChange={(e) => setAnnualRate(e.target.value)} className="w-full rounded-xl border border-slate-200 px-2.5 py-2" />
                        </div>
                        <div>
                            <label className="mb-1 block font-bold text-slate-700">পদ্ধতি</label>
                            <select value={pricingMethod} onChange={(e) => setPricingMethod(e.target.value as 'flat' | 'declining')} className="w-full rounded-xl border border-slate-200 px-2.5 py-2">
                                <option value="flat">Flat</option>
                                <option value="declining">Declining</option>
                            </select>
                        </div>
                    </div>

                    <div className="rounded-xl border border-slate-200 p-3">
                        <div className="mb-2 font-bold text-slate-800">বিতরণ-কালীন কর্তন / ফি (অটো-জার্নালে ক্রেডিট হবে)</div>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div>
                                <label className="mb-1 block text-[11px] text-slate-600">ফর্ম ফি (৳)</label>
                                <input type="number" min={0} step="0.01" value={formFee} onChange={(e) => setFormFee(e.target.value)} className="w-full rounded-lg border border-slate-200 px-2.5 py-1.5" />
                            </div>
                            <div>
                                <label className="mb-1 block text-[11px] text-slate-600">পাসবুক ফি (৳)</label>
                                <input
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    value={passbookFee}
                                    readOnly={row.branch_accounting_enabled}
                                    onChange={(e) => setPassbookFee(e.target.value)}
                                    className={`w-full rounded-lg border border-slate-200 px-2.5 py-1.5 ${row.branch_accounting_enabled ? 'bg-slate-50 font-bold text-slate-700' : ''}`}
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-[11px] text-slate-600">ঝুঁকি তহবিল (৳)</label>
                                <input type="number" min={0} step="0.01" value={riskFund} onChange={(e) => setRiskFund(e.target.value)} className="w-full rounded-lg border border-slate-200 px-2.5 py-1.5" />
                            </div>
                            <div>
                                <label className="mb-1 block text-[11px] text-slate-600">বাধ্যতামূলক সঞ্চয় (৳)</label>
                                <input type="number" min={0} step="0.01" value={mandatorySavings} onChange={(e) => setMandatorySavings(e.target.value)} className="w-full rounded-lg border border-slate-200 px-2.5 py-1.5" />
                            </div>
                        </div>
                    </div>

                    <div>
                        <label className="mb-1 block font-bold text-slate-700">নোট / ভাউচার বর্ণনা (Narration)</label>
                        <input type="text" value={narration} onChange={(e) => setNarration(e.target.value)} className="w-full rounded-xl border border-slate-200 px-3 py-2" />
                    </div>

                    <div className="rounded-xl border border-brand/25 bg-brand-softer/60 p-3 text-[11px]">
                        <div className="mb-1 font-extrabold text-brand-dark">অটো-অ্যাকাউন্টিং জার্নাল প্রিভিউ:</div>
                        <div className="flex justify-between">
                            <span>Dr. Loan Portfolio (Principal)</span>
                            <span className="font-bold">{fmtMoney(Number(disbAmount) || 0)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Cr. {paymentMode === 'cash' ? 'Cash in Hand' : 'Bank Account'} (নিট প্রদান)</span>
                            <span className="font-bold">{fmtMoney(netDisbursed)}</span>
                        </div>
                        {totalDeductions > 0 && (
                            <div className="flex justify-between text-slate-600">
                                <span>Cr. Fee / Risk Fund / Savings Liability</span>
                                <span className="font-bold">{fmtMoney(totalDeductions)}</span>
                            </div>
                        )}
                        {needsAutoPassbook && row.next_available_passbook_code && (
                            <div className="mt-1 flex justify-between border-t border-brand/15 pt-1 text-sky-800">
                                <span>আলাদা পাসবুক ফি জার্নাল (Dr Cash in Hand / Cr 4020)</span>
                                <span className="font-bold">৳10.00</span>
                            </div>
                        )}
                    </div>

                    <div className="flex justify-end gap-2 pt-2">
                        <button type="button" onClick={onClose} className="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600">
                            বন্ধ করুন
                        </button>
                        <button type="submit" disabled={submitting || missingPassbookStock} className="rounded-xl bg-brand px-5 py-2 font-bold text-white hover:bg-brand-dark disabled:opacity-50">
                            {submitting ? 'প্রসেস হচ্ছে...' : 'Confirm Disburse & Post GL'}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}

export function DeferModal({ row, onClose }: { row: DisbursementRow; onClose: () => void }) {
    const [plannedDate, setPlannedDate] = useState(row.planned_disbursement_date || '');
    const [awaitingNote, setAwaitingNote] = useState(row.awaiting_note || '');
    const [submitting, setSubmitting] = useState(false);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setSubmitting(true);
        router.patch(
            `/loan-disbursements/${row.id}/defer`,
            { planned_disbursement_date: plannedDate || null, awaiting_note: awaitingNote || null },
            { preserveScroll: true, onSuccess: () => onClose(), onFinish: () => setSubmitting(false) },
        );
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
            <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
                <div className="mb-3 flex items-center justify-between">
                    <h3 className="text-sm font-extrabold text-slate-900">পরে নিবে (Awaiting Takeup)</h3>
                    <button type="button" onClick={onClose} className="text-slate-400 hover:text-slate-600">
                        <X className="h-4 w-4" />
                    </button>
                </div>
                <form onSubmit={submit} className="space-y-3 text-xs">
                    <div>
                        <label className="mb-1 block font-bold text-slate-700">সম্ভাব্য বিতরণের তারিখ</label>
                        <input type="date" value={plannedDate} onChange={(e) => setPlannedDate(e.target.value)} className="w-full rounded-xl border border-slate-200 px-3 py-2" />
                    </div>
                    <div>
                        <label className="mb-1 block font-bold text-slate-700">কারণ / নোট</label>
                        <textarea rows={3} value={awaitingNote} onChange={(e) => setAwaitingNote(e.target.value)} placeholder="সদস্য কেন পরে নিবেন তা লিখুন..." className="w-full rounded-xl border border-slate-200 px-3 py-2" />
                    </div>
                    <div className="flex justify-end gap-2">
                        <button type="button" onClick={onClose} className="rounded-xl border border-slate-200 px-3 py-1.5 font-bold text-slate-600">
                            বাতিল
                        </button>
                        <button type="submit" disabled={submitting} className="rounded-xl bg-amber-600 px-4 py-1.5 font-bold text-white hover:bg-amber-700">
                            সংরক্ষণ করুন
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}

export function CancelRequestModal({ row, onClose }: { row: DisbursementRow; onClose: () => void }) {
    const [cancelReason, setCancelReason] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        setSubmitting(true);
        router.patch(
            `/member/loan-applications/${row.id}/request-cancellation`,
            { cancellation_reason: cancelReason },
            { preserveScroll: true, onSuccess: () => onClose(), onFinish: () => setSubmitting(false) },
        );
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
            <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
                <div className="mb-3 flex items-center justify-between">
                    <h3 className="flex items-center gap-1.5 text-sm font-extrabold text-rose-700">
                        <XCircle className="h-4 w-4" /> ঋণ বাতিলের আবেদন
                    </h3>
                    <button type="button" onClick={onClose} className="text-slate-400 hover:text-slate-600">
                        <X className="h-4 w-4" />
                    </button>
                </div>
                <form onSubmit={submit} className="space-y-3 text-xs">
                    <div>
                        <label className="mb-1 block font-bold text-slate-700">বাতিলের কারণ *</label>
                        <textarea rows={3} required value={cancelReason} onChange={(e) => setCancelReason(e.target.value)} placeholder="কেন ঋণটি বাতিল করতে চান..." className="w-full rounded-xl border border-slate-200 px-3 py-2" />
                    </div>
                    <div className="flex justify-end gap-2">
                        <button type="button" onClick={onClose} className="rounded-xl border border-slate-200 px-3 py-1.5 font-bold text-slate-600">
                            বন্ধ করুন
                        </button>
                        <button type="submit" disabled={submitting} className="rounded-xl bg-rose-600 px-4 py-1.5 font-bold text-white hover:bg-rose-700">
                            বাতিল আবেদন পাঠান
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
