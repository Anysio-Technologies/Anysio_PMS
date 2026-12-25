<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Hub\DemoPlanService;
use App\Services\Hub\HubException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The account holder picks a paid plan when their demo ends. Staff cannot change the plan. */
class HubPlanController extends Controller
{
    public function store(Request $request, DemoPlanService $demo): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'string', 'max:64']]);
        $account = $request->user();
        abort_unless(in_array($account->role, [User::ROLE_OWNER_ADMIN, User::ROLE_AGENT_ADMIN], true)
            && $account->is(get_effective_user()) && filled($account->hub_user_id), 403);

        try {
            $demo->choose($account, $data['plan_id']);
        } catch (HubException $e) {
            return back()->withErrors(['plan_id' => $e->getMessage()]);
        }

        return back()->with('success', 'Package chosen. Please pay the invoice to continue.');
    }
}
