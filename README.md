# 东西方历史时间线

东西方历史交汇图谱（14—20 世纪）项目：前端时间线可视化 + PHP 后端接口 + 定制管理后台，部署在阿里云 ECS。

## 一、代码仓库

单一仓库：https://github.com/TVbanned/HistoryTimelineNew.git

| 目录 | 内容 |
| --- | --- |
| 根目录 | `api.php`、`admin.html`、`admin_api.php`、`init.sql`、部署脚本等（后端 / 后台） |
| `HistoryTimeLine/` | `index.html`、`大事件.html`（前端时间线页面） |

## 二、阿里云服务器连接信息

| 项 | 值 |
| --- | --- |
| 公网 IP | `39.96.61.144` |
| SSH 端口 | `22` |
| 登录用户 | `root` |
| 认证方式 | SSH 私钥（文件 `OpenClaw.pem`） |
| 网站部署目录 | `/www/wwwroot/39.96.61.144/` |
| 运行环境 | 宝塔面板：Nginx + PHP 8.1 + MySQL 5.7 |

## 三、数据库与后台

| 项 | 值 |
| --- | --- |
| 数据库名 | `mydb` |
| 数据库账号 | `mydb_user` |
| 后台地址 | `http://39.96.61.144/admin.html` |

## 四、安全说明（重要）

- SSH 私钥 `OpenClaw.pem` 已加入 `.gitignore`，**不会**提交到公开仓库，请勿手动强制提交。
- 数据库密码、后台登录密码**不在代码里**，而是以环境变量形式保存在服务器
  `/www/server/php/81/etc/php-fpm.conf`（`env[DB_PASS]`、`env[ADMIN_PASS]` 等）。
- 换新电脑时，私钥 `OpenClaw.pem` 和密码需通过 U 盘 / 网盘等安全方式单独转移，**不要走公开仓库**。

## 五、新电脑克隆 + 连接步骤

1. 安装 Git，克隆项目：

   ```bash
   git clone https://github.com/TVbanned/HistoryTimelineNew.git
   cd HistoryTimelineNew
   ```

2. 手动拷贝 SSH 私钥 `OpenClaw.pem` 到项目根目录（U 盘 / 网盘传输）。

3. Windows 收紧私钥权限，避免 ssh 报“权限太开放”：

   ```powershell
   icacls OpenClaw.pem /inheritance:r /grant:r "$env:USERNAME:R"
   ```

4. 连接服务器：

   ```bash
   ssh -i OpenClaw.pem root@39.96.61.144
   ```

5. 同步文件到服务器：

   ```bash
   scp -i OpenClaw.pem HistoryTimeLine/index.html root@39.96.61.144:/www/wwwroot/39.96.61.144/historytimeline/index.html
   scp -i OpenClaw.pem HistoryTimeLine/大事件.html root@39.96.61.144:/www/wwwroot/39.96.61.144/historytimeline/大事件.html
   scp -i OpenClaw.pem admin.html admin_api.php api.php root@39.96.61.144:/www/wwwroot/39.96.61.144/
   （或直接运行 deploy.ps1；根目录 index.html 为博客主页，由 TLMap 工作区维护，勿覆盖）
   ```

## 六、本地调试说明

前端 `HistoryTimeLine/index.html` 通过相对路径 `api.php` 读取数据，本地直接双击打开会因缺少 PHP 后端而加载失败；需在服务器（或本地带 PHP 的环境）访问，或前端改为指向线上 `api.php`。
