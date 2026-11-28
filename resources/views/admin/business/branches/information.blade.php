<dl class="row mb-0">
    @foreach([
        'Code' => $branch->code,
        'Type' => $branch->type->label(),
        'Address' => $branch->address,
        'City' => $branch->city,
        'State' => $branch->state,
        'Country' => $branch->country,
        'Postal code' => $branch->postal_code,
        'Contact person' => $branch->contact_person,
        'Phone' => $branch->phone,
        'Email' => $branch->email,
    ] as $label => $value)
        <dt class="col-sm-4">{{ $label }}</dt>
        <dd class="col-sm-8 text-break">{{ filled($value) ? $value : '—' }}</dd>
    @endforeach
</dl>
