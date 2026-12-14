{{-- Metadata fields of every document type; only the selected type is shown and submitted. --}}
<div class="card stack" id="type-metadata">
    <h2>{{ __('Metadata of the document type') }} <x-norm key="doctypes" /></h2>
    <p class="muted" id="no-type-hint" style="font-size:.85rem">{{ __('Choose a document type to see its specific metadata.') }}</p>
    @foreach ($types as $t)
        <fieldset data-type="{{ $t->id }}" style="border:0;padding:0;margin:0" hidden disabled>
            <div class="row">
                @foreach ($t->fieldDefinitions() as $f)
                    @php($val = old('meta.'.$f['key'], $values[$f['key']] ?? null))
                    <div class="field" @if ($f['type'] === 'textarea') style="grid-column:1/-1" @endif>
                        <label class="{{ $f['required'] ? 'req' : '' }}" for="m-{{ $t->id }}-{{ $f['key'] }}">{{ $f['label'] }}</label>
                        @if ($f['type'] === 'textarea')
                            <textarea id="m-{{ $t->id }}-{{ $f['key'] }}" name="meta[{{ $f['key'] }}]">{{ $val }}</textarea>
                        @else
                            <input id="m-{{ $t->id }}-{{ $f['key'] }}" name="meta[{{ $f['key'] }}]" type="{{ $f['type'] === 'number' ? 'number' : ($f['type'] === 'date' ? 'date' : 'text') }}" @if ($f['type'] === 'number') step="any" @endif value="{{ $val }}">
                        @endif
                    </div>
                @endforeach
            </div>
            @if (collect($t->fieldDefinitions())->contains('required', true))
                <div class="hint">{{ __('* Mandatory before the document can be declared as a record.') }}</div>
            @endif
        </fieldset>
    @endforeach
</div>
<script>
(function () {
    var select = document.getElementById('document_type_id');
    function sync() {
        var any = false;
        document.querySelectorAll('#type-metadata fieldset[data-type]').forEach(function (fs) {
            var on = fs.getAttribute('data-type') === select.value;
            fs.hidden = !on; fs.disabled = !on; any = any || on;
        });
        document.getElementById('no-type-hint').hidden = any;
    }
    select.addEventListener('change', sync);
    sync();
})();
</script>
