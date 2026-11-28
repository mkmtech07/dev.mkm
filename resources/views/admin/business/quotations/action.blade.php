<form method="POST" action="{{ route('admin.business.quotations.action', [$tenant, $quote, $action]) }}" class="{{ $formClass ?? '' }}">
    @csrf
    <input type="hidden" name="branch_id" value="{{ $quote->branch_id }}">
    @if($action === 'finalize')<input type="hidden" name="version" value="{{ $quote->version }}">@endif
    @if(in_array($action, ['duplicate', 'revise'], true))<input type="hidden" name="draft_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">@endif
    @if($action === 'send')
        <label class="form-label d-block">Recipient (optional)<input class="form-control" name="recipient" maxlength="160"></label>
        <label class="form-label d-block">Communication reference (optional)<input class="form-control" name="reference" maxlength="160"></label>
    @endif
    @if($action === 'accept')
        <p class="small text-secondary">Record an acceptance received outside MKM Suite.</p>
        <label class="form-label d-block">Decision reference (optional)<input class="form-control" name="reference" maxlength="160"></label>
    @endif
    @if(in_array($action, ['cancel', 'reject', 'revise'], true))
        <label class="form-label d-block">Reason<input class="form-control" name="reason" maxlength="500" required></label>
    @endif
    <button class="btn {{ $style ?? 'btn-outline-primary' }}">{{ $label }}</button>
</form>
