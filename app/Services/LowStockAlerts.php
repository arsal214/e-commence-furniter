<?php

namespace App\Services;

use App\Http\Controllers\Seller\ProductController;
use App\Models\Seller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Once a day, tells each seller which live listings are running out. */
class LowStockAlerts
{
    public function run(): int
    {
        $sent = 0;
        Seller::live()->with('user')->where(fn ($q) => $q->whereNull('low_stock_mailed_at')->orWhere('low_stock_mailed_at', '<', now()->subHours(20)))
            ->each(function (Seller $seller) use (&$sent) {
                $low = ProductController::lowStock($seller)->orderBy('stock')->limit(20)->get(['id', 'name', 'stock']);
                if ($low->isEmpty() || ! $seller->user?->email || ! $seller->wantsEmail('low_stock')) {
                    return;
                }
                $body = "These listings have {$seller->low_stock_at} or fewer left:\n\n"
                    . $low->map(fn ($p) => "- {$p->name} ({$p->stock} left)")->implode("\n")
                    . "\n\nRestock them in Seller Center: " . route('seller.products.index', ['status' => 'low']);
                try {
                    Mail::raw($body, fn ($m) => $m->to($seller->user->email)->subject('Low stock: ' . $low->count() . ' ' . str('listing')->plural($low->count())));
                    $seller->forceFill(['low_stock_mailed_at' => now()])->save();
                    $sent++;
                } catch (\Throwable $e) {
                    Log::warning("Low-stock email to seller {$seller->id} failed: " . $e->getMessage());
                }
            });

        return $sent;
    }
}
