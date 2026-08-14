# ============================================================
# 部署脚本：时间线 + 管理后台 -> 阿里云服务器
# 说明：只部署 Trae 工作区维护的文件，不会覆盖根目录 index.html
#       （博客主页由 TLMap 工作区单独维护）。
# 用法：powershell -ExecutionPolicy Bypass -File deploy.ps1
# ============================================================
$ErrorActionPreference = 'Stop'
$key  = Join-Path $PSScriptRoot 'OpenClaw.pem'
$user = 'root@39.96.61.144'
$site = '/www/wwwroot/39.96.61.144'
$opt  = '-o StrictHostKeyChecking=no'

# 1) 时间线页面 -> historytimeline/
$tlDir = Join-Path $PSScriptRoot 'HistoryTimeLine'
scp $opt -i $key (Join-Path $tlDir 'index.html') "$user`:$site/historytimeline/index.html"
$big = Get-ChildItem $tlDir -Filter '*.html' | Where-Object { $_.Name -ne 'index.html' }
if ($big) { scp $opt -i $key $big.FullName "$user`:$site/historytimeline/$($big.Name)" }

# 2) 管理后台 / 接口 -> historytimeline/（不碰根目录 index.html）
scp $opt -i $key (Join-Path $PSScriptRoot 'admin.html')    "$user`:$site/historytimeline/admin.html"
scp $opt -i $key (Join-Path $PSScriptRoot 'admin_api.php') "$user`:$site/historytimeline/admin_api.php"
scp $opt -i $key (Join-Path $PSScriptRoot 'api.php')       "$user`:$site/historytimeline/api.php"

# 3) 修正属主并输出
ssh $opt -i $key $user "chown -R www:www $site/historytimeline; echo '--- root ---'; ls -la $site; echo '--- historytimeline ---'; ls -la $site/historytimeline"
Write-Host 'DEPLOY OK'