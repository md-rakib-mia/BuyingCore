@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'required' => false,
    'help' => null,
    'id' => null,
])

@php
    $fieldId = $id ?? 'f-'.str_replace(['[', ']', '.'], '-', $name);
    // Passwords are never echoed back to the browser, even after validation errors.
    $current =$type === 'password' ? '' : old($name,$value);
    $dotName = trim(str_replace(['[', ']'], ['.', ''],$name), '.');
    $hasError =$errors->has($dotName);$describedBy = trim(($hasError ? $fieldId.'-error ' : '').($help ? $fieldId.'-help' : ''));
@endphp

<div class="mb-3">
    <label for="{{ $fieldId }}" class="form-label {{ $required ? 'required' : '' }}">{{ $label }}</label>

    @if ($type === 'textarea')
        <textarea id="{{ $fieldId }}" name="{{ $name }}" rows="{{ $attributes->get('rows', 3) }}"
            {{ $attributes->except('rows')->merge(['class' => 'form-control'.($hasError ? ' is-invalid' : '')]) }}
            @if ($hasError) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @required($required)>{{$current }}</textarea>

    @elseif ($type === 'password')
        <div class="input-group">
            <input id="{{ $fieldId }}" type="password" name="{{ $name }}" value=""
                {{ $attributes->merge(['class' => 'form-control'.($hasError ? ' is-invalid' : '')]) }}
                @if ($hasError) aria-invalid="true" @endif
                @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                @required($required)>
            <button type="button"
                    class="btn btn-outline-secondary"
                    data-password-toggle="{{ $fieldId }}"
                    aria-label="Show password"
                    aria-pressed="false"
                    title="Show or hide password">
                {{-- Eye icon (visible when password is hidden) --}}
                <svg data-eye-show xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                    <circle cx="12" cy="12" r="3"/>
                </svg>
                {{-- Eye-off icon (visible when password is shown) --}}
                <svg data-eye-hide class="d-none" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                    <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                    <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                    <line x1="2" x2="22" y1="2" y2="22"/>
                </svg>
            </button>
        </div>

    @else
        <input id="{{ $fieldId }}" type="{{ $type }}" name="{{ $name }}" value="{{ $current }}"
            {{ $attributes->merge(['class' => 'form-control'.($hasError ? ' is-invalid' : '')]) }}
            @if ($hasError) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @required($required)>
    @endif

    @error($dotName)
        <div class="invalid-feedback d-block" id="{{ $fieldId }}-error">{{ $message }}</div>
    @enderror

    @if ($help)
        <div class="form-text" id="{{ $fieldId }}-help">{{ $help }}</div>
    @endif
</div>