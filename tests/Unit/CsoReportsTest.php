<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Services\Reports\CsoReports;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    foreach (['roles', 'users', 'areas', 'branches'] as $name) {
        Schema::create($name, function (Blueprint $t) use ($name) {
            $t->id();
            $t->string('name');
            if ($name === 'users') {
                $t->integer('role_id');
                $t->softDeletes();
            } elseif ($name === 'branches') {
                $t->integer('area_id');
                $t->string('code');
            }
        });
    }
    foreach (['member_admission', 'loan_application'] as $entity) {
        Schema::create($entity.'s', function (Blueprint $t) use ($entity) {
            $t->id();
            $t->integer('branch_id');
            $t->string('application_no');
            $t->string('status');
            $t->integer('reviewed_by')->nullable();
            $t->dateTime('reviewed_at')->nullable();
            if ($entity === 'member_admission') {
                $t->integer('returned_by')->nullable();
                $t->dateTime('returned_at')->nullable();
            }
        });
        Schema::create($entity.'_issues', function (Blueprint $t) use ($entity) {
            $t->id();
            $t->integer($entity.'_id');
            $t->integer('reported_by');
            $t->dateTime('created_at');
        });
    }
    Schema::create('cso_daily_allocations', function (Blueprint $t) {
        $t->id();
        $t->integer('user_id');
        $t->integer('area_id');
        $t->date('duty_date');
    });
    Schema::create('settings', function (Blueprint $t) {
        $t->string('key');
        $t->string('value')->nullable();
    });
    DB::table('roles')->insert([['id' => 1, 'name' => 'cso'], ['id' => 2, 'name' => 'head_office']]);
    DB::table('users')->insert([['id' => 1, 'name' => 'A', 'role_id' => 1], ['id' => 2, 'name' => 'B', 'role_id' => 1], ['id' => 3, 'name' => 'HO', 'role_id' => 2]]);
    DB::table('areas')->insert([['id' => 1, 'name' => 'East'], ['id' => 2, 'name' => 'West']]);
    DB::table('branches')->insert(['id' => 1, 'area_id' => 1, 'name' => 'Central', 'code' => '01']);
    DB::table('cso_daily_allocations')->insert(['user_id' => 1, 'area_id' => 2, 'duty_date' => '2026-05-01']);
    $case = ['branch_id' => 1, 'reviewed_by' => 3, 'reviewed_at' => '2026-05-05 15:00:00', 'status' => 'rejected'];
    DB::table('member_admissions')->insert(['id' => 1, 'application_no' => '001'] + $case);
    DB::table('loan_applications')->insert(['id' => 1, 'application_no' => '001', 'status' => 'cancelled'] + $case);
    DB::table('loan_applications')->insert(['id' => 2, 'application_no' => '002', 'reviewed_by' => 1, 'reviewed_at' => '2026-05-01 10:00:00'] + $case);
    foreach (['2026-05-01 10:00:00', '2026-05-01 12:00:00', '2026-05-02 10:00:00'] as $time) {
        DB::table('member_admission_issues')->insert(['member_admission_id' => 1, 'reported_by' => 1, 'created_at' => $time]);
    }
    DB::table('loan_application_issues')->insert(['loan_application_id' => 1, 'reported_by' => 2, 'created_at' => '2026-05-01 11:00:00']);
});

it('attributes outcomes to the sending officer, weights rates and keeps final loan cancellation separate', function () {
    $svc = app(CsoReports::class);
    $f = ['from' => '2026-05-01', 'date' => '2026-05-01'];
    foreach (['performance', 'area-outcomes'] as $type) {
        $result = $svc->generate($type, $f);
        $total = collect($result['rows'])->last()['values'];
        expect($total)->toMatchArray(['checked' => 3, 'sent' => 2, 'rejected' => 1, 'cancelled' => 1, 'with_finding' => 2, 'rejection_rate' => 0.5, 'finding_rate' => 2 / 3]);
    }
    $register = $svc->generate('register', $f + ['staff' => 1, 'outcome' => 'Rejected']);
    expect($register['rows'])->toHaveCount(1)
        ->and($register['rows'][0]['values'])->toMatchArray(['application' => '001', 'family' => 'Admission', 'staff' => 'A', 'findings' => 3]);
    $next = $svc->generate('performance', ['from' => '2026-05-02', 'date' => '2026-05-02']);
    expect($next['rows'])->toBeEmpty();
    $direct = $svc->generate('performance', $f + ['family' => 'loan', 'staff' => 1]);
    expect($direct['rows'][0]['values'])->toMatchArray(['sent' => 0, 'rejection_rate' => null]);
});

it('separates assigned area from actual case work and includes subsequent work on the same case', function () {
    $r = app(CsoReports::class)->generate('duty', ['from' => '2026-05-01', 'date' => '2026-05-02', 'staff' => 1]);
    $rows = collect($r['rows'])->where('kind', 'data')->pluck('values');
    expect($rows)->toHaveCount(3)
        ->and($rows->firstWhere('area', 'West'))->toMatchArray(['roster' => 'Saved allocation', 'admission' => 0, 'loan' => 0])
        ->and($rows->firstWhere('date', '2026-05-02'))->toMatchArray(['area' => 'East', 'roster' => 'No saved allocation', 'admission' => 1])
        ->and($rows->sum('admission'))->toBe(2);
});

it('limits CSO reports and cached exports to the authenticated officer', function () {
    $this->withoutMiddleware(HandleInertiaRequests::class);
    $url = '/report-center/cso?report=performance&from=2026-05-01&date=2026-05-01&run=1';
    $this->actingAs(User::findOrFail(1));
    $page = $this->get($url, ['X-Inertia' => 'true'])->assertOk()->assertJsonPath('props.selfOnly', true)->assertJsonPath('props.filters.staff', 1);
    $out = '/report-center/cso/'.$page->json('props.token').'/';
    $this->get($out.'preview')->assertOk()->assertSee('50.00%')->assertSee('100.00%');
    $this->getJson($url.'&staff=2')->assertUnprocessable();
    $this->get($out.'pdf')->assertDownload('cso-performance-2026-05-01-2026-05-01.pdf');
    $this->get($out.'excel')->assertDownload('cso-performance-2026-05-01-2026-05-01.xlsx');
    $this->actingAs(User::findOrFail(2))->get($out.'excel')->assertGone();
    DB::table('roles')->insert(['id' => 4, 'name' => 'branch_user']);
    DB::table('users')->insert(['id' => 4, 'name' => 'Branch', 'role_id' => 4]);
    $this->actingAs(User::findOrFail(4))->get($url)->assertForbidden();
});
