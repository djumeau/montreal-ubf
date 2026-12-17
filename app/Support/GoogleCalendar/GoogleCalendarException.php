<?php

namespace App\Support\GoogleCalendar;

use RuntimeException;

/**
 * Google Calendar could not be read: it isn't set up on this server ($notConfigured), or Google refused or didn't answer.
 */
class GoogleCalendarException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $notConfigured = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
