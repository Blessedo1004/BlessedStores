<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Order update</title>
  @include('emails.partials.styles')
</head>
<body><div class="email-wrap"><div class="email-body">
  <div class="email-header"><strong style="color:#765b3d;font-size:18px">BlessedStores</strong></div>
  <div class="email-content">
    <span class="success">Order update</span>
    <h1>Your order is {{ $status }}.</h1>
    <p>Hello {{ $order->customer_name }}, your BlessedStores order has been marked as <strong>{{ $status }}</strong>.</p>
    <div class="order"><strong>Order {{ $order->order_id }}</strong><table class="items" role="presentation">
      @foreach($order->storeOrders as $storeOrder)
        @foreach($storeOrder->orderItems as $item)
          <tr><td>{{ $item->product_name }}@if($item->variant_name) — {{ $item->variant_name }}@endif × {{ $item->quantity }}</td><td>{{ $order->currency }} {{ number_format((float) $item->line_subtotal, 2) }}</td></tr>
        @endforeach
      @endforeach
      <tr><td class="total">Order total</td><td class="total">{{ $order->currency }} {{ number_format((float) $order->total_payable, 2) }}</td></tr>
    </table></div>
    @if($status === 'processed')<p>Your order has been prepared and is ready for delivery or is in the delivery process.</p>@else<p>Your order has been marked as delivered. Thank you for shopping with BlessedStores.</p>@endif
    <p>You can use the tracking link below and your order ID to check the latest status.</p>
    <p><a class="cta" href="{{ route('track-order') }}">Track your order</a></p>
    <p class="hint">When prompted, enter order ID <strong>{{ $order->order_id }}</strong>.</p>
    <p>If you need help, please contact our support team.</p>
  </div><div class="email-footer">© {{ date('Y') }} BlessedStores</div>
</div></div></body></html>
