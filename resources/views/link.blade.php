@extends('action-otp::layout')

@section('title', __('action-otp::action-otp.ui.link_title'))

@section('content')
    <h1>{{ __('action-otp::action-otp.ui.link_title') }}</h1>
    <p>{{ __('action-otp::action-otp.ui.link_intro') }}</p>

    @error('code') <p role="alert">{{ $message }}</p> @enderror

    <form method="POST" action="{{ $url }}">
        @csrf
        <button type="submit">{{ __('action-otp::action-otp.ui.link_button') }}</button>
    </form>
@endsection
