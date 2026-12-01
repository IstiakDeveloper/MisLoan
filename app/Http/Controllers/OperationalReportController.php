<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\LedgerAccount;
use App\Models\LoanAccount;
use App\Models\LoanProduct;
use App\Models\Role;
use App\Models\Samity;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\Setting;
use App\Models\User;
use App\Services\AccountingPeriodService;
use App\Services\Reports\OperationalReports;
use App\Services\Reports\ReportExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OperationalReportController extends Controller
{
    private function branches(Request $request)
    {
        $user = $request->user();
        $central = $user->has_all_access || $user->isSuperAdmin() || $user->isHeadOffice() || $user->isEd();
        $branches = Branch::operational()->orderedByCode();
        if (! $central) {
            abort_unless($user->branch_id && (in_array($user->role?->name, [Role::BRANCH_MANAGER, Role::BRANCH_USER, Role::FIELD_OFFICER], true) || $user->isBranchAccount()), 403);
            $branches->whereKey($user->branch_id);
        }

        return $branches->get(['id', 'code', 'name']);
    }

    private function branch(Request $request, $branches): Branch
    {
        $id = $request->integer('branch_id') ?: $request->session()->get('active_branch_id');
        $branch = $branches->firstWhere('id', $id);
        if (! $request->filled('branch_id')) {
            $branch ??= $branches->first();
        }
        abort_unless($branch, 403);

        return $branch;
    }

    public function accounts(Request $request)
    {
        $branch = $this->branch($request, $this->branches($request));
        $request->validate(['family' => 'required|in:loan,savings', 'q' => 'nullable|string|max:100', 'product_id' => 'nullable|integer|min:1']);

        return response()->json($this->accountQuery($request->input('family'), $branch->id)
            ->when($request->integer('product_id'), fn ($q, $id) => $q->where($request->input('family').'_product_id', $id))
            ->when($request->filled('q'), function ($q) use ($request) {
                $pattern = '%'.$request->input('q').'%';
                $q->where(fn ($q) => $q->where('account_no', 'like', $pattern)->orWhereHas('memberAdmission', fn ($m) => $m->where('application_no', 'like', $pattern)->orWhere('applicant_name_en', 'like', $pattern)->orWhere('applicant_name_bn', 'like', $pattern)));
            })->orderBy('account_no')->limit(40)->get()->map(fn ($a) => $this->accountOption($a)))
            ->header('Cache-Control', 'private, no-store');
    }

    private function accountQuery(string $family, int $branch)
    {
        return ($family === 'loan' ? LoanAccount::query() : SavingsAccount::query())->where('branch_id', $branch)
            ->with('memberAdmission:id,application_no,applicant_name_en,applicant_name_bn');
    }

    private function accountOption($a): array
    {
        $m = $a->memberAdmission;

        return ['id' => $a->id, 'label' => trim($a->account_no.' · '.$m?->application_no.' · '.($m?->applicant_name_en ?: $m?->applicant_name_bn))];
    }

    public function index(Request $request, OperationalReports $reports)
    {
        $branches = $this->branches($request);
        $branch = $this->branch($request, $branches);
        $branchId = $branch->id;
        $day = app(AccountingPeriodService::class)->getBranchDayState($branchId);
        $today = now('Asia/Dhaka');
        $date = $day['business_date'] ?? $day['initial_date'] ?? $today->toDateString();
        $type = $request->validate(['report' => ['nullable', Rule::in(array_keys(OperationalReports::CATALOG))]])['report'] ?? 'weekly';
        [$title,,, $fields] = OperationalReports::CATALOG[$type];
        $options = [];
        $options['samity'] = Samity::where('branch_id', $branchId)->orderBy('samity_code')->get(['id', 'samity_code', 'samity_name'])
            ->map(fn ($s) => ['id' => $s->id, 'label' => trim($s->samity_code.' '.$s->samity_name)]);
        $options['officer'] = User::where('branch_id', $branchId)->orderBy('name')->get(['id', 'name as label']);
        $options['cash'] = LedgerAccount::whereIn('id', $reports->cashAccounts($branchId))->get(['id', 'name as label']);
        $options['product'] = collect();
        foreach (['loan' => LoanProduct::class, 'savings' => SavingsProduct::class] as $family => $model) {
            if (! in_array('product', $fields, true) || (! in_array($type, ['transactions', 'balances'], true)
                && $family !== (in_array($type, ['daily-savings', 'savings-ledger'], true) ? 'savings' : 'loan'))) {
                continue;
            }
            $products = $model::orderBy('product_code')->get(['id', 'product_code', 'product_name'])
                ->map(fn ($p) => ['id' => $family.'-'.$p->id, 'label' => ucfirst($family).' · '.$p->product_code.' '.$p->product_name]);
            $options['product'] = $options['product']->concat($products);
        }
        $rules = ['date' => 'date_format:Y-m-d', 'run' => 'boolean'];
        foreach ($fields as $field) {
            $rules[$field] = match ($field) {
                'samity','cash','officer' => ['nullable', Rule::in($options[$field]->pluck('id')->all())],
                'product' => ['nullable', Rule::in($options['product']->pluck('id')->all())],
                'from' => ['date_format:Y-m-d', 'before_or_equal:date'],
                'account' => [$request->boolean('run') ? 'required' : 'nullable', 'integer', 'min:1'],
                'view' => ['nullable', Rule::in($type === 'recovery' ? ['member', 'samity'] : ['member', 'samity', 'branch'])],
                'age' => 'nullable|in:0-30,31-60,61-90,91-',
                'mode' => 'nullable|in:cash,bank,cheque,journal,adjustment',
                'kind' => ['nullable', Rule::in($type === 'daily-savings' ? ['deposit', 'withdrawal', 'profit', 'reversal'] : ['disbursement', 'collection', 'rebate', 'reversal', 'deposit', 'withdrawal', 'profit'])],
                'detail','unpaid' => 'nullable|boolean',
            };
        }
        $filters = $request->validate($rules);
        $filters['date'] ??= $date;
        if (in_array('from', $fields, true)) {
            $filters['from'] ??= substr($filters['date'], 0, 7).'-01';
        }
        $account = null;
        if (! empty($filters['account'])) {
            $a = $this->accountQuery($type === 'savings-ledger' ? 'savings' : 'loan', $branchId)->findOrFail($filters['account']);
            if ($type === 'savings-ledger' && ! empty($filters['product']) && $filters['product'] !== 'savings-'.$a->savings_product_id) {
                throw ValidationException::withMessages(['account' => 'Select an account for the chosen savings product.']);
            }
            $account = $this->accountOption($a);
        }

        $token = null;
        if ($request->boolean('run')) {
            $metadata = [];
            $labels = ['samity' => 'Samity', 'officer' => 'Officer', 'product' => 'Product', 'cash' => 'Cash account', 'view' => 'Group by', 'age' => 'Days overdue', 'mode' => 'Payment mode', 'kind' => 'Transaction', 'account' => 'Member / Account'];
            foreach ($labels as $key => $label) {
                if (! empty($filters[$key])) {
                    $metadata[$label] = $key === 'account' ? $account['label'] : (isset($options[$key]) ? $options[$key]->firstWhere('id', $filters[$key])['label'] : $filters[$key]);
                }
            }
            if (! empty($filters['unpaid'])) {
                $metadata['Installments'] = 'Unpaid only';
            }
            if (! empty($filters['detail'])) {
                $metadata['View'] = 'Transaction details';
            }
            $end = $type === 'weekly' ? CarbonImmutable::parse($filters['date'])->addDays(6)->toDateString() : $filters['date'];
            $start = $filters['from'] ?? $filters['date'];
            $period = CarbonImmutable::parse($start)->format('d/m/Y').($start !== $end ? ' – '.CarbonImmutable::parse($end)->format('d/m/Y') : '');
            $report = DB::transaction(fn () => $reports->generate($type, $branchId, $filters)) + [
                'title' => $title, 'office' => trim($branch->code.' '.$branch->name), 'metadata' => $metadata,
                'organization' => Setting::where('key', 'organization_name')->value('value') ?: 'MOUSUMI',
                'period' => $period, 'printed' => $today->format('d/m/Y'), 'branch_id' => $branchId,
                'filename' => $type.'-'.$branch->code.'-'.$end,
            ];
            $token = (string) Str::uuid();
            Cache::put($this->cacheKey($request, $token), $report, now()->addMinutes(30));
        }

        return Inertia::render('Reports/Center', [
            'canSeeCso' => $request->user()->has_all_access || $request->user()->isSuperAdmin() || $request->user()->isHeadOffice() || $request->user()->isEd(),
            'catalog' => OperationalReports::CATALOG, 'branches' => $branches, 'branchId' => $branchId, 'reportType' => $type,
            'options' => $options, 'filters' => $filters, 'account' => $account, 'token' => $token, 'businessDate' => $date,
        ]);
    }

    private function cacheKey(Request $request, string $token): string
    {
        return 'operational-report:'.$request->user()->id.':'.$token;
    }

    public function output(Request $request, string $token, string $format, ReportExport $export)
    {
        $report = Cache::get($this->cacheKey($request, $token));
        abort_unless($report, 410, 'Report preview expired. Generate the report again.');
        abort_unless($this->branches($request)->contains('id', $report['branch_id']), 403);

        return $export->response($report, $format);
    }
}
