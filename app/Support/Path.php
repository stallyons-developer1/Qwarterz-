<?php

namespace App\Support;

/**
 * Links sent to the browser in JSON and realtime events: the path without the host, but with the
 * folder the site runs in (e.g. /qwarterz/public/battles/1 on the staging server, /battles/1 locally).
 */
final class Path
{
    public static function route(string $name, mixed $parameters = []): string
    {
        return (string) parse_url(route($name, $parameters), PHP_URL_PATH);
    }
}
