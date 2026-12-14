<?php

namespace App\Http\Controllers;

use App\Services\Hub\HubException;
use App\Services\Hub\HubInvitationService;
use App\Services\Hub\HubMode;
use App\Models\{Staff, UserManagement, User, Role};
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Auth, Gate};
use Illuminate\Validation\Rule;
use Spatie\Permission\PermissionRegistrar;

class StaffController extends Controller
{
    public function index(Request $request)
    {
        if (Gate::denies('super-admin') && Gate::denies('staff.tab')) {
            return view('errors.403');
        }

        $user = get_effective_user();

        $staff = Staff::query()
            ->with(['user_management.user'])
            // If the user is NOT a super admin, restrict to their specific management ID
            ->when(!$user->hasRole('admin') && !Gate::allows('super-admin'), function ($q) use ($user) {
                $currentMgntId = optional($user->user_management)->id;
                abort_unless($currentMgntId, 403);
                $q->where('staff.user_mgnt_id', $currentMgntId);
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = $request->get('search');
                $q->where(function ($sub) use ($s) {
                    $sub->whereHas('user_management.user', function ($uq) use ($s) {
                        $uq->where('name', 'like', "%{$s}%")
                        ->orWhere('email', 'like', "%{$s}%");
                    })->orWhere('staff.role', 'like', "%{$s}%")
                        ->orWhere('staff.phone', 'like', "%{$s}%");
                });
            })
            ->orderByDesc('staff.created_at')
            ->paginate(5)
            ->onEachSide(1);

        $staffCreateData = null;
        if (Gate::any(['super-admin', 'staff.create'])) {
            $managementOptions = [];
            $managementId = $user->user_management?->id;
            $roles = Role::where('guard_name', 'web')
                ->when($user->role !== 'admin', fn ($query) => $query
                    ->where(fn ($scope) => $scope->where('team_id', $user->id)->orWhereNull('team_id')))
                ->get(['name', 'team_id']);

            if ($user->role === 'admin') {
                $rolesByTeam = $roles->groupBy('team_id');
                $managementOptions = UserManagement::with('user')->has('user')->get()->map(fn ($management) => [
                    'value' => $management->id,
                    'label' => $management->user->name,
                    'user_id' => $management->user_id,
                    'roles' => $rolesByTeam->get($management->user_id, collect())
                        ->merge($rolesByTeam->get('', collect()))->unique('name')->values(),
                ])->all();
            }

            $staffCreateData = compact('roles', 'managementId', 'managementOptions');
            $staffCreateData['managementUserId'] = $user->id;
        }

        return view('adminSide.userManagement.staff.index', compact('staff', 'staffCreateData'));
    }

    public function create(Request $request)
    {
        if (Gate::denies('super-admin') && Gate::denies('staff.create')) {
            return view('errors.403');
        }

        return redirect()->route('admin.staff.index', ['create' => 1]);
    }

    public function store(Request $request)
    {
        if (Gate::denies('super-admin') && Gate::denies('staff.create')) {
            if ($request->expectsJson()) return response()->json(['message' => 'You have no permission.'], 403);
            return redirect()->back()->with('error', 'You have no permission.');
        }

        // 1. Determine the management ID based on user role (Admin can choose, others use their own)
        $currentUser = get_effective_user();
        
        if ($currentUser->role === 'admin') {
            $request->validate([
                'user_mgnt_id' => 'required|exists:user_management,id',
            ]);
            $currentMgntId = $request->user_mgnt_id;
        } else {
            $currentMgntId = optional($currentUser->user_management)->id;
            abort_unless($currentMgntId, 403, 'Management profile not found.');
        }

        $ownerUserId = $currentUser->role === 'admin'
            ? UserManagement::findOrFail($currentMgntId)->user_id : $currentUser->id;
        $availableRoles = Role::where('guard_name', 'web')->where(fn ($query) => $query
            ->where('team_id', $ownerUserId)->orWhereNull('team_id'))->pluck('name')->all();

        // 2. Validation Rules (Added verify_email_now boolean validation)
        $data = $request->validate([
            'name'             => 'required|string|max:255',
            'email'            => 'required|string|email|max:255|unique:users,email',
            'phone'            => 'nullable|string|regex:/^[0-9]+$/|max:20',
            // With the Anysio hub, staff choose their own password from the invitation email.
            'password'         => HubMode::enabled() ? 'nullable' : 'required|string|min:8|confirmed',
            'role'             => ['required', 'string', Rule::in($availableRoles)],
            'verify_email_now' => 'nullable|boolean',
        ]);

        DB::beginTransaction();
        try {
            $plainPassword = HubMode::enabled() ? Str::random(40) : $request->password;

            // 3. Create User record (for login) with verification check
            $newUser = User::create([
                'id'                => (string) Str::ulid(),
                'name'              => $data['name'],
                'email'             => $data['email'],
                'password'          => Hash::make($plainPassword),
                'role'              => 'staff', 
                'status'            => 'active',
                'is_agree'          => true,
                'email_verified_at' => $request->boolean('verify_email_now') ? now() : null, // <--- Handles manual verification flag
            ]);

            // 4. Create Staff record (operational role linkage)
            $newStaff = Staff::create([
                'id'           => (string) Str::ulid(),
                'user_id'      => $newUser->id,
                'user_mgnt_id' => $currentMgntId, 
                'phone'        => $data['phone'] ?? null,
                'role'         => $data['role'], 
                'is_active'    => true,
            ]);

            // 5. 👇 ASSIGN SPATIE ROLE & TEAM CONTEXT
            // Find the user ID of the owner/agency that owns this management account
            // Set Spatie's team context if you use teams (or leave as needed)
            // app(PermissionRegistrar::class)->...

            // Find the specific role created by this owner user
            $role = Role::where('name', $data['role'])
                ->where('guard_name', 'web')
                ->where('team_id', $ownerUserId)
                ->first();

            // Fallback to a global role (where user_id is null) if a custom one isn't found
            if (!$role) {
                $role = Role::where('name', $data['role'])
                    ->where('guard_name', 'web')
                    ->whereNull('team_id')
                    ->firstOrFail();
            }

            // Assign the found role instance directly to the new user
            app(PermissionRegistrar::class)->setPermissionsTeamId($ownerUserId);
            $newUser->assignRole($role);

            DB::commit();

            $successMessage = 'Staff created successfully!';
            if (HubMode::enabled()) {
                try {
                    app(HubInvitationService::class)->invite($newUser);
                    $successMessage = 'Staff created. They will get an email to set their Anysio password.';
                } catch (HubException $e) {
                    $successMessage = 'Staff created, but the invitation email could not be sent: '.$e->getMessage();
                }
            }

            if ($request->expectsJson()) {
                session()->flash('success', $successMessage);
                return response()->json(['message' => $successMessage, 'staff' => [
                    'id' => $newStaff->id, 'name' => $newUser->name, 'email' => $newUser->email, 'role' => $newStaff->role,
                    'management_user_id' => $ownerUserId,
                ]], 201);
            }
            // 5. Return and flash success session data
            return redirect()->route('admin.staff.index')->with('success', $successMessage);

        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->expectsJson()) return response()->json(['message' => 'Unable to create staff. Please try again.'], 500);
            return back()
                ->withErrors(['error' => 'Failed to create staff: ' . $e->getMessage()])
                ->withInput();
        }
    }

    /**
     * Display staff details.
     */
    public function show(string $id)
    {
        if (Gate::denies('super-admin') && Gate::denies('staff.show')) {
            return view('errors.403');
        }

        $user = get_effective_user();
        $currentMgntId = $user->user_management->id ?? null;

        $staff = Staff::with(['user', 'user_management.user'])
            ->where('user_mgnt_id', $currentMgntId)
            ->findOrFail($id);

        return view('adminSide.userManagement.staff.details', compact('staff'));
    }

    /**
     * Show edit form.
     */
    public function edit(string $id)
    {
        if (Gate::denies('super-admin') && Gate::denies('staff.edit')) {
            return view('errors.403');
        }

        $user = get_effective_user();

        $staff = Staff::with(['user', 'user_management'])
            ->when($user->role !== 'admin' && !Gate::allows('super-admin'), function ($q) use ($user) {
                $currentMgntId = optional($user->user_management)->id;
                abort_unless($currentMgntId, 403, 'Management profile not found.');
                $q->where('user_mgnt_id', $currentMgntId);
            })
            ->where(function ($query) use ($id) {
                $query->where('id', $id)->orWhere('user_id', $id);
            })
            ->firstOrFail();

        $managementList = [];
        if ($user->role === 'admin' || Gate::allows('super-admin')) {
            $managementList = UserManagement::with('user')->get();
        }

        // Fetch all roles globally
        $roles = Role::where('team_id', $staff->user_management->user_id)->get();

        return view('adminSide.userManagement.staff.edit', compact('staff', 'managementList', 'roles'));
    }

    /**
     * Update staff & user data.
     */
    public function update(Request $request, string $id)
    {
        if (Gate::denies('super-admin') && Gate::denies('staff.edit')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        $currentUser = get_effective_user();

        // Find staff record with admin override capability
        $staff = Staff::with(['user', 'user_management'])
            ->when($currentUser->role !== 'admin' && !Gate::allows('super-admin'), function ($q) use ($currentUser) {
                $currentMgntId = optional($currentUser->user_management)->id;
                abort_unless($currentMgntId, 403, 'Management profile not found.');
                $q->where('user_mgnt_id', $currentMgntId);
            })
            ->where(function ($query) use ($id) {
                $query->where('id', $id)->orWhere('user_id', $id);
            })
            ->firstOrFail();

        $user = $staff->user;

        // Validate request inputs (including role validation scoped to the team)
        $data = $request->validate([
            'name'         => 'required|string|max:255',
            'email'        => 'required|email|unique:users,email,' . $user->id,
            'phone'        => 'nullable|string|regex:/^[0-9]+$/|max:20',
            'role'         => 'required|string',
            'is_active'    => 'required|in:0,1',
            'verify_email' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($request, $user, $staff, $data) {
            // 1. Prepare User update data
            $userData = [
                'name'   => $request->name,
                'email'  => $request->email,
                // Inactive staff cannot sign in; the login and EnsureAccountIsActive check users.status.
                'status' => $request->boolean('is_active') ? 'active' : 'inactive',
            ];

            // Handle Email Verification update
            if ($request->has('verify_email')) {
                $userData['email_verified_at'] = $user->email_verified_at ?? now();
            } else {
                $userData['email_verified_at'] = null;
            }

            if ($user->email !== $request->email && !$request->has('verify_email')) {
                $userData['email_verified_at'] = null;
            }

            $user->update($userData);

            // 2. Determine the correct Team ID based on the staff's management profile (works for both Admin and Owners)
            $teamId = optional($staff->user_management)->user_id ?? $staff->user_mgnt_id;

            if ($teamId) {
                // Set Spatie's active team context to the staff's boss team ID
                app(PermissionRegistrar::class)->setPermissionsTeamId($teamId);

                // Find the role by NAME instead of ID, scoped to this team
                $role = Role::where('name', $request->role)
                    ->where('team_id', $teamId)
                    ->firstOrFail();

                // Sync the Spatie Role model instance safely
                $user->syncRoles([$role]);
            }

            // 3. Update Staff record with the role name and status
            $staff->update([
                'role'      => $request->role, // Stores the role name
                'is_active' => $request->is_active,
                'phone'     => array_key_exists('phone', $data) ? $data['phone'] : $staff->phone,
            ]);
        });

        return redirect()->route('admin.staff.index')->with('success', 'Staff updated successfully.');
    }

    /**
     * Remove staff and user.
     */
    public function destroy($id)
    {
        if (Gate::denies('super-admin') && Gate::denies('staff.delete')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }

        $user = get_effective_user();
        $currentMgntId = $user->user_management->id ?? null;

        try {
            DB::transaction(function () use ($id, $currentMgntId) {
                $staff = Staff::where('user_mgnt_id', $currentMgntId)->findOrFail($id);
                $user = $staff->user;

                // 先删 staff 记录
                $staff->delete();
                // 再删 user 账号
                if ($user) {
                    $user->delete();
                }
            });

            return redirect()->route('admin.staff.index')
                             ->with('success', 'Staff deleted successfully.');

        } catch (\Exception $e) {
            return redirect()->back()
                             ->with('error', 'Error: ' . $e->getMessage());
        }
    }
}
