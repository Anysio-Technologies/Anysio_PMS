<?php

namespace App\Http\Controllers;

use App\Models\SubscriptionAddon;
use App\Models\User;
use App\Models\UserManagement;
use App\Services\SmartScan\SmartScanAddon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Smart Scan add-on page: see the price, buy it, turn it off. The super admin sets its monthly price. */
class SmartScanAddonController extends Controller
{
    public function __construct(private SmartScanAddon $addons) {}

    public function show()
    {
        $actor = Auth::user();
        $account = get_effective_user();
        if (!$this->isManagementUser($actor)) {
            return response()->view('errors.403', [], 403);
        }
        $management = UserManagement::with('package')->where('user_id', $account->id)->first();
        $addon = $this->addons->addonFor($management);
        $blocker = $this->addons->blocker($actor, $account, $management);

        return view('adminSide.smart-scan.add-on', [
            'addon' => $addon,
            'isOn' => $addon?->isOn() ?? false,
            'givenByAnysio' => (bool) $management?->smart_scan,
            'openInvoice' => $addon ? $this->addons->openInvoice($addon) : null,
            'blocker' => $addon?->isOn() ? null : $blocker,
            'canManage' => $actor->id === $account->id && in_array($account->role, [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN], true),
            'quote' => $management && !$blocker ? $this->addons->quote($management) : null,
            'management' => $management,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = Auth::user();
        if (!$this->isManagementUser($actor)) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        // Flash, not field errors: this form is also sent from the BUY NOW box in the top bar, which has no error slot.
        if (!$request->boolean('agree')) {
            return redirect()->back()->with('error', __('Tick the box to agree to the monthly charge.'));
        }
        try {
            $invoice = $this->addons->purchase($actor, get_effective_user());
        } catch (ValidationException $e) {
            return redirect()->route('smart-scan.add-on')->with('error', collect($e->errors())->flatten()->first());
        }

        // The add-on page opens the payment window straight away.
        return redirect()->route('smart-scan.add-on')->with('smart_scan_pay', true)->with('success',
            __('Invoice :no is ready. Smart Scan turns on once it is paid.', ['no' => $invoice->invoice_no]));
    }

    public function cancel(): RedirectResponse
    {
        return $this->change(fn (User $account) => $this->addons->cancel($account),
            fn (SubscriptionAddon $addon) => __('Smart Scan stays on until :date, then turns off.', ['date' => $addon->ends_on->copy()->subDay()->format('d/m/Y')]));
    }

    public function resume(): RedirectResponse
    {
        return $this->change(fn (User $account) => $this->addons->resume($account), fn () => __('Smart Scan stays on.'));
    }

    /** Super admin: the monthly price every new purchase uses. */
    public function updatePrice(Request $request): RedirectResponse
    {
        if (Gate::denies('super-admin')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        $data = $request->validate(['monthly_price' => ['required', 'numeric', 'min:0.01', 'max:100000', 'decimal:0,2']]);
        $this->addons->savePrice((int) round(((float) $data['monthly_price']) * 100));

        return redirect()->back()->with('success', __('Smart Scan price saved. It applies to new purchases only.'));
    }

    private function change(callable $action, callable $message): RedirectResponse
    {
        $actor = Auth::user();
        $account = get_effective_user();
        if ($actor->id !== $account->id || !in_array($account->role, [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN], true)) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        try {
            $addon = $action($account);
        } catch (ValidationException $e) {
            return redirect()->route('smart-scan.add-on')->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('smart-scan.add-on')->with('success', $message($addon));
    }

    /** Account admins and their staff; not tenants, owners or the super admin. */
    private function isManagementUser(?User $user): bool
    {
        return $user !== null && in_array($user->role, [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN, User::ROLE_STAFF], true);
    }
}
