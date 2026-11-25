@props(['countries', 'value' => null, 'bag' => 'default'])
@php $error = $errors->getBag($bag)->first('country'); @endphp
<div>
    <label for="f-country" class="qz-label">Country <span class="font-semibold text-slate-400">(for national ranking)</span></label>
    <select id="f-country" name="country" class="qz-input" @if ($error) aria-invalid="true" @endif>
        <option value="">Choose your country</option>
        @foreach ($countries as $code => $name)
            <option value="{{ $code }}" @selected(old('country', $value) === $code)>{{ $name }}</option>
        @endforeach
    </select>
    @if ($error)
        <p class="qz-error">{{ $error }}</p>
    @endif
</div>
