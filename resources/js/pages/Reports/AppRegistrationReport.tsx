import AdminLayout from '@/layouts/admin-layout';
import { Head, router } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Printer } from 'lucide-react';
import { useState, type FormEvent } from 'react';

type Unit = {
    id: number;
    name: string;
    code?: string;
    area_id?: number;
    zone_id?: number;
};
type Props = {
    filters: Record<string, string | number | null>;
    sources: Record<string, string>;
    sortOptions: Record<string, string>;
    zones: Unit[];
    areas: Unit[];
    branches: Unit[];
    samities: {
        id: number;
        branch_id: number;
        samity_code: string;
        samity_name: string;
    }[];
    token: string;
    count: number;
    pages: number;
    page: number;
};

const path = '/reports/app-registrations';
const control =
    'mt-1.5 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900';
const unitLabel = (unit: Unit) =>
    [unit.code, unit.name].filter(Boolean).join(' ');

function Report({
    filters,
    sources,
    sortOptions,
    zones,
    areas,
    branches,
    samities,
    token,
    count,
    page,
}: Props) {
    const applied = Object.fromEntries(
        Object.entries(filters).map(([key, val]) => [key, String(val ?? '')]),
    );
    const [form, setForm] = useState(applied);
    const [pageSize, setPageSize] = useState(Number(filters.per_page ?? 25));
    const pages = Math.max(1, Math.ceil(count / pageSize));
    const pageSizes = [...new Set([25, 50, 100, 200, 500, pageSize])].sort((a, b) => a - b);
    const [currentPage, setCurrentPage] = useState(
        Math.min(pages, Math.max(1, page)),
    );
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const dirty = Object.keys(form).some(
        (key) => form[key] !== (applied[key] ?? ''),
    );
    const availableAreas = areas.filter(
        (a) => !form.zone_id || String(a.zone_id) === form.zone_id,
    );
    const areaIds = new Set(availableAreas.map((a) => a.id));
    const availableBranches = branches.filter((b) =>
        form.area_id
            ? String(b.area_id) === form.area_id
            : !form.zone_id || areaIds.has(b.area_id!),
    );
    const availableSamities = samities.filter(
        (s) => String(s.branch_id) === form.branch_id,
    );
    const out = path + '/' + token + '/';
    const change = (key: string, value: string) => {
        const clears: Record<string, string[]> = {
            zone_id: ['area_id', 'branch_id', 'samity_id'],
            area_id: ['branch_id', 'samity_id'],
            branch_id: ['samity_id'],
        };
        setForm((prev) => ({
            ...prev,
            ...Object.fromEntries((clears[key] ?? []).map((k) => [k, ''])),
            [key]: value,
        }));
    };
    const show = (params: Record<string, string>) => {
        setBusy(true);
        setError('');
        router.get(
            path,
            Object.fromEntries(
                Object.entries(params).filter(([, v]) => v !== ''),
            ),
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setBusy(false),
                onError: (e) => setError(Object.values(e).join(' ')),
            },
        );
    };
    const submit = (e: FormEvent) => {
        e.preventDefault();
        show({ ...form, per_page: String(pageSize) });
    };
    const select = (
        key: string,
        label: string,
        options: [string, string][],
        all?: string,
    ) => (
        <label>
            {label}
            <select
                className={control}
                value={form[key] || ''}
                onChange={(e) => change(key, e.target.value)}
            >
                {all && <option value="">{all}</option>}
                {options.map(([v, l]) => (
                    <option key={v} value={v}>
                        {l}
                    </option>
                ))}
            </select>
        </label>
    );
    const units = (arr: Unit[]): [string, string][] =>
        arr.map((u) => [String(u.id), unitLabel(u)]);
    return (
        <AdminLayout>
            <Head title="App Registration Report" />
            <main className="mx-auto max-w-[1500px] space-y-4 p-4 text-slate-900 md:p-7">
                <header>
                    <h1 className="text-3xl font-semibold tracking-tight">
                        অ্যাপ রেজিস্ট্রেশন রিপোর্ট
                    </h1>
                </header>
                <form
                    className="space-y-4 rounded-xl border border-slate-200 bg-white p-5"
                    onSubmit={submit}
                >
                    <fieldset
                        disabled={busy}
                        className="grid gap-4 text-sm font-medium sm:grid-cols-2 lg:grid-cols-4"
                    >
                        {select('tab', 'বিন্যাস', [
                            ['summary', 'শাখাভিত্তিক সারসংক্ষেপ'],
                            ['ledger', 'সদস্যভিত্তিক লেজার'],
                        ])}
                        {select('sort_by', 'সাজানোর ক্রম', Object.entries(sortOptions))}
                        {select('zone_id', 'জোন', units(zones), 'সব জোন')}
                        {select(
                            'area_id',
                            'এরিয়া',
                            units(availableAreas),
                            'সব এরিয়া',
                        )}
                        {select(
                            'branch_id',
                            'শাখা',
                            units(availableBranches),
                            'সব শাখা',
                        )}
                        {form.branch_id &&
                            select(
                                'samity_id',
                                'সমিতি',
                                availableSamities.map((s) => [
                                    String(s.id),
                                    [s.samity_code, s.samity_name]
                                        .filter(Boolean)
                                        .join(' '),
                                ]),
                                'সব সমিতি',
                            )}
                        {select(
                            'source',
                            'রেজিস্ট্রেশনের উৎস',
                            Object.entries(sources),
                            'সব উৎস',
                        )}
                        <label>
                            শুরুর তারিখ
                            <input
                                className={control}
                                type="date"
                                value={form.from_date || ''}
                                max={form.to_date || undefined}
                                onChange={(e) =>
                                    change('from_date', e.target.value)
                                }
                            />
                        </label>
                        <label>
                            শেষ তারিখ
                            <input
                                className={control}
                                type="date"
                                value={form.to_date || ''}
                                min={form.from_date || undefined}
                                onChange={(e) =>
                                    change('to_date', e.target.value)
                                }
                            />
                        </label>
                        <label>
                            সদস্য খুঁজুন
                            <input
                                className={control}
                                type="search"
                                value={form.search || ''}
                                placeholder="নাম, সদস্য কোড বা মোবাইল"
                                onChange={(e) =>
                                    change('search', e.target.value)
                                }
                            />
                        </label>
                    </fieldset>
                    <div className="flex items-center gap-4">
                        <button
                            disabled={busy}
                            className="rounded-md bg-teal-800 px-4 py-2 text-sm font-semibold text-white"
                        >
                            {busy ? 'অপেক্ষা করুন…' : 'রিপোর্ট দেখুন'}
                        </button>
                        <button
                            type="button"
                            disabled={busy}
                            className="text-sm text-slate-600"
                            onClick={() => show({ tab: form.tab })}
                        >
                            ফিল্টার রিসেট
                        </button>
                    </div>
                    {error && <p role="alert">{error}</p>}
                </form>
                {dirty || busy ? (
                    <p className="rounded-xl border bg-white p-5 text-sm text-slate-600">
                        {busy
                            ? 'রিপোর্ট তৈরি হচ্ছে…'
                            : 'নির্বাচিত ফিল্টার প্রয়োগ করতে রিপোর্ট দেখুন চাপুন।'}
                    </p>
                ) : (
                    <section className="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div className="flex flex-wrap items-center justify-between gap-4 border-b p-4">
                            <h2 className="font-semibold">
                                প্রিভিউ{' '}
                                <span className="ml-2 text-sm font-normal text-slate-600">
                                    {count.toLocaleString('bn-BD')}টি
                                    রেজিস্ট্রেশন
                                </span>
                            </h2>
                            <div className="flex items-center gap-4 text-sm font-medium text-teal-800">
                                <a
                                    className="inline-flex items-center gap-1"
                                    href={out + 'pdf'}
                                    download
                                >
                                    <FileText size={16} /> PDF
                                </a>
                                <a
                                    className="inline-flex items-center gap-1"
                                    href={out + 'print'}
                                    target="_blank"
                                    rel="noopener"
                                >
                                    <Printer size={16} /> Print
                                </a>
                                <a
                                    className="inline-flex items-center gap-1"
                                    href={out + 'excel'}
                                    download
                                >
                                    <FileSpreadsheet size={16} /> Excel
                                </a>
                            </div>
                        </div>
                        <iframe
                            title="App Registration Report"
                            src={out + 'preview?page=' + currentPage + '&per_page=' + pageSize}
                            className="h-[72vh] min-h-96 w-full bg-white"
                        />
                        {applied.tab === 'ledger' && (
                            <nav
                                aria-label="লেজারের পৃষ্ঠা"
                                className="flex flex-wrap items-center justify-end gap-4 border-t px-4 py-3 text-sm"
                            >
                                <label className="flex items-center gap-2">
                                    প্রতি পৃষ্ঠায় সদস্য
                                    <select
                                        className="rounded-md border border-slate-300 bg-white px-2 py-1"
                                        value={pageSize}
                                        onChange={(e) => {
                                            setPageSize(Number(e.target.value));
                                            setCurrentPage(1);
                                        }}
                                    >
                                        {pageSizes.map((size) => (
                                            <option key={size} value={size}>{size.toLocaleString('bn-BD')}</option>
                                        ))}
                                    </select>
                                </label>
                                <button
                                    disabled={currentPage === 1}
                                    onClick={() => setCurrentPage((p) => p - 1)}
                                    className="disabled:opacity-40"
                                >
                                    আগের পৃষ্ঠা
                                </button>
                                <span>
                                    {currentPage} / {pages}
                                </span>
                                <button
                                    disabled={currentPage === pages}
                                    onClick={() => setCurrentPage((p) => p + 1)}
                                    className="disabled:opacity-40"
                                >
                                    পরের পৃষ্ঠা
                                </button>
                            </nav>
                        )}
                    </section>
                )}
            </main>
        </AdminLayout>
    );
}

export default function AppRegistrationReport(props: Props) {
    return <Report key={props.token} {...props} />;
}
