<?php

declare(strict_types=1);

/**
 * 网站卡片数据，持久化到 data/sites.json。
 */
final readonly class Site
{
    public function __construct(
        public string $id,
        public string $name,
        public string $url,
        public string $icon,
        public string $categoryId,
        public SiteKind $kind,
        public ?string $host,
        public int $port,
        public ?string $cwd,
        public ?string $command,
        public string $note,
        public int $createdAt,
        public string $color = '',
    ) {
    }

    public static function fromArray(array $row): self
    {
        return new self(
            id: (string) ($row['id'] ?? ''),
            name: (string) ($row['name'] ?? '未命名网站'),
            url: (string) ($row['url'] ?? ''),
            icon: (string) ($row['icon'] ?? '#'),
            categoryId: (string) ($row['categoryId'] ?? ''),
            kind: SiteKind::fromValue($row['kind'] ?? null),
            host: isset($row['host']) && $row['host'] !== '' ? (string) $row['host'] : null,
            port: (int) ($row['port'] ?? 0),
            cwd: isset($row['cwd']) && $row['cwd'] !== '' ? (string) $row['cwd'] : null,
            command: isset($row['command']) && $row['command'] !== '' ? (string) $row['command'] : null,
            note: (string) ($row['note'] ?? ''),
            createdAt: (int) ($row['createdAt'] ?? 0),
            color: (string) ($row['color'] ?? ''),
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'url' => $this->url,
            'icon' => $this->icon,
            'categoryId' => $this->categoryId,
            'kind' => $this->kind->value,
            'host' => $this->host,
            'port' => $this->port,
            'cwd' => $this->cwd,
            'command' => $this->command,
            'note' => $this->note,
            'createdAt' => $this->createdAt,
            'color' => $this->color,
        ];
    }

    /**
     * 完整启动命令：先切到工作目录，再执行启动命令。
     */
    public function startCommand(): string
    {
        if (!$this->kind->isLocal() || $this->command === null || $this->command === '') {
            return '';
        }

        return $this->cwd !== null && $this->cwd !== ''
            ? 'cd "' . $this->cwd . '"' . "\n" . $this->command
            : $this->command;
    }

    public function address(): string
    {
        if ($this->kind->isApp()) {
            return $this->exePath();
        }

        return $this->kind->isLocal() && $this->host !== null
            ? $this->host . ':' . $this->port
            : (string) parse_url($this->url, PHP_URL_HOST);
    }

    /**
     * 本地应用卡片展示用的 exe 路径（从 sitehub:// 协议链接解出）。
     */
    public function exePath(): string
    {
        $prefix = 'sitehub://open?path=';
        if (str_starts_with($this->url, $prefix)) {
            return rawurldecode(substr($this->url, strlen($prefix)));
        }

        return $this->url;
    }
}
