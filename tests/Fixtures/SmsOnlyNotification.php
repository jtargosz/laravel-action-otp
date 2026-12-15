<?php

namespace Jtargosz\ActionOtp\Tests\Fixtures;

use Illuminate\Notifications\Notification;
use Jtargosz\ActionOtp\Support\OtpMessage;

/**
 * A code notification that never sends mail, like the CodeSms of the README.
 */
class SmsOnlyNotification extends Notification
{
    public function __construct(public OtpMessage $otp) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['vonage'];
    }
}
