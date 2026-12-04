<?php

declare(strict_types=1);

/**
 * 网站分类，持久化到 data/categories.json。
 * tab 表示所属标签页：local（本地站点）或 foreign（国外网站）。
 */
final readonly class Category
{
    public function __construct(
        public string $id,
        public string $name,
        public string $color,
        public string $tab = 'local',
    ) {
    }

    public static function fromArray(array $row): self
    {
        $tab = (string) ($row['tab'] ?? 'local');

        return new self(
            id: (string) ($row['id'] ?? ''),
            name: (string) ($row['name'] ?? '未分类'),
            color: (string) ($row['color'] ?? '#1abc9c'),
            tab: in_array($tab, ['local', 'foreign'], true) ? $tab : 'local',
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'color' => $this->color,
            'tab' => $this->tab,
        ];
    }
}
