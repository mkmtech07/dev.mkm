@foreach($fields as $name => $field)
    @php([$label, $type, $value] = array_pad($field, 3, null))
    <label class="form-label col-md-4 mb-2">
        {{ $label }}
        @if(is_array($type))
            <select class="form-select" name="{{ $name }}">
                @foreach($type as $option => $caption)<option value="{{ $option }}" @selected((string) old($name, $value) === (string) $option)>{{ $caption }}</option>@endforeach
            </select>
        @elseif($type === 'textarea')
            <textarea class="form-control" name="{{ $name }}">{{ old($name, $value) }}</textarea>
        @elseif($type === 'file')
            <input class="form-control" type="file" name="{{ $name }}" accept=".pdf,.jpg,.jpeg,.png" required>
        @else
            <input class="form-control" type="{{ $type ?: 'text' }}" name="{{ $name }}" value="{{ old($name, $value) }}">
        @endif
    </label>
@endforeach
