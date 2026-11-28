@php($inputs = array_values(array_filter((array) old('lines', []), 'is_array')) ?: [[]])
<div data-line-editor>
    <div data-lines>
        @foreach($inputs as $index => $lineInput)
            @include('admin.business.inventory.line-fields')
        @endforeach
    </div>
    <template data-line-template>
        @include('admin.business.inventory.line-fields', ['index' => '__index__', 'lineInput' => []])
    </template>
    <button class="btn btn-sm btn-outline-primary mt-2" type="button" data-add-line>Add line</button>
</div>
@once
    @push('scripts')
        <script>
            document.querySelectorAll('[data-line-editor]').forEach(editor => {
                const lines = editor.querySelector('[data-lines]');
                const template = editor.querySelector('[data-line-template]');
                let index = lines.children.length;
                editor.addEventListener('click', event => {
                    if (event.target.matches('[data-add-line]') && lines.children.length < 100) {
                        const fragment = template.content.cloneNode(true);
                        fragment.querySelectorAll('[name]').forEach(input => {
                            input.name = input.name.replace('__index__', index);
                        });
                        index += 1;
                        lines.append(fragment);
                        lines.lastElementChild.querySelector('select').focus();
                    }
                    if (event.target.matches('[data-remove-line]') && lines.children.length > 1) {
                        event.target.closest('[data-line]').remove();
                        editor.querySelector('[data-add-line]').focus();
                    }
                });
            });
        </script>
    @endpush
@endonce
