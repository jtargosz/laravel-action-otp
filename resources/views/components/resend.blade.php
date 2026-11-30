<form method="POST" action="{{ $action }}" {{ $attributes }}>
    @csrf
    @foreach ($hiddenFields() as $field => $value)
    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
    @endforeach
    <button type="submit" id="{{ $id }}" data-seconds="{{ $seconds }}" data-label="{{ $label ?? __('action-otp::action-otp.ui.resend') }}" data-wait="{{ __('action-otp::action-otp.ui.resend_in') }}">{{ $label ?? __('action-otp::action-otp.ui.resend') }}</button>
</form>
@if ($seconds > 0)
<script @if ($nonce) nonce="{{ $nonce }}" @endif>
(function () {
    var button = document.getElementById(@js($id));
    if (!button) return;
    var left = parseInt(button.dataset.seconds, 10);
    var tick = function () {
        if (left <= 0) {
            button.disabled = false;
            button.textContent = button.dataset.label;
            return;
        }
        button.disabled = true;
        button.textContent = button.dataset.wait.replace(':seconds', left);
        left--;
        setTimeout(tick, 1000);
    };
    tick();
})();
</script>
@endif
