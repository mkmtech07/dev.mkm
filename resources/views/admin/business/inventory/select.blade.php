@php($selected = old($field, $default ?? ''))
<label class="form-label" for="{{ $field }}">{{ $label }}</label>
<select class="form-select" id="{{ $field }}" name="{{ $field }}" @required(!($optional ?? false))>
    <option value="">{{ $placeholder ?? 'Select' }}</option>
    @foreach($options as $value => $text)
        <option value="{{ $value }}" @selected(is_scalar($selected) && (string) $selected === (string) $value)>{{ $text }}</option>
    @endforeach
</select>
