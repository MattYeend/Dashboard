<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <title>Purchase order {{ $order->po_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 6px; text-align: left; border-bottom: 1px solid #ccc; }
    </style>
</head>
<body>
    <h1>Purchase order {{ $order->po_number }}</h1>
    <p>Dear {{ $order->supplier->name }},</p>
    <p>Please find our purchase order below.</p>

    <table>
        <thead>
            <tr>
                <th>Item</th>
                <th>Quantity</th>
                <th>Unit price</th>
                <th>Line total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->purchaseOrderItems as $item)
                <tr>
                    <td>{{ $item->description }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td>£{{ number_format((float) $item->unit_price, 2) }}</td>
                    <td>£{{ number_format((float) $item->line_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p>
        Subtotal: £{{ number_format((float) $order->subtotal, 2) }}<br>
        Discount: £{{ number_format((float) $order->discount_amount, 2) }}<br>
        Tax: £{{ number_format((float) $order->tax_amount, 2) }}<br>
        <strong>Total: £{{ number_format((float) $order->total_amount, 2) }}</strong>
    </p>

    @if ($order->terms)
        <h2>Terms</h2>
        <p>{{ $order->terms }}</p>
    @endif

    <p>Kind regards,<br>{{ config('app.name') }}</p>
</body>
</html>