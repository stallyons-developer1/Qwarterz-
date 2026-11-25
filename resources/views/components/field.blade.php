@props(['name', 'label', 'type' => 'text', 'value' => null, 'bag' => 'default', 'hint' => null])
@php
    $id = $attributes->get('id', 'f-'.$name);
    $error = $errors->getBag($bag)->first($name);
@endphp
<div>
    <label for="{{ $id }}" class="qz-label">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
           @if ($type !== 'password' && $type !== 'file') value="{{ old($name, $value) }}" @endif
           @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
           {{ $attributes->except('id')->merge(['class' => 'qz-input']) }}>
    @if ($hint)
        <p class="mt-1 text-xs text-slate-400">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="qz-error">{{ $error }}</p>
    @endif
</div>
