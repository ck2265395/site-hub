<?php

declare(strict_types=1);

require __DIR__ . '/src/SiteKind.php';
require __DIR__ . '/src/Category.php';
require __DIR__ . '/src/Site.php';
require __DIR__ . '/src/PortProbe.php';
require __DIR__ . '/src/Repository.php';

/**
 * HTML 转义，所有动态文本统一走这里。
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * 不强制依赖 mbstring，兼容尚未重载扩展的 Web 进程。
 */
function lowerText(string $value): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

$repo = new Repository();

// 标签页：local = 本地站点，foreign = 国外网站
$tabs = [
    'local' => '本地站点',
    'foreign' => '国外网站',
];
$activeTab = (string) ($_GET['tab'] ?? 'local');
if (!array_key_exists($activeTab, $tabs)) {
    $activeTab = 'local';
}
$tabQuery = '?tab=' . $activeTab;

$categories = $repo->categoriesByTab($activeTab);
$sites = $repo->sites();

$categoryColors = [];
foreach ($categories as $category) {
    $categoryColors[$category->id] = $category->color;
}

// Flat UI 完整 20 色默认色板：按顺序循环给每张卡片不同背景色
$cardPalette = [
    '#1abc9c', '#16a085', '#2ecc71', '#27ae60', '#3498db',
    '#2980b9', '#9b59b6', '#8e44ad', '#34495e', '#2c3e50',
    '#f1c40f', '#f39c12', '#e67e22', '#d35400', '#e74c3c',
    '#c0392b', '#ecf0f1', '#bdc3c7', '#95a5a6', '#7f8c8d',
];

// Element UI 配色：手动可选，不参与自动循环
$elementPalette = [
    '#409eff', '#67c23a', '#e6a23c', '#f56c6c', '#909399',
    '#303133', '#606266', '#c0c4cc',
    '#dcdfe6', '#e4e7ed', '#ebeef5', '#f2f6fc',
    '#000000', '#ffffff',
];

/**
 * 依背景亮度决定卡片文字色，浅色底用深字、深色底用白字。
 * 回传 RGB 三元组字串，方便 CSS 用 rgba(var(--card-fg), a)。
 */
function cardForeground(string $hex): string
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
        return '255,255,255';
    }
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;

    return $luminance > 0.62 ? '44,62,80' : '255,255,255';
}

// 只探测当前 tab 会渲染出来的本地站点，避免无谓的端口等待
$visibleCategoryIds = array_map(static fn (Category $category): string => $category->id, $categories);
$localSites = array_values(array_filter(
    $sites,
    static fn (Site $site): bool => $site->kind->isLocal() && in_array($site->categoryId, $visibleCategoryIds, true),
));
$statusMap = [];
foreach ($localSites as $site) {
    $statusMap[$site->id] = PortProbe::isUp($site->host, $site->port);
}

// 按分类分组：分类顺序照设定档，找不到分类的站点归到「未分类」
$groups = [];
$groupIdx = [];
foreach ($categories as $category) {
    $groupIdx[$category->id] = count($groups);
    $groups[] = ['name' => $category->name, 'color' => $category->color, 'sites' => []];
}
// 只把当前 tab 分类下的网站放进来；其它 tab 的网站不参与本页渲染
$visibleSites = array_values(array_filter(
    $sites,
    static fn (Site $site): bool => in_array($site->categoryId, $visibleCategoryIds, true),
));
$ungroupedIdx = null;
foreach ($visibleSites as $index => $site) {
    $target = $groupIdx[$site->categoryId] ?? null;
    if ($target === null) {
        if ($ungroupedIdx === null) {
            $ungroupedIdx = count($groups);
            $groups[] = ['name' => '未分类', 'color' => '#7f8c8d', 'sites' => []];
        }
        $target = $ungroupedIdx;
    }
    $groups[$target]['sites'][] = ['site' => $site, 'colorIndex' => $index];
}
?>
<!doctype html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>本地网站中台</title>
<link rel="stylesheet" href="assets/style.css?v=20261204a">
<script>
(function () {
    try {
        var saved = localStorage.getItem('site-hub-theme');
        document.documentElement.setAttribute('data-theme', saved === 'dark' ? 'dark' : 'light');
    } catch (err) {
        document.documentElement.setAttribute('data-theme', 'light');
    }
})();
</script>
</head>
<body>
<svg xmlns="http://www.w3.org/2000/svg" class="svg-sprite" aria-hidden="true">
    <symbol id="i-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9S14.5 18.4 12 21c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/></symbol>
    <symbol id="i-moon" viewBox="0 0 24 24"><path d="M20 14.5A8.5 8.5 0 0 1 9.5 4 8.5 8.5 0 1 0 20 14.5z"/></symbol>
    <symbol id="i-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></symbol>
    <symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
    <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></symbol>
    <symbol id="i-grid" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></symbol>
    <symbol id="i-monitor" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8M12 17v4"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/></symbol>
    <symbol id="i-folder" viewBox="0 0 24 24"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></symbol>
    <symbol id="i-refresh" viewBox="0 0 24 24"><path d="M20 11a8 8 0 1 0-2 6M20 4v7h-7"/></symbol>
    <symbol id="i-edit" viewBox="0 0 24 24"><path d="M4 20h4l11-11-4-4L4 16z"/><path d="M14 6l4 4"/></symbol>
    <symbol id="i-close" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></symbol>
    <symbol id="i-up" viewBox="0 0 24 24"><path d="M7 14l5-5 5 5"/></symbol>
    <symbol id="i-down" viewBox="0 0 24 24"><path d="M7 10l5 5 5-5"/></symbol>
    <symbol id="i-empty" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 13h8M8 17h5"/></symbol>
</svg>

<header class="appbar">
    <div class="appbar-inner">
        <div class="brand">
            <div class="brand-mark"><svg class="icon"><use href="#i-globe"></use></svg></div>
            <div>
                <div class="brand-title">本地网站中台</div>
                <div class="brand-sub">LOCAL SITE HUB</div>
            </div>
        </div>
        <span class="spacer"></span>
        <div class="hero-actions">
            <button type="button" class="icon-btn" id="themeToggle" title="切换深浅主题"><svg class="icon"><use id="themeIcon" href="#i-moon"></use></svg></button>
            <button type="button" class="btn btn-outline" id="openCategoryModal"><svg class="icon"><use href="#i-plus"></use></svg> 新建分类</button>
            <button type="button" class="btn btn-primary" id="openSiteModal"><svg class="icon"><use href="#i-plus"></use></svg> 新增网站</button>
        </div>
    </div>
</header>

<div class="page">
    <nav class="tabs" aria-label="标签页">
        <?php foreach ($tabs as $tabKey => $tabName): ?>
            <a class="tab <?= $tabKey === $activeTab ? 'active' : '' ?>"
               href="?tab=<?= e($tabKey) ?>"
               data-tab="<?= e($tabKey) ?>"
               title="<?= e($tabName) ?>"><?= e($tabName) ?></a>
        <?php endforeach; ?>
    </nav>

    <main id="siteGrid" data-tab="<?= e($activeTab) ?>">
        <?php if ($categories === []): ?>
            <div class="empty" id="emptyState">
                <svg class="icon empty-icon"><use href="#i-empty"></use></svg>
                <h2>「<?= e($tabs[$activeTab]) ?>」还没有分类</h2>
                <p>点右上角「新建分类」建一个属于本标签页的分类，再「新增网站」建立卡片。</p>
            </div>
        <?php else: ?>
            <?php foreach ($groups as $group): ?>
                <section class="category-group">
                    <div class="group-head">
                        <span class="group-mark" style="background:<?= e($group['color']) ?>"></span>
                        <h2 class="group-title"><?= e($group['name']) ?></h2>
                        <span class="group-count"><?= count($group['sites']) ?></span>
                    </div>
                    <?php if ($group['sites'] === []): ?>
                        <div class="group-empty">暂无网站</div>
                    <?php else: ?>
                        <div class="grid">
                            <?php foreach ($group['sites'] as $siteIndex => $entry): ?>
                                <?php
                                $site = $entry['site'];
                                $cardBg = $site->color !== '' ? $site->color : $cardPalette[$entry['colorIndex'] % count($cardPalette)];
                                $cardFg = cardForeground($cardBg);
                                $isUp = (bool) ($statusMap[$site->id] ?? false);
                                $isFirst = $siteIndex === 0;
                                $isLast = $siteIndex === count($group['sites']) - 1;
                                ?>
                                <article class="site-card"
                                         style="--card-bg:<?= e($cardBg) ?>;--card-fg:<?= e($cardFg) ?>"
                                         data-id="<?= e($site->id) ?>"
                                         data-site="<?= e(json_encode($site->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
                                    <div class="card-actions">
                                        <button type="button" class="icon-btn" data-act="move" data-direction="up" <?= $isFirst ? 'disabled title="已是本组第一个"' : 'title="前移"' ?>><svg class="icon"><use href="#i-up"></use></svg></button>
                                        <button type="button" class="icon-btn" data-act="move" data-direction="down" <?= $isLast ? 'disabled title="已是本组最后一个"' : 'title="后移"' ?>><svg class="icon"><use href="#i-down"></use></svg></button>
                                        <span class="action-sep"></span>
                                        <button type="button" class="icon-btn" data-act="edit" title="编辑"><svg class="icon"><use href="#i-edit"></use></svg></button>
                                        <button type="button" class="icon-btn danger" data-act="delete" title="删除"><svg class="icon"><use href="#i-close"></use></svg></button>
                                    </div>

                                    <div class="card-main">
                                        <div class="card-info">
                                            <h3 class="site-name" title="<?= e($site->name) ?>"><?= e($site->name) ?></h3>
                                            <?php if ($site->kind->isApp()): ?>
                                                <a class="site-url" href="<?= e($site->url) ?>" title="点击启动 <?= e($site->exePath()) ?>">
                                                    <?= e($site->exePath()) ?> <span>▶</span>
                                                </a>
                                            <?php else: ?>
                                                <a class="site-url" href="<?= e($site->url) ?>" target="_blank" rel="noopener noreferrer" title="<?= e($site->url) ?>">
                                                    <?= e($site->url) ?> <span>↗</span>
                                                </a>
                                            <?php endif; ?>
                                            <?php if ($site->kind->isLocal()): ?>
                                                <div class="status-line">
                                                    <span class="status-dot <?= $isUp ? 'up' : 'down' ?>"></span>
                                                    <span class="status-text"><?= $isUp ? '运行中' : '未启动' ?></span>
                                                    <button type="button" class="status-refresh" data-act="check" title="重新检测"><svg class="icon"><use href="#i-refresh"></use></svg></button>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($site->note !== ''): ?>
                                                <p class="note"><?= e($site->note) ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>

    <footer class="footer">
        配置文件：<code>data/categories.json</code> · <code>data/sites.json</code>
        <span>当前标签页：<?= e($tabs[$activeTab]) ?> · 页面加载时探测本地端口状态</span>
    </footer>
</div>

<div class="modal" id="siteModal" hidden>
    <div class="modal-mask" data-close></div>
    <div class="modal-panel">
        <div class="modal-head">
            <h2 id="siteModalTitle">新增网站</h2>
            <button type="button" class="icon-btn" data-close title="关闭"><svg class="icon"><use href="#i-close"></use></svg></button>
        </div>
        <form id="siteForm" autocomplete="off">
            <input type="hidden" name="id" id="siteId">
            <div class="form-grid">
                <label class="field span-2">网站名称 <input name="name" id="fName" required maxlength="60" placeholder="例如：OIDC 平台"></label>
                <label class="field span-2" id="fUrlField">网址 <input name="url" id="fUrl" type="url" required placeholder="http://localhost:3200/"></label>
                <label class="field span-2 off" id="fExeField">程序路径 <input name="exePath" id="fExePath" placeholder="C:\Program Files\PortLens\PortLens.exe"></label>
                <label class="field">分类
                    <select name="categoryId" id="fCategory" required>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= e($category->id) ?>"><?= e($category->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field span-2">类型
                    <select name="kind" id="fKind">
                        <option value="local">本地网站（显示运行状态和启动命令）</option>
                        <option value="remote">外部网站</option>
                        <option value="app">本地应用（点击启动 Windows 程序）</option>
                    </select>
                </label>
                <div class="local-fields span-2" id="localFields">
                    <div class="form-grid">
                        <label class="field">主机 <input name="host" id="fHost" placeholder="localhost"></label>
                        <label class="field">端口 <input name="port" id="fPort" type="number" min="1" max="65535" placeholder="80"></label>
                        <label class="field span-2">工作目录 <input name="cwd" id="fCwd" placeholder="C:\\phpstudy_pro\\WWW\\my-app"></label>
                        <label class="field span-2">启动命令 <input name="command" id="fCommand" placeholder="npm run dev"></label>
                    </div>
                </div>
                <label class="field span-2">卡片颜色
                    <span class="auto-color">
                        <input type="checkbox" name="autoColor" id="fAutoColor" checked> 自动配色
                    </span>
                    <div class="color-row" id="fColorRow">
                        <input type="color" name="color" id="fColor" value="#1abc9c">
                        <div class="swatch-groups">
                            <div class="swatch-group">
                                <div class="swatch-group-title">Flat UI</div>
                                <div class="swatches">
                                    <?php foreach ($cardPalette as $paletteColor): ?>
                                        <button type="button" class="swatch" data-swatch-color="<?= e($paletteColor) ?>" style="background:<?= e($paletteColor) ?>"></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="swatch-group">
                                <div class="swatch-group-title">Element UI</div>
                                <div class="swatches">
                                    <?php foreach ($elementPalette as $paletteColor): ?>
                                        <button type="button" class="swatch" data-swatch-color="<?= e($paletteColor) ?>" style="background:<?= e($paletteColor) ?>"></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </label>
                <label class="field span-2">备注 <input name="note" id="fNote" maxlength="300" placeholder="选填"></label>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-outline" data-close>取消</button>
                <button type="submit" class="btn btn-primary" id="siteSubmit">保存网站</button>
            </div>
        </form>
    </div>
</div>

<div class="modal" id="categoryModal" hidden>
    <div class="modal-mask" data-close></div>
    <div class="modal-panel small">
        <div class="modal-head">
            <h2>新建分类 · <?= e($tabs[$activeTab]) ?></h2>
            <button type="button" class="icon-btn" data-close title="关闭"><svg class="icon"><use href="#i-close"></use></svg></button>
        </div>
        <form id="categoryForm" autocomplete="off">
            <input type="hidden" name="tab" id="cTab" value="<?= e($activeTab) ?>">
            <div class="form-hint">将创建到标签页：<strong><?= e($tabs[$activeTab]) ?></strong></div>
            <label class="field">分类名称 <input name="name" id="cName" required maxlength="30" placeholder="例如：常用工具"></label>
            <label class="field">颜色
                <div class="color-row">
                    <input type="color" name="color" id="cColor" value="#1abc9c">
                    <div class="swatches">
                        <button type="button" class="swatch" data-color="#1abc9c" style="background:#1abc9c"></button>
                        <button type="button" class="swatch" data-color="#16a085" style="background:#16a085"></button>
                        <button type="button" class="swatch" data-color="#2ecc71" style="background:#2ecc71"></button>
                        <button type="button" class="swatch" data-color="#3498db" style="background:#3498db"></button>
                        <button type="button" class="swatch" data-color="#2980b9" style="background:#2980b9"></button>
                        <button type="button" class="swatch" data-color="#9b59b6" style="background:#9b59b6"></button>
                        <button type="button" class="swatch" data-color="#f39c12" style="background:#f39c12"></button>
                        <button type="button" class="swatch" data-color="#e74c3c" style="background:#e74c3c"></button>
                    </div>
                </div>
            </label>
            <div class="modal-foot">
                <button type="button" class="btn btn-outline" data-close>取消</button>
                <button type="submit" class="btn btn-primary">创建分类</button>
            </div>
        </form>
        <div class="cat-list">
            <div class="cat-list-title">「<?= e($tabs[$activeTab]) ?>」下的分类 <small>分类下有网站时不可删除</small></div>
            <?php foreach ($categories as $category): ?>
                <?php
                $count = count(array_filter($sites, static fn (Site $site): bool => $site->categoryId === $category->id));
                ?>
                <div class="cat-row">
                    <span class="cat-mark" style="background:<?= e($category->color) ?>"></span>
                    <span class="cat-name"><?= e($category->name) ?></span>
                    <span class="cat-count"><?= $count ?> 个网站</span>
                    <span class="cat-order">
                        <button type="button" class="icon-btn tiny" data-move-cat="<?= e($category->id) ?>" data-direction="up" title="上移"><svg class="icon"><use href="#i-up"></use></svg></button>
                        <button type="button" class="icon-btn tiny" data-move-cat="<?= e($category->id) ?>" data-direction="down" title="下移"><svg class="icon"><use href="#i-down"></use></svg></button>
                    </span>
                    <button type="button" class="icon-btn danger tiny" data-del-cat="<?= e($category->id) ?>" title="删除分类"><svg class="icon"><use href="#i-close"></use></svg></button>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="toast-wrap" id="toastWrap"></div>

<script src="assets/app.js?v=20261204a"></script>
</body>
</html>
