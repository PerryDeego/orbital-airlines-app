<?php
declare(strict_types=1);

namespace App\Services;

/** Thrown when a locked seat check fails at payment time (FR-2.3: cache bypassed, live FOR UPDATE check). */
final class SeatUnavailableException extends BookingException
{
}
