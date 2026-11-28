@extends('shop.support.layout')
@section('support')
    <h1>My Support</h1>
    @if($enabled)
        <section class="panel">
            <h2>Open a ticket</h2>
            <form action="{{ route('shop.support.store', $store->slug) }}" method="post" enctype="multipart/form-data" class="form-stack">
                @csrf
                <input type="hidden" name="request_key" value="{{ old('request_key', $key) }}">
                <label>Category <select name="category_id" required>
                    <option value="">Choose a category</option>
                    @foreach($categories as $id => $label)<option value="{{ $id }}" @selected(old('category_id') == $id)>{{ $label }}</option>@endforeach
                </select></label>
                <label>Subject <input name="subject" maxlength="160" value="{{ old('subject') }}" required></label>
                <label>How can we help? <textarea name="description" rows="5" maxlength="6000" required>{{ old('description') }}</textarea></label>
                <label>Related order (optional) <select name="order_number">
                    <option value="">Choose one of your orders</option>
                    @foreach($orders as $order)<option value="{{ $order->number }}" @selected(old('order_number') === $order->number)>{{ $order->number }}</option>@endforeach
                </select></label>
                <label>Attachment (optional, up to 4 MB) <input type="file" name="attachment" accept="image/jpeg,image/png,application/pdf"></label>
                <button type="submit" class="button">Open ticket</button>
            </form>
            @include('shop.support.pager', ['paginator' => $orders, 'label' => 'Eligible order pages'])
        </section>
    @else
        <p>New tickets are currently unavailable. You can review your existing tickets here.</p>
    @endif
    <section class="panel">
        <h2>My tickets</h2>
        <ul class="orders">
            @forelse($rows as $row)
                <li><a href="{{ route('shop.support.show', [$store->slug, $row->id]) }}">{{ $row->subject }} · {{ $row->reference }}</a><span>{{ \App\Services\Crm\SupportTickets::label($row->status) }}</span></li>
            @empty<li>You have no support tickets.</li>@endforelse
        </ul>
        @include('shop.support.pager', ['paginator' => $rows, 'label' => 'Ticket pages'])
    </section>
@endsection
