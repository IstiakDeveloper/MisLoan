<?php

namespace App\Services\Reports;

use App\Models\Role;
use App\Services\CsoAllocationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CsoReports
{
    public const CATALOG = [
        'duty' => ['CSO Daily Area Work', 'দৈনিক এরিয়া ও কাজ', 'CSO Reports', ['from', 'staff', 'area']],
        'performance' => ['CSO Verification and Findings', 'কর্মীভিত্তিক ভেরিফিকেশন ও Findings', 'CSO Reports', ['from', 'staff', 'area', 'branch', 'family']],
        'area-outcomes' => ['Area Verification Outcomes', 'এরিয়াভিত্তিক ভেরিফিকেশনের ফল', 'CSO Reports', ['from', 'staff', 'area', 'branch', 'family']],
        'register' => ['CSO Verification Register', 'আবেদনভিত্তিক ভেরিফিকেশন রেজিস্টার', 'CSO Reports', ['from', 'staff', 'area', 'branch', 'family', 'outcome']],
    ];

    public const NOTES = 'এক CSO-র একই আবেদন এক কেস। প্রথম আপত্তি বা নথিভুক্ত ফেরতের দিনে পাঠানো ধরা হয়। অন্য কেসের তারিখ নথিভুক্ত পর্যালোচনার দিন। বাতিল % = পাঠানো কেসের মধ্যে প্রত্যাখ্যাত ÷ পাঠানো। Findings % = নিজে আপত্তি লিখেছেন এমন কেস ÷ নথিভুক্ত পর্যালোচিত কেস। ফলাফল রিপোর্ট তৈরির সময়ের।';

    /** Preserve the sender and date even when a different reviewer gives the final decision. */
    private function events(string $family, array $f, bool $onlyInPeriod): Builder
    {
        $admission = $family === 'admission';
        $table = $admission ? 'member_admissions' : 'loan_applications';
        $issueTable = $admission ? 'member_admission_issues' : 'loan_application_issues';
        $foreign = $admission ? 'member_admission_id' : 'loan_application_id';
        $issues = DB::table($issueTable.' as i')->join($table.' as a', 'a.id', '=', 'i.'.$foreign);
        $query = $this->event($issues, 'i.reported_by', 'i.created_at', 'finding', $f, $onlyInPeriod);
        $query->unionAll($this->event(DB::table($table.' as a'), 'a.reviewed_by', 'a.reviewed_at', 'review', $f, $onlyInPeriod));
        if ($admission) {
            $query->unionAll($this->event(DB::table($table.' as a'), 'a.returned_by', 'a.returned_at', 'return', $f, $onlyInPeriod));
        }

        return $query;
    }

    private function event(Builder $query, string $actor, string $timestamp, string $kind, array $f, bool $onlyInPeriod): Builder
    {
        return $query->join('users as u', 'u.id', '=', $actor)->join('roles as r', 'r.id', '=', 'u.role_id')
            ->join('branches as b', 'b.id', '=', 'a.branch_id')
            ->where('r.name', Role::CSO)->whereNotNull($timestamp)
            ->when($f['staff'] ?? null, fn ($q, $id) => $q->where('u.id', $id))
            ->when($f['area'] ?? null, fn ($q, $id) => $q->where('b.area_id', $id))
            ->when($f['branch'] ?? null, fn ($q, $id) => $q->where('b.id', $id))
            ->when($onlyInPeriod, fn ($q) => $q->where($timestamp, '>=', $f['from'])->where($timestamp, '<', $f['until']))
            ->selectRaw("a.id as case_id, u.id as staff_id, b.area_id, $timestamp as event_at, ? as event_kind", [$kind]);
    }

    private function cases(string $family, array $f): Builder
    {
        $cohort = DB::query()->fromSub($this->events($family, $f, false), 'events')
            ->groupBy('case_id', 'staff_id')
            ->selectRaw("case_id, staff_id, MIN(CASE WHEN event_kind IN ('finding','return') THEN event_at END) AS sent_at,
                MIN(CASE WHEN event_kind = 'review' THEN event_at END) AS review_at,
                SUM(CASE WHEN event_kind = 'finding' THEN 1 ELSE 0 END) AS findings");
        $table = $family === 'admission' ? 'member_admissions' : 'loan_applications';

        return DB::query()->fromSub($cohort, 'c')->join($table.' as a', 'a.id', '=', 'c.case_id')
            ->join('users as u', 'u.id', '=', 'c.staff_id')->join('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('areas as ar', 'ar.id', '=', 'b.area_id')
            ->whereRaw('COALESCE(c.sent_at,c.review_at) >= ? AND COALESCE(c.sent_at,c.review_at) < ?', [$f['from'], $f['until']])
            ->select('c.*', 'u.name as staff', 'ar.name as area', 'ar.id as area_id', 'b.name as branch', 'b.code as branch_code', 'a.application_no', 'a.status')
            ->orderByRaw('COALESCE(c.sent_at,c.review_at)')->orderBy('c.staff_id')->orderBy('c.case_id');
    }

    private function outcome(string $status): string
    {
        return match ($status) {
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled after approval',
            'approved','pending_disbursement','disbursed','repaid','awaiting_takeup','pending_cancellation' => 'Cleared',
            default => 'Other / pending',
        };
    }

    private function ratios(array $row): array
    {
        $row['rejection_rate'] = $row['sent'] ? $row['rejected'] / $row['sent'] : null;
        $row['finding_rate'] = $row['checked'] ? $row['with_finding'] / $row['checked'] : null;

        return $row;
    }

    public function generate(string $type, array $f): array
    {
        $f['until'] = CarbonImmutable::parse($f['date'])->addDay()->toDateString();
        if ($type === 'duty') {
            return $this->duty($f);
        }
        $byArea = $type === 'area-outcomes';
        $columns = $type === 'register' ? [
            'date' => 'Work Date', 'staff' => 'CSO', 'area' => 'Area', 'branch' => 'Branch', 'family' => 'Type', 'application' => 'Application No.',
            'sent_date' => 'Verification Sent', 'findings' => 'Findings', 'status' => 'Current Status', 'outcome' => 'Current Outcome',
        ] : [
            'group' => $byArea ? 'Area' : 'CSO', 'checked' => 'Reviewed Cases', 'sent' => 'Sent to Verification', 'with_finding' => 'Cases with Findings',
            'rejected' => 'Rejected from Sent', 'cleared' => 'Cleared from Sent', 'cancelled' => 'Post-approval Cancellation', 'pending' => 'Other / Pending from Sent',
            'rejection_rate' => 'Rejected / Sent', 'finding_rate' => 'Findings / Reviewed',
        ];
        $table = new ReportTable($columns, [], []);
        $zero = array_fill_keys(['checked', 'sent', 'with_finding', 'rejected', 'cleared', 'cancelled', 'pending'], 0);
        $groups = [];
        foreach (['admission', 'loan'] as $family) {
            if (! empty($f['family']) && $f['family'] !== $family) {
                continue;
            }
            foreach ($this->cases($family, $f)->cursor() as $case) {
                $sent = $case->sent_at !== null;
                $outcome = $this->outcome($case->status);
                if ($type === 'register') {
                    if (! empty($f['outcome']) && ($f['outcome'] === 'sent' ? ! $sent : (! $sent || $outcome !== $f['outcome']))) {
                        continue;
                    }
                    $table->add(['date' => substr($case->sent_at ?? $case->review_at, 0, 10), 'staff' => $case->staff, 'area' => $case->area,
                        'branch' => trim($case->branch_code.' '.$case->branch), 'family' => ucfirst($family), 'application' => $case->application_no,
                        'sent_date' => $sent ? substr($case->sent_at, 0, 10) : null, 'findings' => (int) $case->findings, 'status' => $case->status, 'outcome' => $outcome]);

                    continue;
                }
                $key = $byArea ? $case->area_id : $case->staff_id;
                $groups[$key] ??= ['group' => ($byArea ? $case->area : $case->staff) ?: 'Unassigned'] + $zero;
                $groups[$key]['checked']++;
                $groups[$key]['with_finding'] += (int) ($case->findings > 0);
                if ($sent) {
                    $groups[$key]['sent']++;
                    $field = match ($outcome) {
                        'Rejected' => 'rejected','Cleared' => 'cleared','Cancelled after approval' => 'cancelled',default => 'pending'
                    };
                    $groups[$key][$field]++;
                }
            }
        }
        $total = $zero;
        foreach (collect($groups)->sortBy('group') as $row) {
            $table->add($this->ratios($row));
            foreach ($zero as $key => $_) {
                $total[$key] += $row[$key];
            }
        }
        $report = $table->finish();
        if ($groups) {
            $report['rows'][] = ['kind' => 'total', 'label' => 'Grand Total', 'values' => $this->ratios($total)];
        }
        $report['percentages'] = ['rejection_rate', 'finding_rate'];

        return $report;
    }

    private function duty(array $f): array
    {
        $records = [];
        $record = function ($day, $staff, $area, string $source = '') use (&$records) {
            $key = "$day|$staff|$area";
            $records[$key] ??= ['date' => $day, 'staff_id' => $staff, 'area_id' => $area, 'roster' => 'No saved allocation', 'admission' => 0, 'loan' => 0];
            if ($source !== '') {
                $records[$key]['roster'] = $source;
            }

            return $key;
        };
        $roster = DB::table('cso_daily_allocations')->whereBetween('duty_date', [$f['from'], $f['date']])
            ->when($f['staff'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($f['area'] ?? null, fn ($q, $id) => $q->where('area_id', $id));
        foreach ($roster->get(['duty_date', 'user_id', 'area_id']) as $r) {
            $record($r->duty_date, $r->user_id, $r->area_id, 'Saved allocation');
        }
        $today = now('Asia/Dhaka')->toDateString();
        $allocation = app(CsoAllocationService::class);
        if ($today >= $f['from'] && $today <= $f['date'] && ! $allocation->hasManualAllocation($today)
            && ! in_array(now('Asia/Dhaka')->dayOfWeek, config('cso.weekly_off_days', [5]), true)) {
            foreach ($allocation->getAllocationsForDate($today)['roster'] as $entry) {
                foreach ($entry['areas'] as $area) {
                    if ((! empty($f['staff']) && $entry['user']['id'] != $f['staff']) || (! empty($f['area']) && $area['id'] != $f['area'])) {
                        continue;
                    }
                    $record($today, $entry['user']['id'], $area['id'], 'Current automatic roster');
                }
            }
        }
        foreach (['admission', 'loan'] as $family) {
            $activity = DB::query()->fromSub($this->events($family, $f, true), 'events')
                ->selectRaw('DATE(event_at) as work_day, staff_id, area_id, COUNT(DISTINCT case_id) as cases')
                ->groupByRaw('DATE(event_at), staff_id, area_id');
            foreach ($activity->get() as $a) {
                $key = $record($a->work_day, $a->staff_id, $a->area_id);
                $records[$key][$family] = (int) $a->cases;
            }
        }
        $staff = DB::table('users')->whereIn('id', array_unique(array_column($records, 'staff_id')))->pluck('name', 'id');
        $areas = DB::table('areas')->whereIn('id', array_unique(array_column($records, 'area_id')))->pluck('name', 'id');
        $table = new ReportTable(['date' => 'Duty Date', 'staff' => 'CSO', 'area' => 'Area', 'roster' => 'Allocation', 'admission' => 'Admission Cases Worked', 'loan' => 'Loan Cases Worked'], [], ['admission', 'loan']);
        ksort($records,SORT_NATURAL);
        foreach ($records as $row) {
            $table->add($row + ['staff' => $staff[$row['staff_id']] ?? '(unknown)', 'area' => $areas[$row['area_id']] ?? '(unknown)']);
        }

        return $table->finish();
    }
}
