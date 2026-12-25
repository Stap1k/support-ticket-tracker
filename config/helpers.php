<?php

declare(strict_types=1);

// Экранируем вывод в HTML, чтобы не прилетел XSS
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function statusLabel(string $status): string
{
    return match ($status) {
        'open' => 'Открыт',
        'in_progress' => 'В работе',
        'resolved' => 'Решён',
        'closed' => 'Закрыт',
        default => $status,
    };
}

function priorityLabel(string $priority): string
{
    return match ($priority) {
        'high' => 'Высокий',
        'medium' => 'Средний',
        'low' => 'Низкий',
        default => $priority,
    };
}

function redirectWithMessage(string $message, string $type = 'success', array $extra = []): void
{
    $params = array_merge(['msg' => $message, 'type' => $type], $extra);
    header('Location: index.php?' . http_build_query($params));
    exit;
}

function ensureCsrfToken(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    return is_string($token)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}
