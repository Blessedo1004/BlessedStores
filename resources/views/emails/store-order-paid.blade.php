<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>New paid order</title>
  @include('emails.partials.styles')
</head>
<body>
  <div class="email-wrap">
    <div class="email-body">
      <div class="email-header"><strong style="color:#765b3d;font-size:18px">BlessedStores</strong></div>
      <div class="email-content">
        <span class="success">Payment confirmed</span>
        <h1>New order for {{ $storeName }}</h1>
        @if($reconciliationRequired)
          <p>Payment was received for this order, but stock availability needs administrative review before fulfillment.</p>
        @else
          <p>A customer has paid for an order that includes your products. BlessedStores support will coordinate fulfillment.</p>
        @endif
        <div class="order">
          <strong>Order {{ $orderReference }}</strong>
          <table class="items" role="presentation">
            @foreach($items as $item)
              <tr>
                <td>{{ $item['name'] }}@if($item['variant']) — {{ $item['variant'] }}@endif × {{ $item['quantity'] }}</td>
                <td>{{ $currency }} {{ number_format((float) $item['line_subtotal'], 2) }}</td>
              </tr>
            @endforeach
            <tr><td class="total">Your product subtotal</td><td class="total">{{ $currency }} {{ number_format((float) $storeSubtotal, 2) }}</td></tr>
          </table>
        </div>
        <p>Our support team will contact you about the next steps for preparing your items.</p>
      </div>
      <div class="email-footer">© {{ date('Y') }} BlessedStores</div>
    </div>
  </div>
</body>
</html>
