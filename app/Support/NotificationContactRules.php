<?php

declare(strict_types=1);

namespace App\Support;

final class NotificationContactRules
{
    public const string INVALID_PHONE = '+000';

    public const string INVALID_EMAIL = 'invalid@example.com';

    public static function isValidPhone(?string $phone): bool
    {
        return ! in_array($phone, [null, '', self::INVALID_PHONE], true);
    }

    public static function isValidEmail(?string $email): bool
    {
        return ! in_array($email, [null, '', self::INVALID_EMAIL], true);
    }

    public static function invalidPhoneMessage(): string
    {
        return 'Invalid or missing phone number.';
    }

    public static function invalidEmailMessage(): string
    {
        return 'Invalid or missing email address.';
    }
}
