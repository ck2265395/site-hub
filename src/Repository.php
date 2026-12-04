<?php

declare(strict_types=1);

/**
 * 基于 JSON 文件的配置仓库，不依赖数据库。
 */
final class Repository
{
    private readonly string $dataDir;
    private readonly string $categoriesFile;
    private readonly string $sitesFile;

    public function __construct(?string $dataDir = null)
    {
        $dir = rtrim($dataDir ?? dirname(__DIR__) . '/data', '/\\');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $this->dataDir = $dir;
        $this->categoriesFile = $dir . DIRECTORY_SEPARATOR . 'categories.json';
        $this->sitesFile = $dir . DIRECTORY_SEPARATOR . 'sites.json';
        $this->ensureSeeded();
    }

    /**
     * 只在配置文件不存在时写入初始示例，不覆盖用户后续的修改。
     */
    private function ensureSeeded(): void
    {
        if (!file_exists($this->categoriesFile)) {
            $this->write($this->categoriesFile, [
                ['id' => 'dev', 'name' => '开发工具', 'color' => '#1abc9c'],
                ['id' => 'project', 'name' => '我的项目', 'color' => '#3498db'],
                ['id' => 'external', 'name' => '外部网站', 'color' => '#f39c12'],
                ['id' => 'other', 'name' => '其他', 'color' => '#9b59b6'],
            ]);
        }

        if (!file_exists($this->sitesFile)) {
            $now = time();
            $this->write($this->sitesFile, [
                [
                    'id' => 'site-local-nav',
                    'name' => '本地项目导航台',
                    'url' => 'http://localhost/',
                    'icon' => 'N',
                    'categoryId' => 'dev',
                    'kind' => 'local',
                    'host' => 'localhost',
                    'port' => 80,
                    'cwd' => 'C:\\phpstudy_pro\\WWW',
                    'command' => '',
                    'note' => 'phpStudy Apache 提供，无需额外启动',
                    'createdAt' => $now,
                ],
                [
                    'id' => 'site-oidc',
                    'name' => 'OIDC 平台',
                    'url' => 'http://localhost:3200/',
                    'icon' => 'O',
                    'categoryId' => 'project',
                    'kind' => 'local',
                    'host' => 'localhost',
                    'port' => 3200,
                    'cwd' => 'C:\\phpstudy_pro\\WWW\\wb-oidc',
                    'command' => 'npm run dev',
                    'note' => '认证服务前端',
                    'createdAt' => $now - 60,
                ],
                [
                    'id' => 'site-github',
                    'name' => 'GitHub',
                    'url' => 'https://github.com/',
                    'icon' => 'G',
                    'categoryId' => 'external',
                    'kind' => 'remote',
                    'host' => null,
                    'port' => 0,
                    'cwd' => null,
                    'command' => null,
                    'note' => '',
                    'createdAt' => $now - 120,
                ],
                [
                    'id' => 'site-php',
                    'name' => 'PHP 手册',
                    'url' => 'https://www.php.net/',
                    'icon' => 'P',
                    'categoryId' => 'external',
                    'kind' => 'remote',
                    'host' => null,
                    'port' => 0,
                    'cwd' => null,
                    'command' => null,
                    'note' => '',
                    'createdAt' => $now - 180,
                ],
                [
                    'id' => 'site-app-portlens',
                    'name' => 'PortLens',
                    'url' => 'sitehub://open?path=' . rawurlencode('C:\\Program Files\\PortLens\\PortLens.exe'),
                    'icon' => 'P',
                    'categoryId' => 'dev',
                    'kind' => 'app',
                    'host' => null,
                    'port' => 0,
                    'cwd' => null,
                    'command' => null,
                    'note' => '本地端口工具',
                    'createdAt' => $now - 240,
                ],
                [
                    'id' => 'site-app-toolbox',
                    'name' => '东土百宝箱',
                    'url' => 'sitehub://open?path=' . rawurlencode('C:\\Users\\Backend\\AppData\\Local\\Programs\\dongtubox\\东土百宝箱.exe'),
                    'icon' => '东',
                    'categoryId' => 'dev',
                    'kind' => 'app',
                    'host' => null,
                    'port' => 0,
                    'cwd' => null,
                    'command' => null,
                    'note' => '',
                    'createdAt' => $now - 300,
                ],
            ]);
        }
    }

    /** @return list<Category> */
    public function categories(): array
    {
        return array_map(
            static fn (array $row): Category => Category::fromArray($row),
            $this->read($this->categoriesFile),
        );
    }

    /**
     * 按标签页过滤分类；tab 为 null 时返回全部分类。
     *
     * @return list<Category>
     */
    public function categoriesByTab(?string $tab = null): array
    {
        $all = $this->categories();
        if ($tab === null) {
            return $all;
        }

        return array_values(array_filter($all, static fn (Category $category): bool => $category->tab === $tab));
    }

    /** @return list<Site> */
    public function sites(): array
    {
        return array_map(
            static fn (array $row): Site => Site::fromArray($row),
            $this->read($this->sitesFile),
        );
    }

    private function read(string $file): array
    {
        if (!file_exists($file)) {
            return [];
        }

        try {
            $rows = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return array_is_list($rows) ? $rows : [];
    }

    private function write(string $file, array $rows): void
    {
        $json = json_encode(
            $rows,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
        file_put_contents($file, $json . PHP_EOL, LOCK_EX);
    }

    public function addCategory(string $name, string $color, string $tab = 'local'): Category
    {
        $category = new Category(self::newId(), $name, $color, $tab);
        $rows = $this->read($this->categoriesFile);
        $rows[] = $category->toArray();
        $this->write($this->categoriesFile, $rows);

        return $category;
    }

    /**
     * 上移或下移分类：只在同一标签页内交换，避免跨 tab 排序看起来没反应。
     */
    public function moveCategory(string $id, string $direction): bool
    {
        $rows = $this->read($this->categoriesFile);
        $index = null;
        $tab = null;
        foreach ($rows as $i => $row) {
            if (($row['id'] ?? '') === $id) {
                $index = $i;
                $tab = Category::fromArray($row)->tab;
                break;
            }
        }
        if ($index === null || $tab === null) {
            return false;
        }

        // 收集同一 tab 的所有位置，按当前位置找相邻项
        $peers = [];
        foreach ($rows as $i => $row) {
            if (Category::fromArray($row)->tab === $tab) {
                $peers[] = $i;
            }
        }
        $pos = array_search($index, $peers, true);
        if ($pos === false) {
            return false;
        }

        $targetPos = $direction === 'up' ? $pos - 1 : $pos + 1;
        if ($targetPos < 0 || $targetPos >= count($peers)) {
            return false;
        }
        $target = $peers[$targetPos];

        [$rows[$index], $rows[$target]] = [$rows[$target], $rows[$index]];
        $this->write($this->categoriesFile, array_values($rows));
        return true;
    }

    public function deleteCategory(string $id): bool
    {
        $rows = $this->read($this->categoriesFile);
        $next = array_values(array_filter($rows, static fn (array $row): bool => ($row['id'] ?? '') !== $id));
        if (count($next) === count($rows)) {
            return false;
        }

        $this->write($this->categoriesFile, $next);
        return true;
    }

    public function addSite(array $input): Site
    {
        $site = new Site(
            id: self::newId(),
            name: $input['name'],
            url: $input['url'],
            icon: $input['icon'],
            categoryId: $input['categoryId'],
            kind: $input['kind'],
            host: $input['host'],
            port: $input['port'],
            cwd: $input['cwd'],
            command: $input['command'],
            note: $input['note'],
            createdAt: time(),
            color: $input['color'],
        );

        $rows = $this->read($this->sitesFile);
        $rows[] = $site->toArray();
        $this->write($this->sitesFile, $rows);

        return $site;
    }

    public function updateSite(string $id, array $input): ?Site
    {
        $rows = $this->read($this->sitesFile);
        $found = false;

        foreach ($rows as $index => $row) {
            if (($row['id'] ?? '') !== $id) {
                continue;
            }

            $site = new Site(
                id: $id,
                name: $input['name'],
                url: $input['url'],
                icon: $input['icon'],
                categoryId: $input['categoryId'],
                kind: $input['kind'],
                host: $input['host'],
                port: $input['port'],
                cwd: $input['cwd'],
                command: $input['command'],
                note: $input['note'],
                createdAt: (int) ($row['createdAt'] ?? time()),
                color: $input['color'],
            );

            $rows[$index] = $site->toArray();
            $found = true;
            break;
        }

        if (!$found) {
            return null;
        }

        $this->write($this->sitesFile, array_values($rows));
        return $site;
    }

    /**
     * 同分类内移动网站卡片：与上一个/下一个同类站点交换位置。
     * 只交换同分类成员，避免跨组移动时页面顺序看起来没变化。
     */
    public function moveSite(string $id, string $direction): bool
    {
        $rows = $this->read($this->sitesFile);
        $index = null;
        $categoryId = null;
        foreach ($rows as $i => $row) {
            if (($row['id'] ?? '') === $id) {
                $index = $i;
                $categoryId = $row['categoryId'] ?? null;
                break;
            }
        }
        if ($index === null || $categoryId === null) {
            return false;
        }

        $peers = [];
        foreach ($rows as $i => $row) {
            if (($row['categoryId'] ?? null) === $categoryId) {
                $peers[] = $i;
            }
        }
        $pos = array_search($index, $peers, true);
        if ($pos === false) {
            return false;
        }

        $targetPos = $direction === 'up' ? $pos - 1 : $pos + 1;
        if ($targetPos < 0 || $targetPos >= count($peers)) {
            return false;
        }
        $target = $peers[$targetPos];

        [$rows[$index], $rows[$target]] = [$rows[$target], $rows[$index]];
        $this->write($this->sitesFile, array_values($rows));
        return true;
    }

    public function deleteSite(string $id): bool
    {
        $rows = $this->read($this->sitesFile);
        $next = array_values(array_filter($rows, static fn (array $row): bool => ($row['id'] ?? '') !== $id));
        if (count($next) === count($rows)) {
            return false;
        }

        $this->write($this->sitesFile, $next);
        return true;
    }

    public function categoryName(string $id): string
    {
        foreach ($this->categories() as $category) {
            if ($category->id === $id) {
                return $category->name;
            }
        }

        return '未分类';
    }

    public function dataDir(): string
    {
        return $this->dataDir;
    }

    private static function newId(): string
    {
        return bin2hex(random_bytes(6));
    }
}
