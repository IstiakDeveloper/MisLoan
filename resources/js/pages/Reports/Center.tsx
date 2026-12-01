import AdminLayout from '@/layouts/admin-layout';
import { Head, router } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronRight,
    Download,
    FileSpreadsheet,
    FileText,
    Printer,
    Search,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

type Option = { id: string | number; label: string; area_id?: number };
type Catalog = Record<string, [string, string, string, string[]]>;
type Params = Record<string, string>;
type Props = {
    catalog: Catalog;
    branches: { id: number; code: string; name: string }[];
    branchId: number;
    reportType: string;
    options: Record<string, Option[]>;
    account: Option | null;
    filters: Record<string, string | number | null>;
    token: string | null;
    businessDate: string;
    cso?: boolean;
    selfOnly?: boolean;
    canSeeCso?: boolean;
    note?: string;
};

const endpoint = '/report-center';
const inputStyle =
    'mt-1.5 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900';
const labels: Record<string, string> = {
    staff: 'CSO কর্মকর্তা',
    area: 'এরিয়া',
    branch: 'শাখা',
    family: 'আবেদনের ধরন',
    outcome: 'ভেরিফিকেশনের ফল',
    samity: 'সমিতি',
    officer: 'দায়িত্বপ্রাপ্ত কর্মী',
    product: 'পণ্য',
    cash: 'ক্যাশ হিসাব',
    age: 'বকেয়ার বয়স',
    view: 'বিন্যাস',
    mode: 'পরিশোধের মাধ্যম',
    kind: 'লেনদেনের ধরন',
    detail: 'বিবরণ',
    unpaid: 'কিস্তি',
};
const choices: Record<string, [string, string][]> = {
    age: [
        ['0-30', '০–৩০ দিন'],
        ['31-60', '৩১–৬০ দিন'],
        ['61-90', '৬১–৯০ দিন'],
        ['91-', '৯১ দিন বা বেশি'],
    ],
    view: [
        ['member', 'সদস্যভিত্তিক'],
        ['samity', 'সমিতিভিত্তিক'],
        ['branch', 'শাখাভিত্তিক'],
    ],
    mode: ['cash', 'bank', 'cheque', 'journal', 'adjustment'].map((v) => [
        v,
        v,
    ]),
    kind: [
        'disbursement',
        'collection',
        'rebate',
        'deposit',
        'withdrawal',
        'profit',
        'reversal',
    ].map((v) => [v, v]),
    detail: [
        ['0', 'সারাংশ'],
        ['1', 'লেনদেনভিত্তিক বিস্তারিত'],
    ],
    unpaid: [
        ['0', 'সব কিস্তি'],
        ['1', 'শুধু অপরিশোধিত'],
    ],
};

function AccountField({
    family,
    branch,
    product,
    initial,
    value,
    onChange,
}: {
    family: string;
    branch: number;
    product: string;
    initial: Option | null;
    value: string;
    onChange: (v: string) => void;
}) {
    const [search, setSearch] = useState('');
    const [items, setItems] = useState<Option[]>(initial ? [initial] : []);
    const [error, setError] = useState(false);
    useEffect(() => {
        const controller = new AbortController();
        const timer = setTimeout(async () => {
            try {
                const params = new URLSearchParams({
                    family,
                    branch_id: String(branch),
                    q: search,
                });
                if (product) params.set('product_id', product.split('-')[1]);
                const result = await fetch(endpoint + '/accounts?' + params, {
                    signal: controller.signal,
                    headers: { Accept: 'application/json' },
                });
                if (!result.ok) throw new Error();
                const found: Option[] = await result.json();
                if (
                    initial &&
                    !search &&
                    !product &&
                    !found.some((o) => o.id === initial.id)
                )
                    found.unshift(initial);
                setItems(found);
                setError(false);
            } catch {
                if (!controller.signal.aborted) setError(true);
            }
        }, 200);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [search, family, branch, product, initial]);
    return (
        <>
            <label>
                সদস্য বা হিসাব খুঁজুন
                <input
                    className={inputStyle}
                    type="search"
                    value={search}
                    placeholder="নাম, সদস্য কোড বা হিসাব নম্বর"
                    onChange={(e) => {
                        setSearch(e.target.value);
                        onChange('');
                    }}
                />
            </label>
            <label>
                সদস্য ও হিসাব
                <select
                    className={inputStyle}
                    required
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                >
                    <option value="">হিসাব নির্বাচন করুন</option>
                    {items.map((o) => (
                        <option key={o.id} value={o.id}>
                            {o.label}
                        </option>
                    ))}
                </select>
            </label>
            {error && (
                <span role="alert">হিসাবের তালিকা লোড হয়নি। আবার খুঁজুন।</span>
            )}
        </>
    );
}

function Workspace({
    catalog,
    branches,
    branchId,
    reportType,
    options,
    account,
    filters,
    token,
    businessDate,
    cso = false,
    selfOnly = false,
    canSeeCso = false,
    note,
}: Props) {
    const reportPath = cso ? endpoint + '/cso' : endpoint;
    const [search, setSearch] = useState('');
    const [fields, setFields] = useState<Params>(() =>
        Object.fromEntries(
            Object.entries(filters)
                .filter(([k, v]) => k !== 'run' && v != null)
                .map(([k, v]) => [k, String(v)]),
        ),
    );
    const [changed, setChanged] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [loaded, setLoaded] = useState(false);
    const preview = useRef<HTMLIFrameElement>(null);
    const [english, title, , active] = catalog[reportType];
    const visible = Object.entries(catalog).filter(([, item]) =>
        item
            .slice(0, 3)
            .join(' ')
            .toLowerCase()
            .includes(search.trim().toLowerCase()),
    );
    const groups = [...new Set(visible.map(([, item]) => item[2]))];
    const change = (key: string, v: string) => {
        setFields((prev) => ({
            ...prev,
            ...(key === 'area' ? { branch: '' } : {}),
            ...(key === 'product' && active.includes('account')
                ? { account: '' }
                : {}),
            [key]: v,
        }));
        setChanged(true);
    };
    const visit = (params: Params) => {
        setBusy(true);
        setError('');
        router.get(
            reportPath,
            Object.fromEntries(
                Object.entries(params).filter(([, v]) => v !== ''),
            ),
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => setError(Object.values(errors).join(' ')),
                onFinish: () => setBusy(false),
            },
        );
    };
    const open = (type: string, branch = branchId) =>
        visit({ report: type, branch_id: String(branch) });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        visit({
            ...fields,
            date: fields.date || businessDate,
            report: reportType,
            branch_id: String(branchId),
            run: '1',
        });
    };
    const drill = (type: string, extras: Params) => {
        const params = Object.fromEntries(
            Object.entries(fields).filter(
                ([key]) => catalog[type][3].includes(key) || key === 'date',
            ),
        );
        if (type === 'daily-savings' && !params.product?.startsWith('savings-'))
            delete params.product;
        visit({
            ...params,
            ...extras,
            report: type,
            branch_id: String(branchId),
            run: '1',
        });
    };
    const out = reportPath + '/' + token + '/';
    const canExport = token && !changed && !busy;
    return (
        <AdminLayout>
            <Head title={cso ? 'CSO Reports' : 'Report Center'} />
            <main className="mx-auto max-w-[1550px] space-y-5 p-4 text-slate-900 md:p-7">
                <header>
                    <h1 className="text-3xl font-semibold tracking-tight">
                        {cso
                            ? 'রিপোর্ট সেন্টার / CSO Reports'
                            : 'রিপোর্ট সেন্টার'}
                    </h1>
                </header>
                <div className="grid items-start gap-5 xl:grid-cols-[17rem_minmax(0,1fr)]">
                    <aside className="rounded-xl border border-slate-200 bg-white p-4">
                        <label className="relative block">
                            <Search
                                size={16}
                                className="absolute top-3 left-3 text-slate-500"
                            />
                            <input
                                type="search"
                                aria-label="রিপোর্ট খুঁজুন"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="রিপোর্ট খুঁজুন"
                                className="w-full rounded-md border px-3 py-2 pl-9 text-sm"
                            />
                        </label>
                        {groups.map((group) => (
                            <section key={group} className="mt-5">
                                <h2 className="mb-1 px-2 text-xs font-semibold text-slate-500">
                                    {group}
                                </h2>
                                {visible
                                    .filter(([, item]) => item[2] === group)
                                    .map(([key, item]) => (
                                        <button
                                            type="button"
                                            key={key}
                                            disabled={busy}
                                            aria-current={
                                                key === reportType
                                                    ? 'page'
                                                    : undefined
                                            }
                                            className={
                                                'flex w-full items-center justify-between rounded-md px-2 py-2 text-left text-sm ' +
                                                (key === reportType
                                                    ? 'bg-teal-50 font-semibold text-teal-800'
                                                    : 'hover:bg-slate-50')
                                            }
                                            onClick={() => open(key)}
                                        >
                                            {item[1]}
                                            {key === reportType && (
                                                <ChevronRight size={14} />
                                            )}
                                        </button>
                                    ))}
                            </section>
                        ))}
                        {!groups.length && (
                            <p className="mt-4 text-sm">
                                কোনো রিপোর্ট পাওয়া যায়নি।
                            </p>
                        )}
                        {canSeeCso && (
                            <a
                                className="mt-5 block border-t px-2 pt-4 font-semibold text-teal-800"
                                href="/report-center/cso"
                            >
                                CSO Reports
                            </a>
                        )}
                    </aside>
                    <section className="min-w-0 space-y-4">
                        <div className="rounded-xl border border-slate-200 bg-white p-5">
                            <h2 className="text-xl font-semibold">{title}</h2>
                            <p className="mt-0.5 text-sm text-slate-500">
                                {english}
                            </p>
                            <form className="mt-5 space-y-4" onSubmit={submit}>
                                <fieldset
                                    disabled={busy}
                                    className="grid gap-4 text-sm font-medium sm:grid-cols-2 lg:grid-cols-3"
                                >
                                    {!cso && (
                                        <label>
                                            শাখা
                                            <select
                                                className={inputStyle}
                                                value={branchId}
                                                disabled={branches.length === 1}
                                                onChange={(e) =>
                                                    open(
                                                        reportType,
                                                        Number(e.target.value),
                                                    )
                                                }
                                            >
                                                {branches.map((b) => (
                                                    <option
                                                        key={b.id}
                                                        value={b.id}
                                                    >
                                                        {b.code} {b.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    )}
                                    {active.includes('from') && (
                                        <label>
                                            শুরুর তারিখ
                                            <input
                                                type="date"
                                                required
                                                className={inputStyle}
                                                value={fields.from || ''}
                                                max={fields.date}
                                                onChange={(e) =>
                                                    change(
                                                        'from',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    )}
                                    <label>
                                        {active.includes('from')
                                            ? 'শেষ তারিখ'
                                            : reportType === 'weekly'
                                              ? 'সপ্তাহের শুরুর তারিখ'
                                              : 'হিসাবের তারিখ'}
                                        <input
                                            type="date"
                                            required
                                            className={inputStyle}
                                            value={fields.date || businessDate}
                                            min={fields.from}
                                            onChange={(e) =>
                                                change('date', e.target.value)
                                            }
                                        />
                                    </label>
                                    {active.includes('account') && (
                                        <AccountField
                                            family={
                                                reportType === 'savings-ledger'
                                                    ? 'savings'
                                                    : 'loan'
                                            }
                                            branch={branchId}
                                            product={fields.product || ''}
                                            initial={account}
                                            value={fields.account || ''}
                                            onChange={(v) =>
                                                change('account', v)
                                            }
                                        />
                                    )}
                                    {active
                                        .filter(
                                            (k) =>
                                                k !== 'from' && k !== 'account',
                                        )
                                        .map((k) => {
                                            const list = options[k]
                                                ? options[k]
                                                      .filter(
                                                          (o) =>
                                                              k !== 'branch' ||
                                                              !fields.area ||
                                                              String(
                                                                  o.area_id,
                                                              ) === fields.area,
                                                      )
                                                      .map((o) => [
                                                          String(o.id),
                                                          o.label,
                                                      ])
                                                : choices[k].filter(
                                                      ([v]) =>
                                                          !(
                                                              k === 'view' &&
                                                              v === 'branch' &&
                                                              reportType ===
                                                                  'recovery'
                                                          ) &&
                                                          !(
                                                              k === 'kind' &&
                                                              reportType ===
                                                                  'daily-savings' &&
                                                              ![
                                                                  'deposit',
                                                                  'withdrawal',
                                                                  'profit',
                                                                  'reversal',
                                                              ].includes(v)
                                                          ),
                                                  );
                                            const defaultValue =
                                                k === 'view'
                                                    ? 'member'
                                                    : [
                                                            'detail',
                                                            'unpaid',
                                                        ].includes(k)
                                                      ? '0'
                                                      : '';
                                            return (
                                                <label key={k}>
                                                    {labels[k]}
                                                    <select
                                                        className={inputStyle}
                                                        disabled={
                                                            selfOnly &&
                                                            k === 'staff'
                                                        }
                                                        value={
                                                            fields[k] ||
                                                            defaultValue
                                                        }
                                                        onChange={(e) =>
                                                            change(
                                                                k,
                                                                e.target.value,
                                                            )
                                                        }
                                                    >
                                                        {!defaultValue && (
                                                            <option value="">
                                                                সব
                                                            </option>
                                                        )}
                                                        {list.map(
                                                            ([v, label]) => (
                                                                <option
                                                                    key={v}
                                                                    value={v}
                                                                >
                                                                    {label}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                </label>
                                            );
                                        })}
                                </fieldset>
                                <button
                                    disabled={busy}
                                    className="rounded-md bg-teal-800 px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
                                >
                                    {busy ? 'অপেক্ষা করুন…' : 'রিপোর্ট দেখুন'}
                                </button>
                                {error && (
                                    <p role="alert" className="text-red-700">
                                        {error}
                                    </p>
                                )}
                            </form>
                        </div>
                        {note && (
                            <p className="text-sm leading-relaxed text-slate-600">
                                {note}
                            </p>
                        )}
                        {token && !changed ? (
                            <div className="overflow-hidden rounded-xl border bg-white">
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3">
                                    <h3 className="font-semibold">প্রিভিউ</h3>
                                    {canExport && (
                                        <div className="flex items-center gap-4 text-sm font-medium text-teal-800">
                                            <a
                                                className="inline-flex items-center gap-1"
                                                href={out + 'pdf'}
                                                download
                                            >
                                                <FileText size={16} />
                                                PDF
                                            </a>
                                            <button
                                                disabled={!loaded}
                                                onClick={() => {
                                                    preview.current?.contentWindow?.focus();
                                                    preview.current?.contentWindow?.print();
                                                }}
                                                className="inline-flex items-center gap-1"
                                            >
                                                <Printer size={16} />
                                                Print
                                            </button>
                                            <a
                                                className="inline-flex items-center gap-1"
                                                href={out + 'excel'}
                                                download
                                            >
                                                <Download size={16} />
                                                Excel
                                            </a>
                                        </div>
                                    )}
                                </div>
                                {cso &&
                                    ['performance', 'area-outcomes'].includes(
                                        reportType,
                                    ) && (
                                        <div className="flex flex-wrap gap-5 border-b px-4 py-2 text-sm text-teal-800">
                                            <button
                                                onClick={() =>
                                                    drill('register', {})
                                                }
                                            >
                                                সব পর্যালোচিত আবেদন
                                            </button>
                                            <button
                                                onClick={() =>
                                                    drill('register', {
                                                        outcome: 'sent',
                                                    })
                                                }
                                            >
                                                ভেরিফিকেশনে পাঠানো
                                            </button>
                                            <button
                                                onClick={() =>
                                                    drill('register', {
                                                        outcome: 'Rejected',
                                                    })
                                                }
                                            >
                                                প্রত্যাখ্যাত কেস
                                            </button>
                                        </div>
                                    )}
                                {reportType === 'transactions' && (
                                    <div className="flex flex-wrap gap-5 border-b px-4 py-2 text-sm text-teal-800">
                                        <button
                                            onClick={() =>
                                                drill('transactions', {
                                                    detail: '1',
                                                })
                                            }
                                        >
                                            লেনদেনের বিস্তারিত
                                        </button>
                                        <button
                                            onClick={() =>
                                                drill('daily-savings', {
                                                    kind: 'deposit',
                                                })
                                            }
                                        >
                                            সঞ্চয় জমার বিস্তারিত
                                        </button>
                                    </div>
                                )}
                                <iframe
                                    ref={preview}
                                    title={english}
                                    src={out + 'preview'}
                                    onLoad={() => setLoaded(true)}
                                    className="h-[72vh] min-h-96 w-full bg-white"
                                />
                            </div>
                        ) : (
                            <div className="flex items-center gap-3 rounded-xl border border-dashed bg-white p-6 text-sm text-slate-600">
                                {changed ? (
                                    <CalendarDays size={19} />
                                ) : (
                                    <FileSpreadsheet size={19} />
                                )}
                                {changed
                                    ? 'নির্বাচিত ফিল্টারের হিসাব দেখতে আবার রিপোর্ট দেখুন চাপুন।'
                                    : 'শাখা ও তারিখ নির্বাচন করে রিপোর্ট দেখুন।'}
                            </div>
                        )}
                    </section>
                </div>
            </main>
        </AdminLayout>
    );
}

export default function Center(props: Props) {
    return (
        <Workspace
            key={[
                props.branchId,
                props.reportType,
                props.token,
                props.account?.id,
            ].join('-')}
            {...props}
        />
    );
}
