const http = require('http');
const fs = require('fs');
const path = require('path');
const { exec } = require('child_process');

const PORT = 8765;
const htmlPath = path.join(__dirname, 'HistoryTimeLine', '大事件.html');
const html = fs.readFileSync(htmlPath, 'utf-8');

const server = http.createServer((req, res) => {
  res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
  res.end(html);
});

server.listen(PORT, () => {
  const url = `http://localhost:${PORT}`;
  console.log(`服务器已启动: ${url}`);
  console.log('按 Ctrl+C 退出');

  const cmd = process.platform === 'win32'
    ? `start "" "${url}"`
    : process.platform === 'darwin'
      ? `open "${url}"`
      : `xdg-open "${url}"`;

  exec(cmd, (err) => {
    if (err) console.error('无法自动打开浏览器，请手动访问:', url);
  });
});
