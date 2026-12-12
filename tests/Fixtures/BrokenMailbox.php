<?php

namespace Jtargosz\ActionOtp\Tests\Fixtures;

use RuntimeException;

/**
 * A serializable notifiable whose delivery always fails, for stores that keep
 * the record outside the process.
 */
class BrokenMailbox
{
    public function notify(mixed $notification): void
    {
        throw new RuntimeException('mail down');
    }
}
