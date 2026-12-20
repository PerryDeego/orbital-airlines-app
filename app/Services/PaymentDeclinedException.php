<?php
declare(strict_types=1);

namespace App\Services;

/** Thrown when the payment gateway declines a charge. The transaction is rolled back and holds kept. */
final class PaymentDeclinedException extends BookingException
{
}
