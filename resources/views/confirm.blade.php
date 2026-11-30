@extends('action-otp::layout')

@section('title', __('action-otp::action-otp.ui.confirm_title'))

@section('content')
    <h1>{{ __('action-otp::action-otp.ui.confirm_title') }}</h1>
    <p>{{ __('action-otp::action-otp.ui.confirm_intro') }}</p>

    @if (session('status'))
        <p class="otp-status" role="status">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ $submitUrl }}">
        @csrf
        <x-action-otp::code-input :action="\Jtargosz\ActionOtp\Actions\ConfirmSession::class" autofocus />
        <button type="submit">{{ __('action-otp::action-otp.ui.submit') }}</button>
    </form>

    <x-action-otp::resend :action="$resendUrl" class="otp-secondary" />

@endsection
