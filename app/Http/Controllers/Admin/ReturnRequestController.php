<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\ReturnMessage;
use App\Models\ReturnRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReturnRequestController extends Controller
{
    public function index()
    {
        $requests = ReturnRequest::with(['order', 'user'])
            ->withCount(['messages as unread_count' => function ($q) {
                $q->where('is_admin', false)->where('is_read', false);
            }])
            ->latest()
            ->get();

        return Inertia::render('Admin/ReturnRequests/Index', [
            'returnRequests' => $requests
        ]);
    }

    public function show($id)
    {
        $returnRequest = ReturnRequest::with(['order.items.product.images', 'order.items.variant', 'user', 'messages.user'])
            ->findOrFail($id);

        ReturnMessage::where('return_request_id', $returnRequest->id)
            ->where('is_admin', false)
            ->update(['is_read' => true]);

        return Inertia::render('Admin/ReturnRequests/Show', [
            'returnRequest' => $returnRequest
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|string|in:pending,reviewing,approved,rejected,completed'
        ]);

        $newStatus = $validated['status'];

        DB::transaction(function () use ($id, $newStatus) {
            $returnRequest = ReturnRequest::lockForUpdate()->findOrFail($id);
            $order = Order::with('items')->lockForUpdate()->findOrFail($returnRequest->order_id);

            $restoreStatuses = ['cancelled', 'returned', 'refunded'];

            // If rejected, order status goes back to delivered
            if ($newStatus === 'rejected') {
                $order->update(['status' => 'delivered']);
            }

            // If completed (refunded), restore stock & coupon only if order wasn't already restored
            if ($newStatus === 'completed' && $returnRequest->status !== 'completed') {
                $alreadyRestored = in_array($order->status, $restoreStatuses, true);

                $order->update(['status' => 'refunded']);

                if (!$alreadyRestored) {
                    foreach ($order->items as $item) {
                        $variant = ProductVariant::lockForUpdate()->find($item->variant_id);
                        if ($variant) {
                            $variant->increment('stock_quantity', $item->quantity);
                        }
                    }

                    if ($order->coupon_id) {
                        Coupon::where('id', $order->coupon_id)
                            ->where('times_used', '>', 0)
                            ->lockForUpdate()
                            ->decrement('times_used');
                    }
                }
            }

            $returnRequest->update([
                'status' => $newStatus
            ]);
        });

        return redirect()->back()->with('success', 'Return request status updated.');
    }

    public function message(Request $request, $id)
    {
        $returnRequest = ReturnRequest::findOrFail($id);

        $validated = $request->validate([
            'message' => 'required|string|max:1000'
        ]);

        ReturnMessage::create([
            'return_request_id' => $returnRequest->id,
            'user_id' => Auth::id(),
            'is_admin' => true,
            'message' => $validated['message']
        ]);

        return redirect()->back()->with('success', 'Message sent.');
    }
}
