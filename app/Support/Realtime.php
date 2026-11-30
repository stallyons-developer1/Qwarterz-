<?php

namespace App\Support;

use Throwable;

/**
 * Sends a broadcast event without ever breaking the request: if Pusher is unreachable the game
 * still works (pages also poll the battle state), the error is just logged.
 */
final class Realtime
{
    public static function send(object $event, bool $toOthers = false): void
    {
        try {
            $pending = broadcast($event);
            if ($toOthers) {
                $pending->toOthers();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Browser settings for Laravel Echo, or null when realtime is not set up.
     *
     * @return array<string, mixed>|null
     */
    public static function clientConfig(): ?array
    {
        if (config('broadcasting.default') !== 'pusher' || ! config('broadcasting.connections.pusher.key')) {
            return null;
        }

        $options = config('broadcasting.connections.pusher.options');
        $host = (string) ($options['host'] ?? '');

        return [
            'key' => config('broadcasting.connections.pusher.key'),
            'cluster' => $options['cluster'] ?? 'mt1',
            // a custom host only for a self-hosted Pusher-compatible server (local dev); null = pusher.com
            'host' => $host !== '' && ! str_ends_with($host, 'pusher.com') ? $host : null,
            'port' => (int) ($options['port'] ?? 443),
            'tls' => ($options['scheme'] ?? 'https') === 'https',
        ];
    }
}
