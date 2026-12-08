<?php

use App\Http\Middleware\BlockVisitorMutations;
use App\Http\Middleware\CheckBranchUser;
use App\Http\Middleware\CheckHeadOffice;
use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\CheckTeamBasedApprovalReportAccess;
use App\Http\Middleware\EnsureActiveBusinessDay;
use App\Http\Middleware\EnsureBranchAccountingEnabled;
use App\Http\Middleware\EnsureCanViewMemberAdmission;
use App\Http\Middleware\EnsurePortfolioHandoverComplete;
use App\Http\Middleware\EnsureProfileComplete;
use App\Http\Middleware\EnsureUserNotBlocked;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NormalizeInertiaAmounts;
use App\Http\Responses\HttpErrorPage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->authenticateSessions();
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            NormalizeInertiaAmounts::class,
            AddLinkHeadersForPreloadedAssets::class,
            CheckMaintenanceMode::class,
            EnsurePortfolioHandoverComplete::class,
            EnsureUserNotBlocked::class,
            BlockVisitorMutations::class,
        ]);

        $middleware->alias([
            'ensure.profile.complete' => EnsureProfileComplete::class,
            'ensure.portfolio.handover' => EnsurePortfolioHandoverComplete::class,
            'role' => CheckRole::class,
            'permission' => CheckPermission::class,
            'branch.user' => CheckBranchUser::class,
            'head.office' => CheckHeadOffice::class,
            'team-based.report' => CheckTeamBasedApprovalReportAccess::class,
            'member.admission.view' => EnsureCanViewMemberAdmission::class,
            'business.day' => EnsureActiveBusinessDay::class,
            'branch.accounting' => EnsureBranchAccountingEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => HttpErrorPage::wantsJson($request));
        $exceptions->render(fn (Throwable $e, Request $request) => HttpErrorPage::forException($e, $request));
    })->create();
