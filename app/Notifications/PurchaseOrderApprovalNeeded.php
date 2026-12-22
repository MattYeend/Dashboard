<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class PurchaseOrderApprovalNeeded extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly int $purchaseOrderId,
        private readonly string $poNumber,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'purchase_order_id' => $this->purchaseOrderId,
            'po_number' => $this->poNumber,
            'message' => "Purchase order {$this->poNumber} needs your approval before it can be sent.",
        ];
    }
}
