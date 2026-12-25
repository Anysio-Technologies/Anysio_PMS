<?php

use App\Http\Controllers\{ProfileController, SystemUpdateController, TenantsController, TicketController, UserController};
use Illuminate\Support\Facades\{Artisan, Route, File, Log, Gate, Auth};
use Illuminate\Http\Request;
use Spatie\Permission\PermissionRegistrar;

// 1. 公开路由
// No public home page: guests go to sign-in, signed-in users continue to their own landing page.
Route::redirect('/', '/login')->name('home');

Route::middleware(['auth', 'verified', 'throttle:webpush-manage'])->prefix('push-subscriptions')->name('push-subscriptions.')->group(function () {
    Route::post('/status', [\App\Http\Controllers\PushSubscriptionController::class, 'status'])->name('status');
    Route::post('/', [\App\Http\Controllers\PushSubscriptionController::class, 'store'])->name('store');
    Route::delete('/', [\App\Http\Controllers\PushSubscriptionController::class, 'destroy'])->name('destroy');
    Route::post('/test', [\App\Http\Controllers\PushSubscriptionController::class, 'test'])->middleware('throttle:webpush-test')->name('test');
});

Route::middleware(['auth', 'can:super-admin'])->group(function () {
    Route::post('/user/verify-password', [UserController::class, 'verifyPassword'])->name('user.verify-password');
});

// "Share invite link": the person opens it without an account, so it sits outside the auth group.
Route::middleware('throttle:20,1')->group(function () {
    Route::get('invite/{token}', [\App\Http\Controllers\AccountInviteLinkController::class, 'show'])->name('invite.show');
    Route::post('invite/{token}', [\App\Http\Controllers\AccountInviteLinkController::class, 'accept'])->name('invite.accept');
});

// Company logos are private files; the signed link lets documents, PDFs and emails load them.
Route::get('company-logos/{company}', \App\Http\Controllers\CompanyLogoController::class)
    ->middleware(['signed', 'throttle:120,1'])->name('companies.logo');

// 2. 登录后的基础路由
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('subscription/plan', [\App\Http\Controllers\Hub\HubPlanController::class, 'store'])->middleware('throttle:10,1')->name('subscription.plan.store');
    Route::post('tenants/{tenant}/invite-link', [\App\Http\Controllers\AccountInviteLinkController::class, 'tenant'])->middleware('throttle:10,1')->name('invite-link.tenant');
    Route::post('owners/{owner}/invite-link', [\App\Http\Controllers\AccountInviteLinkController::class, 'owner'])->middleware('throttle:10,1')->name('invite-link.owner');
    
    //Route::get('/dashboard', function () {
    //    return view('dashboard');
    //})->name('dashboard');
    require __DIR__.'/dashboardRoute.php';
    require __DIR__.'/handbookRoute.php';
    require __DIR__.'/whatsNewRoute.php';
    require __DIR__.'/ownerPortalRoute.php';
    Route::get('/maintenance-evidence/{attachment}', [\App\Http\Controllers\MaintenanceController::class, 'attachment'])->name('maintenance.evidence');

    Route::get('/email/verify/status', function (Request $request) {
        return response()->json([
            'verified' => $request->user()?->hasVerifiedEmail() ?? false,
        ]);
    })->name('verification.status');

    // 个人资料管理
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->middleware(\App\Http\Middleware\ManagedByHub::class)->name('profile.update');
    Route::patch('/profile/company', [ProfileController::class, 'updateCompany'])->name('profile.company.update');
    Route::patch('/profile/bank-account', [ProfileController::class, 'updateBankAccount'])->name('profile.bank-account.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware(\App\Http\Middleware\ManagedByHub::class)->name('profile.destroy');

    // 3. 核心业务路由 (统一前缀 admin)
    Route::name('admin.')->prefix('admin')->group(function () {
        
        // --- 所有人(登录后)都能访问的基础资源 ---
        require __DIR__.'/leasesRoute.php';
        require __DIR__.'/maintenanceRoute.php';
        require __DIR__.'/propertyRoute.php';
        require __DIR__.'/unitRoute.php';
        require __DIR__.'/roomRoute.php';
        require __DIR__.'/roomAssetRoute.php';
        require __DIR__.'/ownerRoute.php';
        require __DIR__.'/tenantRoute.php';
        require __DIR__.'/staffRoute.php';
        require __DIR__.'/userManagementRoute.php';
        require __DIR__.'/customerServiceRoute.php';
        require __DIR__.'/documentTemplateRoute.php';
        require __DIR__.'/auditLogRoute.php';
        require __DIR__.'/notificationRoute.php';
        require __DIR__.'/invoiceRoute.php';
        require __DIR__.'/utilityRoute.php';
        require __DIR__.'/trialBalanceRoute.php';
        require __DIR__.'/paymentRoute.php';
        require __DIR__.'/feeTypeRoute.php';
        require __DIR__.'/settingRoute.php';
        require __DIR__.'/roleRoute.php';
        require __DIR__.'/refundRoute.php';

        // --- 只有管理员 (owner-admin) 权限能进的路由 ---
        Route::middleware('can:owner-admin')->group(function () {
            // 特定功能路由
            Route::get('ticket-messages/{ticket}', [TicketController::class, 'getNewMessages'])->name('customerService.newMessages');
        });
    });

    Route::name('tenants.')->prefix('admin')->group(function () {
        require __DIR__.'/tenants/tenantRoute.php';
    });
});

//run seeder
Route::get('/run-seeders-xyz', function (Request $request) {
    $redirectTo = $request->input('redirect', route('dashboard'));
    $seeder = $request->input('seeder'); 

    try {
        if (empty($seeder)) {
            return redirect()->to($redirectTo)->with('error', 'Error: Please choose a seeder file to run.');
        }

        Artisan::call('db:seed', [
            '--class' => $seeder,
            '--force' => true
        ]);
        
        $message = "Seeder [{$seeder}] executed successfully!";

        return redirect()->to($redirectTo)->with('success', $message);
    } catch (\Exception $e) {
        return redirect()->to($redirectTo)->with('error', 'Error: ' . $e->getMessage());
    }
})->middleware(['auth', 'can:super-admin'])->name('run.seeders');

// Run migrations, then the Handbook and What's New seeders (super admin, dashboard button).
Route::post('/system/run-migrations', SystemUpdateController::class)
    ->middleware(['auth', 'can:super-admin', 'throttle:5,1'])->name('run.migrations');

Route::get('/check-php', function () {
    return phpversion();
});

// 4. 认证相关路由 (Login, Register 等)
require __DIR__.'/auth.php';
