<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SaleService
{
    /**
     * Process and persist a new sale, enforcing all business rules.
     *
     * Business rules enforced:
     *  1. Only products with stock > 0 can be sold.
     *  2. Only services that are "available" (own flag + optional product dependency) can be sold.
     *  3. A product cannot be sold to more than 3 DISTINCT clients on the same day.
     *  4. daily_client_sequence = how many purchases this client has already made today + 1.
     *
     * @param  int    $clientId
     * @param  string $saleDate   ISO date string (Y-m-d)
     * @param  array  $items      [['item_type'=>'product|service','item_id'=>int,'quantity'=>int], ...]
     * @return Sale
     * @throws \Exception
     */
    public function createSale(int $clientId, string $saleDate, array $items): Sale
    {
        return DB::transaction(function () use ($clientId, $saleDate, $items) {

            // ── 1. Validate each item ─────────────────────────────────────────────
            foreach ($items as $item) {
                if ($item['item_type'] === 'product') {
                    $product = Product::find($item['item_id']);
                    if (!$product) {
                        throw new \Exception("Product #{$item['item_id']} not found.");
                    }
                    if ($product->stock <= 0) {
                        throw new \Exception("Product \"{$product->name}\" has no stock available.");
                    }
                    // Rule 3 – max 3 distinct clients per product per day
                    $distinctClients = SaleItem::where('item_type', 'product')
                        ->where('item_id', $product->id)
                        ->whereHas('sale', function ($q) use ($saleDate) {
                            $q->whereDate('sale_date', $saleDate);
                        })
                        ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
                        ->distinct()
                        ->count('sales.client_id');

                    if ($distinctClients >= 3) {
                        throw new \Exception(
                            "Product \"{$product->name}\" has already been sold to 3 different clients today."
                        );
                    }
                } else {
                    $service = Service::with('dependsOnProduct')->find($item['item_id']);
                    if (!$service) {
                        throw new \Exception("Service #{$item['item_id']} not found.");
                    }
                    if (!$service->isAvailable()) {
                        throw new \Exception("Service \"{$service->name}\" is not available.");
                    }
                }
            }

            // ── 2. Determine daily_client_sequence ───────────────────────────────
            $sequenceToday = Sale::where('client_id', $clientId)
                ->whereDate('sale_date', $saleDate)
                ->count();

            $dailyClientSequence = $sequenceToday + 1;

            // ── 3. Create the Sale record ─────────────────────────────────────────
            $sale = Sale::create([
                'client_id'             => $clientId,
                'sale_date'             => $saleDate,
                'daily_client_sequence' => $dailyClientSequence,
                'total'                 => 0,
            ]);

            // ── 4. Create SaleItems and update stock ──────────────────────────────
            $total = 0;

            foreach ($items as $item) {
                if ($item['item_type'] === 'product') {
                    $product = Product::find($item['item_id']);

                    if ($product->stock < $item['quantity']) {
                        throw new \Exception(
                            "Insufficient stock for product \"{$product->name}\". " .
                            "Available: {$product->stock}, requested: {$item['quantity']}."
                        );
                    }

                    $unitPrice = $product->price;

                    SaleItem::create([
                        'sale_id'    => $sale->id,
                        'item_type'  => 'product',
                        'item_id'    => $product->id,
                        'quantity'   => $item['quantity'],
                        'unit_price' => $unitPrice,
                    ]);

                    // Decrement stock
                    $product->decrement('stock', $item['quantity']);

                } else {
                    $service = Service::find($item['item_id']);
                    $unitPrice = $service->price;

                    SaleItem::create([
                        'sale_id'    => $sale->id,
                        'item_type'  => 'service',
                        'item_id'    => $service->id,
                        'quantity'   => $item['quantity'],
                        'unit_price' => $unitPrice,
                    ]);
                }

                $total += $unitPrice * $item['quantity'];
            }

            // ── 5. Update the sale total ──────────────────────────────────────────
            $sale->update(['total' => $total]);

            return $sale->load('client', 'items.itemable');
        });
    }
}
