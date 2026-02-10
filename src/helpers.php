<?php

declare(strict_types=1);

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function redirectWithMessage(string $view, string $message): never
{
    header('Location: index.php?view=' . urlencode($view) . '&message=' . urlencode($message));
    exit;
}

function weekDates(DateTimeImmutable $startDate): array
{
    $days = [];
    for ($i = 0; $i < 7; $i++) {
        $days[] = $startDate->modify("+{$i} day");
    }
    return $days;
}
