<?php

declare(strict_types=1);

/**
 * 网站分类，持久化到 data/categories.json。
 */
final readonly class Category
{
    public function __construct(
        public string $id,
        public string $name,
        public string $color,
    ) {
    }

    public static function fromArray(array $row): self
    {
        return new self(
            id: (string) ($row['id'] ?? ''),
            name: (string) ($row['name'] ?? '未分类'),
            color: (string) ($row['color'] ?? '#1abc9c'),
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'color' => $this->color,
        ];
    }
}
