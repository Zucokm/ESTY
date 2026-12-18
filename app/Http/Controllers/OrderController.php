<?php

namespace App\Http\Controllers;

use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OrderController extends Controller
{
    protected OrderService $orderService;

    /**
     * Inject the OrderService.
     */
    public function __construct(OrderService $orderService)
    {
        $this->orderService = $orderService;
    }

    /**
     * Store a newly created order.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'shipping_address' => 'required|string|max:1000',
            'township' => 'required|string|max:100',

            'phone' => 'required|string|max:50',
            'payment_method' => 'nullable|string|in:cod,bank_transfer',
            'items' => 'required|array|min:1',
            'items.*.variant_id' => 'required|exists:product_variants,id',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'nullable|numeric|min:0',
            'coupon_code' => 'nullable|string|exists:coupons,code',
        ]);

        $order = $this->orderService->createOrder($validated, Auth::id());
        
        try {
            if (Auth::user()) {
                \Illuminate\Support\Facades\Mail::to(Auth::user())->send(new \App\Mail\OrderPlaced($order));
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning('Failed to send order confirmation email', [
                'order_id' => $order->id,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()->back()->with('success', 'Order processed successfully.');
    }
}
