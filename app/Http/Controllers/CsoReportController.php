<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Setting;
use App\Services\Reports\CsoReports;
use App\Services\Reports\ReportExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CsoReportController extends Controller
{
    private function scope(Request $request): ?int
    {
        $user = $request->user();
        if ($user->has_all_access || $user->isSuperAdmin() || $user->isHeadOffice() || $user->isEd()) {
            return null;
        }
        abort_unless($user->isCso(), 403);

        return (int) $user->id;
    }

    public function index(Request $request, CsoReports $reports)
    {
        $staffId = $this->scope($request);
        $today = now('Asia/Dhaka');
        $request->validate(['report' => ['nullable', Rule::in(array_keys(CsoReports::CATALOG))]]);
        $type = $request->input('report') ?: 'duty';
        $fields = CsoReports::CATALOG[$type][3];
        $options = [
            'staff' => DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.name', Role::CSO)
                ->when($staffId, fn ($q) => $q->where('u.id', $staffId))->orderBy('u.name')->get(['u.id', 'u.name as label']),
            'area' => DB::table('areas')->orderBy('name')->get(['id', 'name as label']),
            'branch' => DB::table('branches')->orderBy('code')->get(['id', 'name as label', 'area_id']),
            'family' => collect([['id' => 'admission', 'label' => 'সদস্য ভর্তি'], ['id' => 'loan', 'label' => 'ঋণ আবেদন']]),
            'outcome' => collect([
                ['id' => 'sent', 'label' => 'ভেরিফিকেশনে পাঠানো সব'], ['id' => 'Rejected', 'label' => 'পাঠানোর পর প্রত্যাখ্যাত'],
                ['id' => 'Cleared', 'label' => 'পাঠানোর পর ছাড়প্রাপ্ত'], ['id' => 'Other / pending', 'label' => 'অন্যান্য / অপেক্ষমাণ'],
                ['id' => 'Cancelled after approval', 'label' => 'অনুমোদন-পরবর্তী বাতিল'],
            ]),
        ];
        $rules = ['date' => 'nullable|date_format:Y-m-d', 'from' => 'nullable|date_format:Y-m-d', 'run' => 'boolean'];
        foreach (array_intersect(array_keys($options), $fields) as $key) {
            $rules[$key] = ['nullable', Rule::in($options[$key]->pluck('id')->all())];
        }
        $f = $request->validate($rules);
        $f['date'] ??= $today->toDateString();
        $f['from'] ??= $type === 'duty' ? $f['date'] : substr($f['date'], 0, 7).'-01';
        validator($f, ['from' => 'before_or_equal:date'])->validate();
        if (! empty($f['area']) && ! empty($f['branch'])) {
            abort_unless($options['branch']->firstWhere('id', $f['branch'])->area_id == $f['area'], 422, 'Branch is outside the selected area.');
        }
        if ($staffId) {
            $f['staff'] = $staffId;
        }
        $note = $type === 'duty'
            ? 'কাজের সংখ্যা একই দিন ও কর্মকর্তার পৃথক আবেদনের। পুরোনো স্বয়ংক্রিয় রোস্টার সংরক্ষিত না থাকলে শুধু নথিভুক্ত কাজ দেখানো হয়।'
            : CsoReports::NOTES;
        $token = null;
        if ($request->boolean('run')) {
            $meta = [];
            foreach (['staff', 'area', 'branch', 'family', 'outcome'] as $key) {
                if (! empty($f[$key])) {
                    $option = $options[$key]->firstWhere('id', $f[$key]);
                    $meta[ucfirst($key)] = data_get($option, 'label');
                }
            }
            $report = DB::transaction(fn () => $reports->generate($type, $f)) + [
                'title' => CsoReports::CATALOG[$type][0], 'office' => $meta['Branch'] ?? ($meta['Area'] ?? 'All reporting areas'),
                'metadata' => $meta, 'note' => $note, 'organization' => Setting::where('key', 'organization_name')->value('value') ?: 'MOUSUMI',
                'period' => CarbonImmutable::parse($f['from'])->format('d/m/Y').' – '.CarbonImmutable::parse($f['date'])->format('d/m/Y'),
                'printed' => $today->format('d/m/Y'), 'filename' => 'cso-'.$type.'-'.$f['from'].'-'.$f['date'], 'staff_scope' => $staffId,
            ];
            $token = (string) Str::uuid();
            Cache::put('cso-report:'.$request->user()->id.':'.$token, $report, now()->addMinutes(30));
        }

        return Inertia::render('Reports/Center', [
            'catalog' => CsoReports::CATALOG, 'branches' => [], 'branchId' => 0, 'reportType' => $type, 'options' => $options,
            'account' => null, 'filters' => $f, 'token' => $token, 'businessDate' => $today->toDateString(),
            'cso' => true, 'selfOnly' => (bool) $staffId, 'note' => $note,
        ]);
    }

    public function output(Request $request, string $token, string $format, ReportExport $export)
    {
        $scope = $this->scope($request);
        $report = Cache::get('cso-report:'.$request->user()->id.':'.$token);
        abort_unless($report, 410, 'Report preview expired. Generate the report again.');
        abort_if($scope && $report['staff_scope'] !== $scope, 403);

        return $export->response($report,$format);
    }
}
