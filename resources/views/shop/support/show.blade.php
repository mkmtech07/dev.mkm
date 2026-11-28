@extends('shop.support.layout')
@section('support')
    <h1>{{ $ticket->subject }}</h1>
    <p>{{ $ticket->reference }} · {{ \App\Services\Crm\SupportTickets::label($ticket->status) }}</p>
    @unless(in_array($ticket->status, \App\Services\Crm\SupportTickets::FINISHED, true))
        <form class="panel form-stack" action="{{ route('shop.support.reply', [$store->slug, $ticket->id]) }}" method="post" enctype="multipart/form-data">
            @csrf
            <label>Reply <textarea name="body" rows="4" maxlength="6000" required>{{ old('body') }}</textarea></label>
            <label>Attachment (optional, up to 4 MB) <input type="file" name="attachment" accept="image/jpeg,image/png,application/pdf"></label>
            <button class="button">Send reply</button>
        </form>
    @endunless
    <section class="panel">
        <h2>Conversation</h2>
        @foreach($rows as $message)
            <article class="support-message">
                <h3>{{ ['opening' => 'Ticket opened', 'customer' => 'Your reply', 'public' => 'Support reply'][$message->kind] }}</h3>
                <p class="muted">{{ str_replace('T', ' ', \App\Services\Crm\CrmSales::local($message->created_at)) }} IST</p>
                <p class="support-body">{{ $message->body }}</p>
                @if($message->attachment)<a href="{{ route('shop.support.attachment', [$store->slug, $ticket->id, $message->id]) }}">Download attachment</a>@endif
            </article>
        @endforeach
        @include('shop.support.pager', ['paginator' => $rows, 'label' => 'Conversation pages'])
    </section>
@endsection
