<?php

declare(strict_types=1);

/**
 * 站点类型：本地站点需要探测端口并展示启动命令，外部站点只做跳转。
 */
enum SiteKind: string
{
    case Local = 'local';
    case Remote = 'remote';
    case App = 'app';

    public function label(): string
    {
        return match ($this) {
            self::Local => '本地网站',
            self::Remote => '外部网站',
            self::App => '本地应用',
        };
    }

    public function isLocal(): bool
    {
        return $this === self::Local;
    }

    public function isApp(): bool
    {
        return $this === self::App;
    }

    public static function fromValue(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::Remote;
    }
}
