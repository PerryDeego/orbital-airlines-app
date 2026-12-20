<?php
declare(strict_types=1);

namespace App\Services;

/** Domain-level booking error with a user-friendly message. */
class BookingException extends \RuntimeException
{
    /** @var array<int,string> */
    public array $details;

    public string $bookingCode;

    public function __construct(string $message, array $details = [], string $code = 'booking_error')
    {
        parent::__construct($message, 0);
        $this->details = $details;
        $this->bookingCode = $code;
    }
}
