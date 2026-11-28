<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Packing slip {{ $order->number }}</title></head>
<body>
<h1>Packing slip</h1>
<p>{{ $tenant->name }} · {{ $order->number }}</p>
<p>{{ $snapshot['shipping_name'] }} · {{ $snapshot['delivery']['name'] }} · {{ $snapshot['delivery']['phone'] }}</p>
<p>{{ $snapshot['document']['recipient']['delivery_address'] }}</p>
<table><thead><tr><th>Item</th><th>Quantity</th></tr></thead><tbody>
@foreach($snapshot['lines'] as $line)
    @if(!$line['is_shipping'])
        <tr><td>{{ $line['name'] }}</td><td>{{ \App\Services\Billing\BillingAmounts::format($line['quantity_milli'], 3) }}</td></tr>
    @endif
@endforeach
</tbody></table>
</body>
</html>
