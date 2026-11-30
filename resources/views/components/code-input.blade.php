@php($error = isset($errors) ? $errors->first($name) : null)
@php($error = $error === '' ? null : $error)
@if ($label !== '')
<label for="{{ $id }}">{{ $label ?? __('action-otp::action-otp.ui.code_label') }}</label>
@endif
<input {{ $attributes->merge($inputAttributes($error)) }}>
@if ($error !== null)
<p id="{{ $id }}-error" role="alert">{{ $error }}</p>
@endif
