<?php

declare(strict_types=1);

/**
 * 用 TCP 连接探测本地站点是否已启动。
 */
final class PortProbe
{
    public static function isUp(?string $host, int $port, float $timeout = 0.25): bool
    {
        if ($host === null || $host === '' || $port < 1 || $port > 65535) {
            return false;
        }

        // Windows 下 localhost 可能优先解析到 IPv6，而 Apache 只监听 IPv4
        $target = $host;
        if (strcasecmp($host, 'localhost') === 0) {
            $target = '127.0.0.1';
        } elseif (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            $resolved = gethostbyname($host);
            if ($resolved !== $host) {
                $target = $resolved;
            }
        }

        $socket = @fsockopen($target, $port, $errno, $errstr, $timeout);
        if ($socket === false) {
            return false;
        }

        fclose($socket);
        return true;
    }
}
