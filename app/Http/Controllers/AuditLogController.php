<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** Platform super admin only (routes/auditLogRoute.php). */
class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        // The recorded values are left out: they are sent only after the password is confirmed (details()).
        $logs = AuditLog::select(['id', 'user_id', 'event', 'auditable_type', 'auditable_id', 'created_at'])
                ->with(['user', 'auditable'])
                ->latest()
                ->paginate(10)
                ->withQueryString();

        return view('adminSide.auditLog.index', compact('logs'));
    }

    /** The before and after values of one entry, once the super admin confirms their password. */
    public function details(Request $request, AuditLog $auditLog): JsonResponse
    {
        $password = $request->input('password');
        if (!is_string($password) || !Hash::check($password, (string) $request->user()->password)) {
            return response()->json(['message' => 'Invalid password'], 422);
        }

        return response()->json(['old' => $auditLog->old_values, 'new' => $auditLog->new_values])
            ->header('Cache-Control', 'no-store, private');
    }
}
