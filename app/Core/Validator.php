<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Small validation helper with airline-specific rules (IATA name format, passport, etc.).
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): ?string
    {
        return $this->errors ? reset($this->errors) : null;
    }

    public function add(string $field, string $message): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
    }

    public function required(string $field, mixed $value, string $label): void
    {
        if ($value === null || $value === '' || (is_array($value) && !$value)) {
            $this->add($field, "{$label} is required.");
        }
    }

    /**
     * IATA-friendly name: Latin letters, hyphen and apostrophe only, 1-39 characters,
     * must start with a letter and cannot contain digits or special characters.
     */
    public function personName(string $field, string $value, string $label): void
    {
        if ($value === '') {
            $this->add($field, "{$label} is required.");
            return;
        }
        if (strlen($value) > 39) {
            $this->add($field, "{$label} must be 39 characters or fewer (IATA limit).");
            return;
        }
        if (!preg_match("/^[A-Za-z][A-Za-z'\\- ]*$/", $value)) {
            $this->add($field, "{$label} may only contain Latin letters, hyphens and apostrophes.");
        }
    }

    public function email(string $field, string $value, string $label = 'Email'): void
    {
        if ($value === '') {
            $this->add($field, "{$label} is required.");
            return;
        }
        if (!filter_var($value, FILTER_VALIDATE_EMAIL) || strlen($value) > 120) {
            $this->add($field, "{$label} is not a valid email address.");
        }
    }

    /** International phone number: optional +, 7-15 digits, spaces/dashes/brackets allowed. */
    public function phone(string $field, string $value, string $label = 'Phone number'): void
    {
        $digits = preg_replace('/\D/', '', $value) ?? '';
        if (!preg_match('/^\+?[0-9 ()\-]{7,24}$/', $value) || strlen($digits) < 7 || strlen($digits) > 15) {
            $this->add($field, "{$label} must be a valid international number (7-15 digits, e.g. +1 212 555 0199).");
        }
    }

    /** ISO date (YYYY-MM-DD) that exists in the calendar. */
    public function date(string $field, string $value, string $label): void
    {
        if ($value === '') {
            $this->add($field, "{$label} is required.");
            return;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$d || $d->format('Y-m-d') !== $value) {
            $this->add($field, "{$label} must be a valid date (YYYY-MM-DD).");
        }
    }

    /** Passport number per ICAO Doc 9303: 6-12 alphanumeric characters. */
    public function passportNumber(string $field, string $value): void
    {
        if ($value === '') {
            $this->add($field, 'Passport number is required for international travel.');
        } elseif (!preg_match('/^[A-Za-z0-9]{6,12}$/', $value)) {
            $this->add($field, 'Passport number must be 6-12 letters or digits.');
        }
    }

    public function countryName(string $field, string $value, string $label): void
    {
        if ($value === '') {
            return;
        }
        $length = preg_match_all('/./us', $value);
        if ($length === false || $length > 80 || !preg_match("/^[\\p{L}][\\p{L}\\p{M} .’'\\-]*$/u", $value)) {
            $this->add($field, "{$label} must be a valid country or nationality name.");
        }
    }
}
