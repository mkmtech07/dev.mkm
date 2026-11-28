<div class="row g-3">
    <div class="col-md-4">
        <label class="form-label" for="client_name">Client name</label>
        <input class="form-control @error('client_name') is-invalid @enderror" id="client_name" name="client_name" type="text" value="{{ old('client_name', $tenant->client_name) }}" maxlength="255">
        @error('client_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label class="form-label" for="client_email">Client email</label>
        <input class="form-control @error('client_email') is-invalid @enderror" id="client_email" name="client_email" type="email" value="{{ old('client_email', $tenant->client_email) }}" maxlength="255">
        @error('client_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label class="form-label" for="client_phone">Client phone</label>
        <input class="form-control @error('client_phone') is-invalid @enderror" id="client_phone" name="client_phone" type="tel" value="{{ old('client_phone', $tenant->client_phone) }}" maxlength="50">
        @error('client_phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
</div>
