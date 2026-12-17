<?php

namespace App\Domains\Dispatch\Commands;

use Illuminate\Console\Command;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Domains\Comms\Services\NotificationService;

class ProcessLowStockInventory extends Command
{
    protected $signature = 'inventory:check-low-stock';
    protected $description = 'Draft purchase orders and alert admins for low-stock inventory items';

    public function handle(NotificationService $notificationService)
    {
        $this->info('Running low stock inventory cron...');

        $items = InventoryItem::all();
        foreach ($items as $item) {
            if ($item->quantity > $item->minimum_threshold) {
                continue;
            }

            $existingPo = PurchaseOrder::where('item_id', $item->id)
                ->whereIn('status', ['draft', 'ordered'])
                ->first();

            if (!$existingPo) {
                $suggestedQuantity = max($item->minimum_threshold * 2, 10);

                PurchaseOrder::create([
                    'tenant_id' => $item->tenant_id,
                    'item_id' => $item->id,
                    'quantity' => $suggestedQuantity,
                    'status' => 'draft',
                ]);

                $admins = User::where('tenant_id', $item->tenant_id)
                    ->where('role', 'SUPER_ADMIN')
                    ->get();

                foreach ($admins as $admin) {
                    $notificationService->sendEmail(
                        $admin->email,
                        "Low Stock Alert: {$item->name}",
                        "The inventory for {$item->name} (SKU: {$item->sku}) has fallen to {$item->quantity}. A draft purchase order for {$suggestedQuantity} units has been created."
                    );
                }
            }
        }

        return 0;
    }
}
