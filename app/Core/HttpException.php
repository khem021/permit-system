<?php
declare(strict_types=1);

namespace App\Core;

final class HttpException extends \RuntimeException
{
    public function __construct(private int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : self::defaultMessage($status));
    }

    public function status(): int
    {
        return $this->status;
    }

    private static function defaultMessage(int $status): string
    {
        return [
            400 => 'Bad request.',
            403 => 'You are not allowed to do that.',
            404 => 'Page not found.',
            419 => 'Your session expired. Please try again.',
            422 => 'The submitted data is not valid.',
        ][$status] ?? 'Something went wrong.';
    }
}
