<?php

use App\Http\Controllers\AppRegistrationController;
use App\Models\User;
use App\Services\AppRegistrationService;
use App\Services\Reports\ReportExport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    foreach (['branches', 'areas', 'zones', 'samities', 'settings', 'users', 'app_registrations'] as $name) {
        Schema::create($name, function (Blueprint $t) use ($name) {
            $t->id();
            $t->softDeletes();
            if ($name === 'app_registrations') {
                foreach (['branch_id', 'samity_id', 'registered_by'] as $key) {
                    $t->integer($key)->nullable();
                }
                foreach (['member_code', 'member_name', 'phone_number', 'registration_source', 'registered_at'] as $key) {
                    $t->string($key)->nullable();
                }
                $t->boolean('is_registered');
            } elseif ($name === 'settings') {
                $t->string('key');
                $t->string('value');
            } elseif ($name === 'samities') {
                $t->integer('branch_id');
                $t->string('samity_code');
                $t->string('samity_name');
            } else {
                $t->string('name');
                $t->string('code')->nullable();
                if ($name === 'branches') {
                    $t->integer('area_id')->nullable();
                    $t->boolean('is_active');
                } elseif ($name === 'areas') {
                    $t->integer('zone_id')->nullable();
                }
            }
        });
    }
});

it('excludes inactive branches and their registrations from the report and rechecks saved exports', function () {
    foreach ([1 => 'Active office', 0 => 'Deactivated office'] as $active => $name) {
        $branch = DB::table('branches')->insertGetId(['name' => $name, 'is_active' => $active]);
        DB::table('app_registrations')->insert(['branch_id' => $branch, 'member_name' => $name.' member', 'is_registered' => true, 'registration_source' => 'single_entry']);
    }
    $user = new User;
    $user->forceFill(['id' => 1, 'has_all_access' => true]);
    $controller = app(AppRegistrationController::class);
    $export = app(ReportExport::class);
    foreach (['summary', 'ledger'] as $tab) {
        $request = Request::create('/reports/app-registrations', 'GET', ['tab' => $tab]);
        $request->setUserResolver(fn () => $user);
        $request->headers->set('X-Inertia', 'true');
        $props = $controller->report($request)->toResponse($request)->getData(true)['props'];
        expect($props['branches'])->toHaveCount(1)->and($props['count'])->toBe(1);
        foreach (['preview', 'print'] as $format) {
            $html = $controller->reportOutput($request, $props['token'], $format, $export)->getContent();
            expect($html)->toContain('Active office')->not->toContain('Deactivated office');
        }
    }
    DB::table('branches')->where('is_active', true)->update(['is_active' => false]);
    expect(fn () => $controller->reportOutput($request, $props['token'], 'excel', $export))->toThrow(HttpException::class);
    $empty = $controller->report($request)->toResponse($request)->getData(true)['props'];
    expect($empty['branches'])->toBeEmpty()->and($empty['count'])->toBe(0);
});

it('orders both registration views by branch code, zone or area before counting pages', function () {
    DB::table('zones')->insert([['id' => 1, 'name' => 'West'], ['id' => 2, 'name' => 'East']]);
    DB::table('areas')->insert([
        ['id' => 1, 'zone_id' => 1, 'name' => 'Alpha'],
        ['id' => 2, 'zone_id' => 2, 'name' => 'Zulu'],
        ['id' => 3, 'zone_id' => 2, 'name' => 'Delta'],
    ]);
    foreach ([[1, '02', 1], [2, '01', 2], [3, '04', 3], [4, '03', 1]] as [$id, $code, $area]) {
        DB::table('branches')->insert(['id' => $id, 'name' => 'Office '.$id, 'code' => $code, 'area_id' => $area, 'is_active' => true]);
        DB::table('app_registrations')->insert(['branch_id' => $id, 'registration_source' => 'single_entry', 'is_registered' => true]);
    }
    $service = app(AppRegistrationService::class);
    $user = new User;
    $user->forceFill(['id' => 1, 'has_all_access' => true]);
    foreach (['default' => [2, 1, 4, 3], 'zone' => [3, 2, 1, 4], 'area' => [1, 4, 3, 2]] as $sort => $expected) {
        $filters = $sort === 'default' ? [] : ['sort_by' => $sort];
        $summary = $service->getBranchSummaryReport($filters, $user);
        expect(array_column($summary['rows'], 'branch_id'))->toBe($expected)
            ->and($service->ledgerReportQuery($filters, [1, 2, 3, 4])->get()->pluck('branch_id')->all())->toBe($expected);
    }
});

it('keeps group totals and member counts consistent across ledger pages and full outputs', function () {
    foreach ([1 => 'East', 2 => 'West'] as $id => $zone) {
        DB::table('zones')->insert(['id' => $id, 'name' => $zone]);
        DB::table('areas')->insert(['id' => $id, 'zone_id' => $id, 'name' => 'Central']);
        DB::table('branches')->insert(['id' => $id, 'code' => '0'.$id, 'name' => $zone.' office', 'area_id' => $id, 'is_active' => true]);
    }
    foreach (range(1, 28) as $i) {
        DB::table('app_registrations')->insert(['branch_id' => $i <= 26 ? 1 : 2, 'member_code' => sprintf('MEM%03d', $i),
            'is_registered' => true, 'registration_source' => $i % 2 ? 'single_entry' : 'bulk_excel']);
    }
    $user = (new User)->forceFill(['id' => 1, 'has_all_access' => true]);
    $controller = app(AppRegistrationController::class);
    $export = app(ReportExport::class);
    $request = Request::create('/reports/app-registrations', 'GET', ['tab' => 'ledger', 'sort_by' => 'zone']);
    $request->setUserResolver(fn () => $user);
    $request->headers->set('X-Inertia', 'true');
    $props = $controller->report($request)->toResponse($request)->getData(true)['props'];
    $output = fn ($format) => $controller->reportOutput($request, $props['token'], $format, $export);
    expect($props['filters']['per_page'])->toBe(25)->and($props['pages'])->toBe(2);
    $first = $output('preview')->getContent();
    expect(substr_count($first, 'class="data"'))->toBe(25)
        ->and(substr_count($first, 'Branch: 01 East office'))->toBe(1)
        ->and($first)->not->toContain('Area Total', 'Zone Total', 'Grand Total', 'MEM001');

    $request->query->set('page', 2);
    $next = $output('preview')->getContent();
    expect(substr_count($next, 'class="data"'))->toBe(3)
        ->and($next)->toContain('Zone: East', 'Area: Central', 'Branch: 01 East office', 'MEM001',
            'Branch Total: 26 registrations', 'Area Total: 26 registrations', 'Zone Total: 2 registrations', 'Grand Total: 28 registrations');
    $print = $output('print')->getContent();
    expect(substr_count($print, 'class="data"'))->toBe(28)
        ->and(substr_count($print, 'Grand Total: 28 registrations'))->toBe(1);
    expect($output('pdf')->getContent())->toStartWith('%PDF-');
    ob_start();
    $output('excel')->sendContent();
    $xlsx = ob_get_clean();
    $file = tmpfile();
    try {
        fwrite($file, $xlsx);
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load(stream_get_meta_data($file)['uri']);
        $sheet = $book->getActiveSheet();
        $values = array_merge(...$sheet->toArray());
        expect($values)->toContain('MEM001', 'MEM028', 'Area Total: 26 registrations', 'Grand Total: 28 registrations');
        $book->disconnectWorksheets();
    } finally {
        fclose($file);
    }
    $request->query->set('per_page', 500);
    expect(substr_count($output('preview')->getContent(), 'class="data"'))->toBe(28);

    $request->query->add(['sort_by' => 'area', 'tab' => 'summary']);
    $props = $controller->report($request)->toResponse($request)->getData(true)['props'];
    $summary = $controller->reportOutput($request, $props['token'], 'preview', $export)->getContent();
    expect($props['filters']['per_page'])->toBe(500)
        ->and($summary)->toContain('Area: Central (Zone: East)', 'Area: Central (Zone: West)', 'Grand Total')
        ->and(substr_count($summary, 'Area Total'))->toBe(2)
        ->and($summary)->not->toContain('Zone Total');
    $doc = new DOMDocument;
    $doc->loadHTML($summary);
    $totals = (new DOMXPath($doc))->query('//tr[@class="total"]');
    $numbers = fn ($row) => array_map(fn ($cell) => $cell->textContent, iterator_to_array($row->getElementsByTagName('td')));
    expect($numbers($totals[0]))->toBe(['Area Total', '0', '13', '13', '26'])
        ->and($numbers($totals[2]))->toBe(['Grand Total', '0', '14', '14', '28']);
});
