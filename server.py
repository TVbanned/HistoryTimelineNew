import webview
import sys
import os
from pathlib import Path


def get_html_path():
    """获取 HTML 文件路径，兼容开发模式和 PyInstaller 打包模式"""
    if getattr(sys, 'frozen', False):
        base_dir = Path(sys._MEIPASS)
    else:
        base_dir = Path(__file__).parent
    return base_dir / 'HistoryTimeLine' / '大事件.html'


def main():
    html_path = get_html_path()
    html_content = html_path.read_text(encoding='utf-8')

    window = webview.create_window(
        title='东西方历史交汇图谱（14世纪—20世纪）',
        html=html_content,
        width=1400,
        height=900,
        min_size=(900, 600),
        resizable=True,
    )

    webview.start(debug=False)


if __name__ == '__main__':
    main()
