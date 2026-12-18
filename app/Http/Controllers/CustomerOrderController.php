<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CustomerOrderController extends Controller
{
    /**
     * Display customer order history.
     */
    public function index()
    {
        $orders = Order::where('user_id', Auth::id())
            ->with(['items.product.images', 'items.variant', 'returnRequest.messages'])
            ->latest()
            ->get();

        // Append cancellation properties on backend to avoid timezone/clock mismatch bugs
        $orders->each(function ($order) {
            $minutesPassed = $order->created_at->diffInMinutes(now());
            $order->is_cancellable = $order->status === 'pending' && $minutesPassed <= 30;
            $order->cancellation_minutes_remaining = max(0, 30 - $minutesPassed);
        });

        return Inertia::render('Orders/Index', [
            'orders' => $orders
        ]);
    }

    /**
     * Cancel a pending order and restore inventory stock.
     */
    public function cancel($id)
    {
        return DB::transaction(function () use ($id) {
            $order = Order::where('user_id', Auth::id())
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->status !== 'pending') {
                throw ValidationException::withMessages([
                    'order' => 'Only pending orders can be cancelled.'
                ]);
            }

            // Enforce 30-minute time limit for cancellation
            if ($order->created_at->diffInMinutes(now()) > 30) {
                throw ValidationException::withMessages([
                    'order' => 'Orders can only be cancelled within 30 minutes of placement.'
                ]);
            }

            $order->update(['status' => 'cancelled']);

            // Restore stock levels for each item
            foreach ($order->items as $item) {
                $variant = ProductVariant::lockForUpdate()->find($item->variant_id);
                if ($variant) {
                    $variant->increment('stock_quantity', $item->quantity);
                }
            }

            // Restore coupon usage count if a coupon was applied
            if ($order->coupon_id) {
                \App\Models\Coupon::where('id', $order->coupon_id)
                    ->where('times_used', '>', 0)
                    ->lockForUpdate()
                    ->decrement('times_used');
            }

            return redirect()->back()->with('success', 'Order cancelled and stock restored successfully.');
        });
    }
}
