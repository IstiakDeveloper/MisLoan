<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Branch;
use App\Models\MemberAdmission;
use App\Models\Samity;
use App\Models\Setting;
use App\Models\Zone;
use App\Services\AppRegistrationService;
use App\Services\MemberCodeService;
use App\Services\Reports\AppRegistrationTable;
use App\Services\Reports\ReportExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppRegistrationController extends Controller
{
    public function __construct(
        protected AppRegistrationService $registrationService
    ) {}

    /**
     * One-click toggle switch from Member Admissions list
     */
    public function toggle(Request $request, MemberAdmission $memberAdmission): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $result = $this->registrationService->toggleAdmissionRegistration(
            $memberAdmission,
            $user,
            $request->has('force_state') ? $request->boolean('force_state') : null
        );

        if (! $result['ok']) {
            if ($request->wantsJson()) {
                return response()->json($result, 403);
            }

            return back()->with('error', $result['message']);
        }

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Single entry store
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'samity_id' => 'nullable|exists:samities,id',
            'member_code' => 'required|string|max:50',
            'member_name' => 'required|string|max:191',
            'phone_number' => 'nullable|string|max:30',
            'remarks' => 'nullable|string|max:255',
        ]);

        $result = $this->registrationService->registerSingle($validated, $user);

        if (! $result['ok']) {
            if ($request->wantsJson()) {
                return response()->json($result, 403);
            }

            return back()->with('error', $result['message']);
        }

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Get all branches available for selection in modal
     */
    public function getBranches(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->has_all_access || $user->isSuperAdmin() || $user->isHeadOffice()) {
            $branches = Branch::where('is_active', true)->orderBy('code')->get(['id', 'name', 'code', 'area_id']);
        } else {
            $branches = $user->getAccessibleBranches();
            if ($branches->isEmpty()) {
                $branches = Branch::where('is_active', true)->orderBy('code')->get(['id', 'name', 'code', 'area_id']);
            } else {
                $branches = $branches->sortBy('code')->values();
            }
        }

        return response()->json($branches);
    }

    /**
     * Get samities for the selected branch
     */
    public function getSamitiesByBranch(Request $request): JsonResponse
    {
        $branchId = (int) $request->input('branch_id');
        if (! $branchId) {
            return response()->json([]);
        }

        $samities = Samity::where('branch_id', $branchId)
            ->where('is_active', true)
            ->orderBy('samity_name')
            ->get(['id', 'samity_code', 'samity_name', 'samity_name_bn', 'branch_id']);

        return response()->json($samities);
    }

    /**
     * Quick lookup of member admission by code & branch for auto-filling
     */
    public function lookupMember(Request $request): JsonResponse
    {
        $branchId = (int) $request->input('branch_id');
        $code = trim((string) $request->input('member_code'));

        if (! $branchId || $code === '') {
            return response()->json(['found' => false]);
        }

        $branch = Branch::find($branchId);
        $clean = MemberCodeService::toEnglishDigits($code);
        $digitsOnly = preg_replace('/\D/', '', $clean);
        $branchPrefix = MemberCodeService::formatBranchCode($branch?->code ?? $branchId);

        if ($digitsOnly !== '' && strlen($digitsOnly) <= 6) {
            $formattedCode = MemberCodeService::formatFullCode($branchPrefix, $digitsOnly);
        } else {
            $formattedCode = $clean;
        }

        $admission = MemberAdmission::where('branch_id', $branchId)
            ->where(function ($q) use ($formattedCode, $digitsOnly) {
                $q->where('application_no', $formattedCode);
                if ($digitsOnly !== '' && strlen($digitsOnly) <= 6) {
                    $padded = str_pad($digitsOnly, 6, '0', STR_PAD_LEFT);
                    $q->orWhere('application_no', 'like', "%{$padded}");
                }
            })
            ->first();

        if ($admission) {
            return response()->json([
                'found' => true,
                'member_code' => $admission->application_no,
                'member_name' => $admission->applicant_name_bn ?: $admission->applicant_name_en,
                'phone_number' => $admission->mobile_number,
                'samity_id' => $admission->samity_id,
                'is_app_registered' => (bool) $admission->is_app_registered,
            ]);
        }

        return response()->json(['found' => false]);
    }

    /**
     * Bulk Excel Upload
     */
    public function bulkUpload(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $file = $request->file('file');
        $result = $this->registrationService->importExcel(
            $file->getRealPath(),
            $request->filled('branch_id') ? (int) $request->branch_id : null,
            $user
        );

        if (! $result['ok']) {
            if ($request->wantsJson()) {
                return response()->json($result, 403);
            }

            return back()->with('error', $result['message']);
        }

        if ($request->wantsJson()) {
            return response()->json($result);
        }

        if ($result['ok']) {
            return back()->with('success', $result['message']);
        }

        return back()->with('error', $result['message']);
    }

    /**
     * Download sample Excel template
     */
    public function downloadTemplate(): StreamedResponse
    {
        return $this->registrationService->generateSampleExcelTemplate();
    }

    private const SOURCE_LABELS = [
        'admission_switch' => 'ভর্তি সুইচ',
        'single_entry' => 'একক এন্ট্রি',
        'bulk_excel' => 'এক্সেল বাল্ক',
    ];

    private const SORT_LABELS = [
        'branch_code' => 'শাখা কোড',
        'zone' => 'জোনের নাম → এরিয়ার নাম → শাখা কোড',
        'area' => 'এরিয়ার নাম → শাখা কোড',
    ];

    public function report(Request $request): Response
    {
        $filters = $this->reportFilters($request);
        [$report, $options] = $this->prepareReport($request, $filters);
        $token = (string) Str::uuid();
        Cache::put($this->snapshotKey($request, $token), $report, now()->addMinutes(30));

        return Inertia::render('Reports/AppRegistrationReport', $options + [
            'sources' => self::SOURCE_LABELS, 'sortOptions' => self::SORT_LABELS, 'filters' => $filters, 'token' => $token,
            'count' => $report['registered_count'], 'pages' => max(1, (int) ceil($report['registered_count'] / $report['per_page'])),
            'page' => $request->integer('page', 1),
        ]);
    }

    private function prepareReport(Request $request, array $filters): array
    {
        $user = $request->user();
        $branches = $user->getAccessibleBranches()->where('is_active', true)->sortBy('code')->values()->map->only(['id', 'name', 'code', 'area_id']);
        $areas = Area::whereIn('id', $branches->pluck('area_id'))->orderBy('name')->get(['id', 'name', 'zone_id']);
        $zones = Zone::whereIn('id', $areas->pluck('zone_id'))->orderBy('name')->get(['id', 'name']);
        $samities = Samity::whereIn('branch_id', $branches->pluck('id'))->orderBy('samity_name')
            ->get(['id', 'branch_id', 'samity_name', 'samity_code']);
        $report = DB::transaction(fn () => $this->registrationDocument($request, $filters, $branches->pluck('id')->all()));
        $metadata = ['View' => $filters['tab'] === 'ledger' ? 'Member ledger' : 'Branch summary', 'Sort order' => self::SORT_LABELS[$filters['sort_by']]];
        foreach (['zone_id' => ['Zone', $zones, 'name'], 'area_id' => ['Area', $areas, 'name'],
            'samity_id' => ['Samity', $samities, 'samity_name']] as $field => [$label,$options,$key]) {
            if (! empty($filters[$field])) {
                $metadata[$label] = data_get($options->firstWhere('id', $filters[$field]), $key, '—');
            }
        }
        if (! empty($filters['source'])) {
            $metadata['Registration source'] = self::SOURCE_LABELS[$filters['source']];
        }
        if (($filters['search'] ?? '') !== '') {
            $metadata['Search'] = $filters['search'];
        }
        $office = $branches->firstWhere('id', $filters['branch_id'] ?? null);
        $report['office'] = isset($filters['branch_id']) ? ($office ? trim($office['code'].' '.$office['name']) : '—') : 'All accessible branches';
        $report['metadata'] = $metadata + ['Registered members' => $report['registered_count']];
        return [$report, compact('branches', 'areas', 'zones', 'samities')];
    }

    private function reportFilters(Request $request): array
    {
        $filters = $request->validate([
            'zone_id' => 'nullable|integer|min:1', 'area_id' => 'nullable|integer|min:1', 'branch_id' => 'nullable|integer|min:1',
            'samity_id' => 'nullable|integer|min:1', 'source' => ['nullable', Rule::in(array_keys(self::SOURCE_LABELS))],
            'from_date' => 'nullable|date_format:Y-m-d', 'to_date' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from_date') ? 'after_or_equal:from_date' : null]),
            'search' => 'nullable|string|max:255', 'tab' => 'nullable|in:summary,ledger', 'per_page' => 'nullable|integer',
            'sort_by' => ['nullable', Rule::in(array_keys(self::SORT_LABELS))],
        ]);
        $filters['tab'] ??= 'summary';
        $filters['sort_by'] ??= 'branch_code';
        $limit = (int) ($filters['per_page'] ?? 25);
        $filters['per_page'] = ($limit >= 10 && $limit <= 500) ? $limit : 25;

        return $filters;
    }

    private function registrationDocument(Request $request, array $filters, array $branchIds): array
    {
        $ledger = $filters['tab'] === 'ledger';
        $records = [];
        if ($ledger) {
            $columns = ['serial' => 'No.', 'registered' => 'Registration Date & Time', 'zone_name' => 'Zone', 'area_name' => 'Area', 'branch' => 'Branch',
                'samity' => 'Samity', 'member_code' => 'Member Code', 'name' => 'Member Name', 'phone' => 'Mobile', 'source' => 'Source', 'by' => 'Entered By', 'status' => 'Status'];
            $count = 0;
            $usedBranches = [];
            foreach ($this->registrationService->ledgerReportQuery($filters, $branchIds)->lazy(500) as $item) {
                $usedBranches[$item->branch_id] = true;
                $records[] = ['serial' => ++$count, 'registered' => $item->registered_at?->timezone('Asia/Dhaka')->format('d/m/Y H:i'),
                    'zone_id' => $item->report_zone_id, 'zone_name' => $item->report_zone_name,
                    'area_id' => $item->report_area_id, 'area_name' => $item->report_area_name,
                    'branch_id' => $item->branch_id, 'branch' => trim($item->branch?->code.' '.$item->branch?->name),
                    'samity' => trim($item->samity?->samity_code.' '.$item->samity?->samity_name), 'member_code' => $item->member_code,
                    'name' => $item->member_name, 'phone' => $item->phone_number, 'source' => self::SOURCE_LABELS[$item->registration_source] ?? $item->registration_source,
                    'by' => $item->registeredByUser?->name, 'status' => $item->is_registered ? 'Active' : 'Inactive'];
            }
            $scope = array_keys($usedBranches);
        } else {
            $summary = $this->registrationService->getBranchSummaryReport($filters, $request->user());
            $columns = ['serial' => 'No.', 'zone_name' => 'Zone', 'area_name' => 'Area', 'branch' => 'Branch', 'switch_count' => 'Admission Switch',
                'single_count' => 'Single Entry', 'bulk_count' => 'Bulk Excel', 'total_registered' => 'Total Registered'];
            foreach ($summary['rows'] as $i => $row) {
                $records[] = $row + ['serial' => $i + 1, 'branch' => trim($row['branch_code'].' '.$row['branch_name'])];
            }
            $scope = array_column($summary['rows'], 'branch_id');
            $count = $summary['totals']['total_registered'];
        }
        $now = now('Asia/Dhaka');
        $from = $filters['from_date'] ?? null;
        $to = $filters['to_date'] ?? null;
        $period = $from || $to ? ($from ?: 'Beginning').' – '.($to ?: 'Present') : 'All dates';

        return AppRegistrationTable::build($columns, $records, $filters['sort_by'], $ledger) + [
            'organization' => Setting::where('key', 'organization_name')->value('value') ?: 'MOUSUMI',
            'title' => 'App Registration Report', 'office' => 'All accessible branches', 'period' => $period,
            'printed' => $now->format('d/m/Y'), 'filename' => 'app-registrations-'.$filters['tab'].'-'.$now->toDateString(),
            'scope' => $scope, 'registered_count' => $count, 'per_page' => $filters['per_page'], 'filters' => $filters,
        ];
    }

    private function snapshotKey(Request $request, string $token): string
    {
        return 'registration-report:'.$request->user()->id.':'.$token;
    }

    public function reportOutput(Request $request, string $token, string $format, ReportExport $export)
    {
        $report = Cache::get($this->snapshotKey($request, $token));
        abort_unless($report, 410, 'Report expired. Refresh the report to generate it again.');
        $activeBranchIds = $request->user()->getAccessibleBranches()->where('is_active', true)->pluck('id')->all();
        abort_if(array_diff($report['scope'], $activeBranchIds), 403);
        if ($format === 'preview' && $report['filters']['tab'] === 'ledger') {
            $size = $request->integer('per_page', $report['per_page']);
            if ($size < 10 || $size > 500) {
                $size = $report['per_page'];
            }
            $page = max(1, min($request->integer('page', 1), (int) ceil($report['registered_count'] / $size)));
            $report['rows'] = AppRegistrationTable::window($report['rows'], ($page - 1) * $size, $size);
        } elseif ($format === 'preview') {
            foreach ($report['rows'] as &$row) {
                if ($row['kind'] === 'data') {
                    $row['links']['branch'] = route('reports.app-registrations', array_merge($report['filters'], [
                        'tab' => 'ledger', 'branch_id' => $row['values']['branch_id'],
                    ]), false);
                }
            }
            unset($row);
        }

        return $export->response($report, $format);
    }

    public function exportLedgerExcel(Request $request): StreamedResponse
    {
        $filters = $this->reportFilters($request);
        $filters['tab'] = 'ledger';
        [$report] = $this->prepareReport($request, $filters);

        return app(ReportExport::class)->response($report, 'excel');
    }
}
