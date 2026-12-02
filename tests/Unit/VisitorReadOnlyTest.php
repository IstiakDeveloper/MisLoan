<?php

use App\Http\Middleware\BlockVisitorMutations;
use App\Http\Middleware\CheckBranchUser;
use App\Http\Middleware\CheckHeadOffice;
use App\Http\Middleware\CheckTeamBasedApprovalReportAccess;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

function makeMisLoanVisitorUser(): User
{
    $role = new Role([
        'name' => Role::VISITOR,
        'display_name' => 'Visitor (Read-Only)',
        'permissions' => [
            'view_all_applications',
            'view_all_reports',
            'generate_reports',
        ],
    ]);
    $role->id = 9999;

    $user = new User([
        'name' => 'Visitor User',
        'email' => 'visitor@example.com',
        'role_id' => 9999,
        'is_active' => true,
        'is_blocked' => false,
    ]);
    $user->id = 9999;
    $user->setRelation('role', $role);

    return $user;
}

test('misloan visitor user is recognized as visitor and read-only', function () {
    $visitor = makeMisLoanVisitorUser();

    expect($visitor->isVisitor())->toBeTrue();
    expect($visitor->isReadOnlyAdmin())->toBeTrue();
    expect($visitor->canAccessBranch(1))->toBeTrue();
});

test('misloan visitor can pass GET middlewares for head office, branch, and team-based reports', function () {
    $visitor = makeMisLoanVisitorUser();
    $ok = static fn () => response('ok', 200);

    $hoReq = Request::create('/organizations', 'GET');
    $hoReq->setUserResolver(static fn () => $visitor);
    expect((new CheckHeadOffice())->handle($hoReq, $ok)->getStatusCode())->toBe(200);

    $branchReq = Request::create('/loan-disbursements', 'GET');
    $branchReq->setUserResolver(static fn () => $visitor);
    expect((new CheckBranchUser())->handle($branchReq, $ok)->getStatusCode())->toBe(200);

    $reportReq = Request::create('/team-based-approvals/report', 'GET');
    $reportReq->setUserResolver(static fn () => $visitor);
    expect((new CheckTeamBasedApprovalReportAccess())->handle($reportReq, $ok)->getStatusCode())->toBe(200);
});

test('misloan BlockVisitorMutations allows GET and logout, and blocks POST/PUT/PATCH/DELETE', function () {
    $visitor = makeMisLoanVisitorUser();
    $middleware = new BlockVisitorMutations();
    $ok = static fn () => response('ok', 200);

    $getReq = Request::create('/organizations', 'GET');
    $getReq->setUserResolver(static fn () => $visitor);
    expect($middleware->handle($getReq, $ok)->getStatusCode())->toBe(200);

    $logoutReq = Request::create('/logout', 'POST');
    $logoutReq->setUserResolver(static fn () => $visitor);
    expect($middleware->handle($logoutReq, $ok)->getStatusCode())->toBe(200);

    foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
        $req = Request::create('/organizations', $method);
        $req->setUserResolver(static fn () => $visitor);

        expect(fn () => $middleware->handle($req, $ok))
            ->toThrow(HttpException::class);
    }
});
