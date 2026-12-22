<?php

namespace App\Http\Controllers;

use App\Traits\RoleBasedDataTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\NotificationRecipient;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;

class NotificationController extends Controller
{
    use RoleBasedDataTrait;
    public function index()
    {
        // 获取当前用户最近的通知，包含已读状态
        return NotificationRecipient::where('user_id', Auth::id())
            ->with('notification')
            ->latest()
            ->get()
            ->map(fn($r) => [
                'id'      => $r->id,
                'title'   => $r->notification->title,
                'type'    => $r->notification->type,
                'data'    => $this->displayData($r),
                'time'    => $r->created_at->diffForHumans(),
                'is_read' => !is_null($r->read_at), // 明确返回已读状态
            ]);
    }

    // 2. 标记某条通知已读
    private function displayData(NotificationRecipient $recipient): array
    {
        $notification = $recipient->notification;
        $data = $notification->data ?? [];
        $tenant = Auth::user()->role === \App\Models\User::ROLE_TENANT;
        if (in_array($notification->type, Notification::CUSTOMER_SERVICE_TYPES, true)) {
            if (filled($data['message_preview'] ?? null)) $data['details'] = $data['message_preview'];
            if (!empty($data['id'])) $data['url'] = route(($tenant ? 'tenants.customerService' : 'admin.maintenance').'.index', ['ticket' => $data['id']], false);
        } elseif (in_array($notification->type, ['lease_created', 'lease_pending_renewal', 'lease_pending_renewal_notice'], true) && !empty($data['id'])) {
            $data['url'] = route($tenant ? 'tenants.leases.show' : 'admin.leases.show', ['lease' => $data['id']], false);
        } elseif (in_array($notification->type, ['invoice_received', 'invoice_generated'], true) && !empty($data['id'])) {
            $data['url'] = $tenant ? route('tenants.invoices.index', [], false) : route('admin.invoices.show', ['invoice' => $data['id']], false);
        } elseif ($notification->type === 'payment_reminder') {
            $data['url'] = route('tenants.invoices.index', [], false);
        }
        return $data;
    }

    public function markAllAsRead(Request $request)
    {
        $updated = NotificationRecipient::where('user_id', $request->user()->id)
            ->whereHas('notification', fn ($query) => $query->whereNotIn('type', Notification::CUSTOMER_SERVICE_TYPES))
            ->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['success' => true, 'updated' => $updated]);
    }

    public function markAsRead(Request $request, $id)
    {
        $recipient = NotificationRecipient::where('user_id', $request->user()->id)->findOrFail($id);

        if (in_array($recipient->notification->type, Notification::CUSTOMER_SERVICE_TYPES, true)) {
            return response()->json(['success' => false, 'message' => 'Read this message in customer service.'], 409);
        }
        
        // 强制打印日志看看
        Log::info("Attempting to update read_at for ID: {$id}");
        
        $updated = $recipient->update(['read_at' => now()]);
        
        Log::info("Update result: " . ($updated ? 'Success' : 'Failed'));

        return response()->json(['success' => $updated]);
    }
}
