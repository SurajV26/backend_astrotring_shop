<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class StoreInvoiceSequence
{
    // Reserve a number in the same transaction as the order.
    public function reserve(): int
    {
        $counter = DB::table('store_invoice_sequences')->where('id', 1);
        $record = $counter->lockForUpdate()->first();
        if (!$record) {
            throw new RuntimeException('Store invoice sequence is unavailable.');
        }

        // Reconcile a stale counter with invoices already present in orders.
        // This locking read sees committed rows even when checkout has already
        // performed ordinary reads inside a MySQL repeatable-read transaction.
        $latestOrderSequence = (int) DB::table('orders')
            ->whereNotNull('invoice_sequence')
            ->orderByDesc('invoice_sequence')
            ->lockForUpdate()
            ->value('invoice_sequence');

        $number = max(
            (int) $record->next_number,
            (int) config('services.store_invoice_start', 1),
            $latestOrderSequence + 1
        );
        $counter->update(['next_number' => $number + 1]);

        return $number;
    }
}
