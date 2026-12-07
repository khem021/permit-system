<?php
declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;

/** Escape for HTML. Every echoed value in a view goes through this. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    return View::url($path);
}

function csrf(): string
{
    return Csrf::field();
}

function redirect(string $path): void
{
    header('Location: ' . url($path), true, 302);
    exit;
}

function back(string $fallback = '/'): void
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if (is_string($ref) && $ref !== '') {
        header('Location: ' . $ref, true, 302);
        exit;
    }
    redirect($fallback);
}

function old(string $key, $default = ''): string
{
    global $__old;
    return (string) ($__old[$key] ?? $default);
}

function errorFor(string $key): ?string
{
    global $__errors;
    return $__errors[$key] ?? null;
}

function user(): ?array
{
    return Auth::user();
}

function peso($amount): string
{
    return 'PHP ' . number_format((float) $amount, 2);
}

function shortDate(?string $value): string
{
    return $value ? date('d M Y', strtotime($value)) : '--';
}

function longDate(?string $value): string
{
    return $value ? date('d M Y, g:i A', strtotime($value)) : '--';
}

/** Human label and colour class for an application status. */
function statusLabel(string $status): string
{
    return ucwords(strtolower(str_replace('_', ' ', $status)));
}

function statusClass(string $status): string
{
    switch ($status) {
        case 'RELEASED':
        case 'APPROVED':
        case 'PAID':
            return 'ok';
        case 'DENIED':
        case 'CANCELLED':
            return 'bad';
        case 'RETURNED_FOR_COMPLIANCE':
            return 'warn';
        case 'EXPIRED':
            return 'muted';
        case 'DRAFT':
            return 'draft';
        default:
            return 'busy';
    }
}
