<?php

return [
    'sent' => 'We sent a verification code.',
    'verified' => 'Code accepted.',
    'matched' => 'Code matches.',
    'empty' => 'No code found.',
    'mismatch' => 'Code does not match.',
    'throttled' => 'Too many attempts. Try again later.',
    'expired' => 'Code expired.',
    'device_mismatch' => 'Open this link in the browser where you requested the code, or enter the code from the message there.',
    'confirm_required' => 'Confirmation with a verification code is required.',
    'sms' => ':code is your :app verification code.',
    'mail' => [
        'subject' => 'Your :app verification code',
        'heading' => 'Verification code',
        'intro' => 'Use this code to confirm your request:',
        'expires' => 'The code is valid until :time.',
        'button' => 'Confirm',
        'ignore' => 'If you did not request this, you can ignore this message.',
    ],
    'ui' => [
        'link_title' => 'Confirm your request',
        'link_intro' => 'Press the button below to confirm.',
        'link_button' => 'Confirm',
        'confirm_title' => 'Enter your code',
        'confirm_intro' => 'We sent you a verification code. Enter it to continue.',
        'code_label' => 'Verification code',
        'submit' => 'Continue',
        'resend' => 'Send a new code',
        'resend_in' => 'Send a new code in :seconds s',
    ],
];
