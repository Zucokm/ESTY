<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /**
     * Prefix values that could be interpreted as spreadsheet formulas to prevent CSV injection.
     */
    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }

    public function exportOrders(Request $request)
    {
        $fileName = 'esty_sales_report_' . date('Y-m-d') . '.csv';

        $headers = [
            'Content-type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename={$fileName}",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $columns = [
            'Order ID',
            'Customer Name',
            'Email',
            'Total Amount (Ks)',
            'Payment Method',
            'Status',
            'Township',
            'Shipping Address',
            'Phone',
            'Date Placed',
        ];

        $callback = function () use ($columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            Order::with('user')->latest()->lazy(200)->each(function ($order) use ($file) {
                fputcsv($file, [
                    $this->sanitizeCsvCell('ESTY-' . $order->id),
                    $this->sanitizeCsvCell($order->user ? $order->user->name : 'Guest'),
                    $this->sanitizeCsvCell($order->user ? $order->user->email : '-'),
                    $this->sanitizeCsvCell($order->total_amount),
                    $this->sanitizeCsvCell($order->payment_method),
                    $this->sanitizeCsvCell($order->status),
                    $this->sanitizeCsvCell($order->township),
                    $this->sanitizeCsvCell($order->shipping_address),
                    $this->sanitizeCsvCell($order->phone),
                    $this->sanitizeCsvCell($order->created_at?->format('Y-m-d H:i:s')),
                ]);
            });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
