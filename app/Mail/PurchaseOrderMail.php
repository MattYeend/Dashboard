<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\PurchaseOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class PurchaseOrderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * The number of times the queued email may be attempted.
     */
    public int $tries = 3;

    /**
     * Create a new message instance.
     */
    public function __construct(public readonly PurchaseOrder $order)
    {
        $this->afterCommit();
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Purchase order '.$this->order->po_number,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'mail.purchase-order',
            with: ['order' => $this->order->loadMissing(['purchaseOrderItems', 'supplier'])],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn (): string => Pdf::loadView('mail.purchase-order', [
                    'order' => $this->order->loadMissing(['purchaseOrderItems', 'supplier']),
                ])->output(),
                Str::slug((string) $this->order->po_number).'.pdf',
            )->withMime('application/pdf'),
        ];
    }
}
