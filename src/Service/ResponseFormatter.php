<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Unified visual card designer for Telegram HTML responses.
 */
final class ResponseFormatter
{
    private const DIVIDER = '━━━━━━━━━━━━━━━━━━━━━━';

    public static function card(string $title, string $body, ?string $footer = null): string
    {
        $out = "{$title}\n" . self::DIVIDER . "\n{$body}";
        if ($footer !== null && $footer !== '') {
            $out .= "\n" . self::DIVIDER . "\n<blockquote>{$footer}</blockquote>";
        }
        return $out;
    }

    public static function progressBar(int $completed, int $total, int $width = 10): string
    {
        if ($total <= 0) {
            return str_repeat('░', $width) . ' 0%';
        }
        $ratio = min(1.0, max(0.0, $completed / $total));
        $filled = (int) round($ratio * $width);
        $pct = (int) round($ratio * 100);
        return str_repeat('█', $filled) . str_repeat('░', $width - $filled) . " {$pct}%";
    }

    public static function urgencyBadge(string $eventDate, DateTimeImmutable $now): string
    {
        $today = $now->format('Y-m-d');
        if ($eventDate < $today) {
            return '⚠️ <i>Terlewat</i>';
        }
        if ($eventDate === $today) {
            return '🔴 <b>Hari Ini</b>';
        }
        $tomorrow = $now->modify('+1 day')->format('Y-m-d');
        if ($eventDate === $tomorrow) {
            return '🟠 <b>Besok</b>';
        }
        $diff = (int) $now->setTime(0, 0)->diff(new DateTimeImmutable($eventDate, new DateTimeZone('Asia/Jakarta')))->days;
        return "🟢 {$diff} hari lagi";
    }

    public static function timePeriodIcon(string $time): string
    {
        $hour = (int) substr($time, 0, 2);
        return match (true) {
            $hour >= 4 && $hour < 11 => '🌅',
            $hour >= 11 && $hour < 15 => '☀️',
            $hour >= 15 && $hour < 18 => '🌇',
            default => '🌙',
        };
    }
}
