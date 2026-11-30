<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Paid order needs review</title>
  @include('emails.partials.styles')
</head>
<body>
  <div class="email-wrap">
    <div class="email-body">
      <div class="email-header"><strong style="color:#765b3d;font-size:18px">BlessedStores</strong></div>
      <div class="email-content">
        <span class="success">Payment received</span>
        <h1>Paid order needs review</h1>
        @if(data_get($payment->provider_metadata, 'reconciliation_required'))
          <p>A customer has completed payment after the stock reservation expired. Available stock could not be confirmed, so this order needs stock reconciliation before fulfillment.</p>
        @else
          <p>A customer has completed payment. Please review the order and take the necessary next steps.</p>
        @endif
        <div class="order">
          <strong>Order {{ $order->order_id }}</strong>
          <table class="items" role="presentation">
            @foreach($order->storeOrders as $storeOrder)
              @foreach($storeOrder->orderItems as $item)
                <tr>
                  <td>{{ $item->product_name }}@if($item->variant_name) — {{ $item->variant_name }}@endif × {{ $item->quantity }} <span style="color:#777">({{ $storeOrder->store_name }})</span></td>
                  <td>{{ $order->currency }} {{ number_format((float) $item->line_subtotal, 2) }}</td>
                </tr>
              @endforeach
            @endforeach
            <tr><td class="total">Order total</td><td class="total">{{ $order->currency }} {{ number_format((float) $order->total_payable, 2) }}</td></tr>
          </table>
          <p style="margin:14px 0 0;font-size:13px">Customer: {{ $order->customer_name }}<br>Email: {{ $order->customer_email }}<br>Payment reference: {{ $payment->paystack_reference }}</p>
        </div>
        <p>Please open the BlessedStores admin dashboard and review order <strong>{{ $order->order_id }}</strong>.</p>
      </div>
      <div class="email-footer">© {{ date('Y') }} BlessedStores</div>
    </div>
  </div>
</body>
</html>
