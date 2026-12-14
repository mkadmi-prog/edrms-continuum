@extends('layouts.app')
@section('title', $type->exists ? __('Edit document type') : __('New document type'))
@section('content')
@php($fields = old('fields', $type->fieldDefinitions()))
@php($fields = array_pad($fields, count($fields) + 3, ['key' => '', 'label' => '', 'type' => 'text', 'required' => false]))
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('document-types.index') }}">{{ __('Document types') }}</a></div>
        <h1>{{ $type->exists ? $type->localized() : __('New document type') }} <x-norm key="doctypes" /></h1>
    </div>
</div>
<form method="post" action="{{ $type->exists ? route('document-types.update', $type) : route('document-types.store') }}" class="stack">
    @csrf
    @if ($type->exists) @method('put') @endif
    <div class="card stack">
        <div class="row">
            <div class="field"><label class="req" for="code">{{ __('Code') }}</label><input id="code" name="code" type="text" value="{{ old('code', $type->code) }}" required maxlength="30"></div>
            <div class="field"><label class="req" for="name_en">{{ __('Name (English)') }}</label><input id="name_en" name="name_en" type="text" value="{{ old('name_en', $type->name_en) }}" required></div>
            <div class="field"><label for="name_fr">{{ __('Name (French)') }}</label><input id="name_fr" name="name_fr" type="text" value="{{ old('name_fr', $type->name_fr) }}"></div>
            <div class="field"><label for="name_ar">{{ __('Name (Arabic)') }}</label><input id="name_ar" name="name_ar" type="text" dir="rtl" value="{{ old('name_ar', $type->name_ar) }}"></div>
        </div>
        <div class="field"><label for="description">{{ __('Description') }}</label><textarea id="description" name="description">{{ old('description', $type->description) }}</textarea></div>
        <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $type->is_active))> {{ __('Active (available at capture)') }}</label>
    </div>
    <div class="card">
        <h2>{{ __('Specific metadata') }} <x-norm key="metadata" /></h2>
        <p class="muted" style="font-size:.85rem">{{ __('Leave a label empty to remove a field. Three empty lines are always offered for new fields.') }}</p>
        <div class="table-wrap"><table>
            <thead><tr><th>{{ __('Label') }}</th><th>{{ __('Key') }}</th><th>{{ __('Type') }}</th><th>{{ __('Mandatory for declaration') }}</th></tr></thead>
            <tbody>
            @foreach ($fields as $i => $f)
                <tr>
                    <td><input type="text" name="fields[{{ $i }}][label]" value="{{ $f['label'] ?? '' }}"></td>
                    <td><input type="text" name="fields[{{ $i }}][key]" value="{{ $f['key'] ?? '' }}" placeholder="{{ __('automatic') }}"></td>
                    <td><select name="fields[{{ $i }}][type]">@foreach (\App\Models\DocumentType::FIELD_TYPES as $ft)<option value="{{ $ft }}" @selected(($f['type'] ?? 'text') === $ft)>{{ __($ft) }}</option>@endforeach</select></td>
                    <td><label class="check"><input type="checkbox" name="fields[{{ $i }}][required]" value="1" @checked(! empty($f['required']))> {{ __('yes') }}</label></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
    <div><button class="btn btn-primary">{{ __('Save') }}</button> <a class="btn" href="{{ route('document-types.index') }}">{{ __('Cancel') }}</a></div>
</form>
@endsection
