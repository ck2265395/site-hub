<?php

declare(strict_types=1);

require __DIR__ . '/src/SiteKind.php';
require __DIR__ . '/src/Category.php';
require __DIR__ . '/src/Site.php';
require __DIR__ . '/src/PortProbe.php';
require __DIR__ . '/src/Repository.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

/**
 * 统一 JSON 响应，结束请求。
 */
function respond(bool $ok, mixed $data = null, string $error = ''): never
{
    echo json_encode(
        ['ok' => $ok, 'data' => $data, 'error' => $error],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
    );
    exit;
}

function textField(array $payload, string $key, int $maxLength, bool $required = true): ?string
{
    $value = trim((string) ($payload[$key] ?? ''));
    if ($required && $value === '') {
        throw new InvalidArgumentException($key . ' 不能为空');
    }
    $length = function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : (int) preg_match_all('/./us', $value);
    if ($length > $maxLength) {
        throw new InvalidArgumentException($key . ' 长度不能超过 ' . $maxLength . ' 个字符');
    }

    return $value === '' ? null : $value;
}

function tabField(array $payload): string
{
    $tab = trim((string) ($payload['tab'] ?? 'local'));
    if (!in_array($tab, ['local', 'foreign'], true)) {
        throw new InvalidArgumentException('标签页无效');
    }

    return $tab;
}

function colorField(array $payload, bool $optional = false): string
{
    $color = trim((string) ($payload['color'] ?? ''));
    if ($color === '' && $optional) {
        return '';
    }
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $color) !== 1) {
        throw new InvalidArgumentException('颜色必须是 #RRGGBB 格式');
    }

    return $color;
}

function urlField(array $payload): string
{
    $url = trim((string) ($payload['url'] ?? ''));
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        throw new InvalidArgumentException('URL 格式不正确');
    }

    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'], true)) {
        throw new InvalidArgumentException('URL 只支持 http 或 https');
    }

    return $url;
}

/**
 * 本地应用卡片：把 exe 路径编码成 sitehub:// 协议链接。
 */
function appUrlField(array $payload): string
{
    $path = trim((string) ($payload['exePath'] ?? ''));
    if ($path === '') {
        throw new InvalidArgumentException('程序路径不能为空');
    }
    if (strlen($path) > 500) {
        throw new InvalidArgumentException('程序路径过长');
    }
    if (str_contains($path, "\0")) {
        throw new InvalidArgumentException('程序路径包含非法字符');
    }

    return 'sitehub://open?path=' . rawurlencode($path);
}

/**
 * 从 sitehub:// 协议链接中解出原始 exe 路径（编辑表单与卡片展示用）。
 */
function decodeAppUrl(string $url): string
{
    if (str_starts_with($url, 'sitehub://open?path=')) {
        return rawurldecode(substr($url, strlen('sitehub://open?path=')));
    }

    return $url;
}

function normalizeSiteInput(array $payload, Repository $repo): array
{
    $categoryId = textField($payload, 'categoryId', 64) ?? '';
    $knownIds = array_map(static fn (Category $item): string => $item->id, $repo->categories());
    if (!in_array($categoryId, $knownIds, true)) {
        throw new InvalidArgumentException('分类不存在');
    }

    $kind = SiteKind::fromValue($payload['kind'] ?? null);
    $host = null;
    $port = 0;
    $cwd = null;
    $command = null;

    if ($kind->isLocal()) {
        $host = textField($payload, 'host', 120);
        $port = (int) ($payload['port'] ?? 0);
        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('端口必须在 1 到 65535 之间');
        }
        $cwd = textField($payload, 'cwd', 500, false);
        $command = textField($payload, 'command', 500, false);
    }

    $name = textField($payload, 'name', 60) ?? '未命名网站';
    $icon = textField($payload, 'icon', 4, false);
    if ($icon === null) {
        $chars = preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY);
        $icon = isset($chars[0]) ? strtoupper($chars[0]) : '#';
    }

    $url = $kind->isApp() ? appUrlField($payload) : urlField($payload);

    return [
        'name' => $name,
        'url' => $url,
        'icon' => $icon,
        'categoryId' => $categoryId,
        'kind' => $kind,
        'host' => $host,
        'port' => $port,
        'cwd' => $cwd,
        'command' => $command,
        'note' => textField($payload, 'note', 300, false) ?? '',
        'color' => colorField($payload, true),
    ];
}

$payload = [];
$raw = file_get_contents('php://input');
if ($raw !== false && $raw !== '') {
    try {
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    } catch (JsonException) {
        respond(false, null, '请求 JSON 格式错误');
    }
}

$action = (string) ($payload['action'] ?? $_GET['action'] ?? '');

try {
    $repo = new Repository();

    $result = match ($action) {
        'add_category' => $repo->addCategory(
            textField($payload, 'name', 30) ?? '新分类',
            colorField($payload),
            tabField($payload),
        )->toArray(),

        'move_category' => (function () use ($repo, $payload): array {
            $direction = (string) ($payload['direction'] ?? '');
            if (!in_array($direction, ['up', 'down'], true)) {
                throw new InvalidArgumentException('移动方向无效');
            }
            $moved = $repo->moveCategory((string) ($payload['id'] ?? ''), $direction);
            if (!$moved) {
                throw new RuntimeException('分类不存在或已在边界');
            }
            return ['moved' => true];
        })(),

        'delete_category' => (function () use ($repo, $payload): array {
            $id = (string) ($payload['id'] ?? '');
            $used = array_filter($repo->sites(), static fn (Site $site): bool => $site->categoryId === $id);
            if ($used !== []) {
                throw new RuntimeException('该分类下还有网站，请先移动或删除这些网站');
            }
            if (!$repo->deleteCategory($id)) {
                throw new RuntimeException('分类不存在');
            }
            return ['deleted' => true];
        })(),

        'add_site' => $repo->addSite(normalizeSiteInput($payload, $repo))->toArray(),

        'update_site' => (function () use ($repo, $payload): array {
            $id = (string) ($payload['id'] ?? '');
            $site = $repo->updateSite($id, normalizeSiteInput($payload, $repo));
            if ($site === null) {
                throw new RuntimeException('网站不存在');
            }
            return $site->toArray();
        })(),

        'move_site' => (function () use ($repo, $payload): array {
            $direction = (string) ($payload['direction'] ?? '');
            if (!in_array($direction, ['up', 'down'], true)) {
                throw new InvalidArgumentException('移动方向无效');
            }
            if (!$repo->moveSite((string) ($payload['id'] ?? ''), $direction)) {
                throw new RuntimeException('网站不存在或已在边界');
            }
            return ['moved' => true];
        })(),

        'delete_site' => (function () use ($repo, $payload): array {
            if (!$repo->deleteSite((string) ($payload['id'] ?? ''))) {
                throw new RuntimeException('网站不存在');
            }
            return ['deleted' => true];
        })(),

        'check_port' => (function () use ($payload): array {
            $host = textField($payload, 'host', 120);
            $port = (int) ($payload['port'] ?? 0);
            return ['running' => PortProbe::isUp($host, $port)];
        })(),

        default => throw new InvalidArgumentException('未知操作: ' . $action),
    };

    respond(true, $result);
} catch (Throwable $error) {
    respond(false, null, $error->getMessage());
}
