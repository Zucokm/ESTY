<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OrderController extends Controller
{
    /**
     * Display a listing of all customer orders.
     */
    public function index()
    {
        $orders = Order::with(['user', 'items.product.images', 'items.variant', 'returnRequest'])->latest()->get();

        return Inertia::render('Admin/Orders/Index', [
            'orders' => $orders
        ]);
    }

    /**
     * Update the status of a specific order.
     */
    public function updateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => 'required|string|in:pending,processing,packing,shipping,delivered,completed,cancelled,returned,refunded,return_requested'
        ]);

        $newStatus = $validated['status'];

        $order = DB::transaction(function () use ($id, $newStatus) {
            $order = Order::with(['items', 'user'])->lockForUpdate()->findOrFail($id);
            $oldStatus = $order->status;

            if ($oldStatus === $newStatus) {
                return $order;
            }

            $restoreStatuses = ['cancelled', 'returned', 'refunded'];

            // Restore stock & coupon usage when transitioning from active to cancelled/returned/refunded
            if (!in_array($oldStatus, $restoreStatuses, true) && in_array($newStatus, $restoreStatuses, true)) {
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
            // Validate & re-deduct stock when reactivating a cancelled/returned/refunded order
            elseif (in_array($oldStatus, $restoreStatuses, true) && !in_array($newStatus, $restoreStatuses, true)) {
                $lockedVariants = [];
                foreach ($order->items as $item) {
                    $variant = ProductVariant::lockForUpdate()->find($item->variant_id);
                    if (!$variant) {
                        continue;
                    }
                    if ($variant->stock_quantity < $item->quantity) {
                        throw ValidationException::withMessages([
                            'status' => "Insufficient stock to reactivate order for variant {$variant->sku}. Only {$variant->stock_quantity} remaining."
                        ]);
                    }
                    $lockedVariants[$item->variant_id] = $variant;
                }

                foreach ($order->items as $item) {
                    if (isset($lockedVariants[$item->variant_id])) {
                        $lockedVariants[$item->variant_id]->decrement('stock_quantity', $item->quantity);
                    }
                }

                if ($order->coupon_id) {
                    Coupon::where('id', $order->coupon_id)
                        ->lockForUpdate()
                        ->increment('times_used');
                }
            }

            $order->update([
                'delivered_at' => $newStatus === 'delivered' ? now() : $order->delivered_at,
                'status' => $newStatus,
            ]);

            return $order;
        });

        if ($newStatus === 'shipping' && $order->user) {
            try {
                \Illuminate\Support\Facades\Mail::to($order->user)->send(new \App\Mail\OrderShipped($order));
            } catch (\Exception $e) {
                Log::warning('Failed to send order shipped email', [
                    'order_id' => $order->id,
                    'user_id' => $order->user_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return redirect()->back()->with('success', 'Order status updated successfully.');
    }
}
