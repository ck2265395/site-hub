# 本地网站中台（Site Hub）

一个纯 PHP 的本地网站导航页：把所有常用网站（本地服务 + 外部网址）与本地 Windows 程序收在一页里，按分类分组展示。网站卡片点击跳转，应用卡片点击直接启动 exe。不需要数据库、不需要登录，所有配置都写在 JSON 文件里。

## 功能特性

- **卡片式导航**：每个网站一张卡片，显示名称、网址与分类，点击网址在新标签页打开。
- **本地应用启动**：新增卡片时类型选「本地应用」并填 exe 路径，点击卡片即可启动 Windows 程序（如 PortLens、东土百宝箱）。通过自定义 `sitehub://` 协议实现，需先运行一次协议注册脚本，见下方说明。
- **双标签页**：顶部有「本地站点」与「国外网站」两个 Tab，内容互相隔离；切换用 `?tab=foreign` 参数，刷新或分享链接都能停在原标签页。分类归属于某个标签页，卡片通过分类继承标签页。
- **按分类分组**：分类名称在前，卡片归属其下；分类支持上移／下移排序（仅在同一标签页内），顺序直接保存在 `data/categories.json`。
- **本地站点状态探测**：本地网站通过 TCP 端口探测自动显示「运行中／未启动」，鼠标悬停可手动重新检测。Windows 下 `localhost` 会强制走 IPv4，避免 Apache 只监听 IPv4 时误判。
- **完整的增删改**：页面上可新增网站、新建分类、编辑与删除卡片；删除分类前会检查是否还有网站归属。
- **卡片配色**：内置 Flat UI 20 色与 Element UI 14 色两组色板，也可使用系统取色器自定义；留空则按顺序自动分配。浅色背景会自动切换为深色文字，保证可读性。
- **深浅主题**：右上角一键切换，偏好保存在浏览器 localStorage。
- **依赖极少**：前端为原生 HTML/CSS/JS，图标为内联 SVG，图表与字体均不依赖外部 CDN，可离线使用。

## 环境要求

- PHP **8.1 及以上**（推荐 8.2），使用了 enum、`readonly class`、构造器属性提升、类型化属性、`match`、`never` 返回类型等新语法，无法在 PHP 7.x 运行。
- 兼容 `mbstring` 未启用的环境：涉及多字节字符串的地方均有函数存在性兜底。
- `data/` 目录需要对 PHP 进程可写（新增、编辑、删除操作会写回 JSON）。
- 无需数据库、无需 Composer 依赖。

## 快速开始

以 phpStudy 为例：

1. 将本项目放到站点根目录，例如 `C:\phpstudy_pro\WWW\site-hub`。
2. 确认站点使用的 PHP 版本为 8.1+（phpStudy 中可在站点配置里切换）。
3. 浏览器访问 `http://localhost/site-hub/`。

首次访问时，若 `data/` 下没有配置文件，程序会自动生成 4 个示例分类和 4 张示例网站卡片；之后不会再覆盖你的修改。

也可以直接用命令行预览渲染结果：

```bash
php -S localhost:8080 -t .
# 浏览器打开 http://localhost:8080/
```

### 启用本地应用启动

应用卡片依赖 `sitehub://` 自定义协议，首次使用需注册一次：

1. 双击 `tools/register-protocol.reg`，在弹窗中确认（写入当前用户的注册表，无需管理员权限）。
2. 之后在页面新增卡片，类型选「本地应用」，填入 exe 完整路径即可。
3. 浏览器首次点击应用卡片时会询问"是否打开 sitehub 链接"，勾选"始终允许"后不再提示。

- 启动器为 `tools/launcher.ps1`，只接受以 `sitehub://open?path=` 开头且文件真实存在的路径，运行日志写在 `%TEMP%\site-hub-launcher.log`。
- 不再使用时双击 `tools/unregister-protocol.reg` 取消协议注册。
- 若项目目录移动，需重新注册（`.reg` 里写的是启动器绝对路径）。

## 目录结构

```
site-hub/
├── index.php              首页（服务端渲染 + 页面模板）
├── api.php                增删改查与端口探测接口
├── assets/
│   ├── style.css          样式（含深浅主题变量）
│   └── app.js             表单、弹窗、主题与交互
├── src/
│   ├── SiteKind.php       站点类型枚举（本地网站 / 外部网站 / 本地应用）
│   ├── Category.php       分类实体
│   ├── Site.php           网站实体（含应用路径解析）
│   ├── PortProbe.php      TCP 端口探测
│   └── Repository.php     JSON 文件读写仓库
├── tools/
│   ├── launcher.ps1       sitehub:// 协议启动器
│   ├── register-protocol.reg    注册协议
│   └── unregister-protocol.reg  取消注册
└── data/
    ├── categories.json    分类配置
    └── sites.json         网站配置
```

## 数据格式

`data/categories.json` 是一个数组，顺序即页面上的分类顺序：

```json
[
  { "id": "dev", "name": "开发工具", "color": "#1abc9c", "tab": "local" }
]
```

`data/sites.json` 同样是一个数组，字段说明如下：

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `id` | string | 唯一标识，新增时自动生成 |
| `name` | string | 网站名称 |
| `url` | string | 跳转地址，网站仅允许 http / https；应用为 `sitehub://open?path=` + URL 编码后的 exe 路径 |
| `icon` | string | 图标文字，留空时取名称首字 |
| `categoryId` | string | 所属分类 id，需存在于 `categories.json` |
| `kind` | string | `local`（本地网站）、`remote`（外部网站）或 `app`（本地应用） |
| `host` | string/null | 本地站点的探测主机名，如 `localhost` |
| `port` | int | 本地站点的探测端口，外部站点为 0 |
| `cwd` | string/null | 本地站点的工作目录 |
| `command` | string/null | 启动命令 |
| `note` | string | 备注 |
| `createdAt` | int | 创建时间戳 |
| `color` | string | 卡片颜色 `#RRGGBB`，留空则自动配色 |

`categories.json` 的 `tab` 字段决定分类归属哪个标签页：`local`（本地站点，默认值，省略也算 local）或 `foreign`（国外网站）。网站不直接存 tab，而是跟随所属分类。

直接编辑 JSON 文件后刷新页面即可生效。

## API 接口

`api.php` 接受 POST JSON：`{"action": "...", ...字段}`，统一返回 `{"ok": bool, "data": ..., "error": "..."}`。

| action | 主要参数 | 说明 |
| --- | --- | --- |
| `add_category` | `name`, `color`, `tab`（`local` / `foreign`） | 新增分类，tab 省略时为 local |
| `move_category` | `id`, `direction`（`up` / `down`） | 上移或下移分类 |
| `delete_category` | `id` | 删除分类（分类下还有网站时会拒绝） |
| `add_site` | 见上方站点字段；应用类型传 `exePath` | 新增网站或应用 |
| `update_site` | `id` + 站点字段 | 编辑网站 |
| `delete_site` | `id` | 删除网站 |
| `check_port` | `host`, `port` | 探测端口，返回 `running` |

输入统一经过校验：网站 URL 只允许 http/https，应用路径会编码为 `sitehub://` 链接，端口限制在 1–65535，颜色必须是 `#RRGGBB`，文本有长度上限；输出统一经过 HTML 转义。

## 安全与隐私提示

- 本项目**没有登录与权限控制**，默认只适合放在本机或可信内网使用；如需公网访问，请自行加上认证层。
- 本地应用启动依赖 `sitehub://` 协议，启动器**不会校验 exe 是否安全**，只检查文件存在。请只在自己的卡片里填可信程序路径，不要从不可信来源导入 `sites.json`。
- `data/sites.json` 保存的是你自己的网站清单，可能包含本机路径、内部测试/正式环境地址等信息。推送到公开仓库前请确认这些内容可以公开，必要时将 `data/` 加入 `.gitignore` 并改用示例配置。
- `api.php` 的写操作会直接修改 `data/` 下的 JSON 文件，请确保运行 PHP 的用户对该目录有写权限，同时不要把它暴露给不受信任的访问者。

## 已验证环境

Windows + phpStudy（Apache 2.4 + PHP 8.2.9 NTS），浏览器为 Chrome。`php -l` 语法检查、页面渲染与 API 增删改查均已验证通过。
