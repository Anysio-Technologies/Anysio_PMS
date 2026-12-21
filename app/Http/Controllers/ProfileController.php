<?php

namespace App\Http\Controllers;

use App\Http\Requests\{CompanyUpdateRequest, ProfileUpdateRequest, ScanSsmCertificateRequest};
use App\Services\SmartScan\SsmCertificateReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;
use App\Models\UserManagement;
use App\Services\{BankAccountService, CompanyService};
use App\Http\Requests\BankAccountUpdateRequest;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request, BankAccountService $bankAccountService): View
    {
        $user = $request->user();
        $effectiveUser = get_effective_user();
        $userManagement = $effectiveUser
            ? UserManagement::where('user_id', $effectiveUser->id)->first()
            : null;

        return view('profile.edit', [
            'user' => $user,
            'userManagement' => $userManagement,
            'company' => $effectiveUser?->companies()->first(),
            'canScanSsm' => $effectiveUser !== null && app(SsmCertificateReader::class)->enabled(),
            'bankDetail' => $effectiveUser
                ? $bankAccountService->getDefaultForUser($effectiveUser)
                : null,
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Update the company belonging to the effective account user.
     */
    public function updateCompany(
        CompanyUpdateRequest $request,
        CompanyService $companyService
    ): RedirectResponse
    {
        $effectiveUser = get_effective_user();

        if (!$effectiveUser) {
            abort(403, 'Unable to determine the account owner.');
        }

        $companyService->saveForUser(
            $effectiveUser,
            $request->validated(),
            $request->file('company_logo')
        );

        return Redirect::route('profile.edit')->with('status', 'company-updated');
    }

    /**
     * Reads an SSM certificate and returns the Company Information values found on it. Nothing is saved: the page
     * fills the form and the user checks it and clicks Save.
     */
    public function scanSsmCertificate(ScanSsmCertificateRequest $request, SsmCertificateReader $reader): JsonResponse
    {
        if (!get_effective_user()) {
            return response()->json(['message' => 'Unable to determine the account owner.'], 403);
        }
        if (!$reader->enabled()) {
            return response()->json(['message' => 'Certificates cannot be read right now. Type the details.'], 503);
        }

        $file = $request->file('certificate');
        @set_time_limit(120);
        $reading = $reader->read($file->getContent(), $file->extension());

        if ($reading === null) {
            return response()->json(['message' => 'This certificate could not be read. Type the details from it.'], 422);
        }
        if (!$reading['is_ssm_document'] || $reading['fill'] === []) {
            return response()->json(['message' => 'No company details were found. Upload the SSM certificate or company profile.'], 422);
        }

        return response()->json($reading);
    }

    public function updateBankAccount(
        BankAccountUpdateRequest $request,
        BankAccountService $bankAccountService
    ): RedirectResponse {
        $effectiveUser = get_effective_user();

        if (!$effectiveUser) {
            abort(403, 'Unable to determine the account owner.');
        }

        $bankAccountService->saveForUser($effectiveUser, $request->validated());

        return Redirect::route('profile.edit')->with('status', 'bank-account-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->update([
            'status' => 'inactive',
        ]);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
