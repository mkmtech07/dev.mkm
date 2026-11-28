@foreach(['terms' => 'Terms and conditions', 'payment_terms' => 'Payment terms', 'delivery_terms' => 'Delivery terms',
    'customer_notes' => 'Customer-facing notes', ...($includeInternal ? ['internal_notes' => 'Internal notes'] : [])] as $field => $label)
    <label class="col-md-6">
        {{ $label }}
        <textarea class="form-control" name="{{ $field }}" rows="3" maxlength="{{ \App\Services\Quotations\QuotationWorkflow::TEXT_LIMITS[$field] }}">{{ old($field, $values[$field] ?? null) }}</textarea>
    </label>
@endforeach
<label class="col-md-6">Authorized signatory<input class="form-control" name="signatory" maxlength="120" value="{{ old('signatory', $values['signatory'] ?? null) }}"></label>
