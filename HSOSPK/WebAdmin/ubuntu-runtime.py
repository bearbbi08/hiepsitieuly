#!/usr/bin/env python3
"""Loopback health/preflight for the Ubuntu service. Never prints credentials."""
import argparse
import json
import os
from pathlib import Path
import re
import socket
import subprocess
import sys
import time
import urllib.request
import zipfile


def game_config(root):
    raw = (root / 'hso.conf').read_bytes()
    if len(raw) > 262144 or b'\0' in raw:
        raise ValueError('hso.conf phải là văn bản UTF-8, tối đa 256 KB.')
    config = {}
    for line in raw.decode('utf-8-sig').splitlines():
        line = line.split('#', 1)[0]
        if ':' in line:
            key, value = line.split(':', 1)
            config[key.strip()] = value.strip()
    return config


def bridge_config(root):
    raw = (root / 'web-admin.properties').read_text(encoding='ascii')
    if len(raw) > 4096:
        raise ValueError('File kết nối WebAdmin quá lớn.')
    config = dict(re.findall(r'^\s*(port|token)\s*=\s*(\S+)\s*$', raw, re.M))
    if not re.fullmatch(r'[a-f0-9]{64}', config.get('token', '')):
        raise ValueError('File kết nối WebAdmin không hợp lệ; chạy setup trước.')
    port = int(config.get('port', '19130'))
    if not 1024 <= port <= 65535:
        raise ValueError('Cổng WebAdmin cần từ 1024 đến 65535.')
    return port, config['token']


def preflight(root):
    required = ['hso.conf', 'web-admin.properties', 'data/msg/msg_1',
                'target/Knightageonline-1.0-jar-with-dependencies-panel.jar',
                'WebAdmin/web-admin-bridge.jar']
    missing = [name for name in required if not (root / name).is_file()]
    if missing:
        raise ValueError('Chưa chép đủ server gốc; thiếu: ' + ', '.join(missing))
    version = subprocess.run([os.environ.get('JAVA_BIN', 'java'), '-version'], capture_output=True, text=True, check=True)
    match = re.search(r'version "([0-9]+)', version.stderr + version.stdout)
    if not match or int(match[1]) < 17:
        raise ValueError('Cần Java 17 trở lên; kiểm tra JAVA_BIN trong /etc/default/sparks.')
    with zipfile.ZipFile(root / 'WebAdmin/web-admin-bridge.jar') as jar:
        required_classes = {'io/Session.class', 'client/MessageHandler.class',
                            'admin/AdminService.class', 'core/Manager.class', 'admin/web/WebAdminStart.class',
                            'core/MedalDropConfig.class', 'map/Mob_in_map.class', 'map/LeaveItemMap.class',
                            'event_daily/ChienTruong.class', 'event_daily/ChiemThanhManager.class', 'BossHDL/BossManager.class', 'BossHDL/BossSpawnConfig.class', 'core/CoinWallet.class', 'client/Player.class', 'core/MenuController.class', 'client/Process_Yes_no_box.class'}
        if not required_classes.issubset(jar.namelist()):
            raise ValueError('WebAdmin JAR chưa đúng bản hỗ trợ Ubuntu và duyệt tài khoản.')
    game = game_config(root)
    port, _ = bridge_config(root)
    game_port = int(game.get('port', '19129'))
    if not 1 <= game_port <= 65535 or game_port == port:
        raise ValueError('Cổng game không hợp lệ hoặc trùng cổng WebAdmin.')
    for check in [game_port, port]:
        with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as probe:
            probe.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
            try:
                probe.bind(('127.0.0.1', check))
            except OSError:
                raise ValueError('Cổng ' + str(check) + ' đang dùng; dừng bản game cũ trước.') from None
    return game


def status(root):
    port, token = bridge_config(root)
    request = urllib.request.Request('http://127.0.0.1:' + str(port) + '/v1/status',
                                    headers={'Authorization': 'Bearer ' + token})
    # Do not allow proxy environment settings to receive the local secret.
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    with opener.open(request, timeout=2) as response:
        data = json.loads(response.read(65537))
    expected = game_config(root).get('mysql-database', 'hso')
    if data.get('database') != expected or data.get('bridge_version') != 1 or data.get('coin_wallet_version') != 1 or data.get('boss_spawn_version') != 1 or data.get('boss_controls_version') != 1 or data.get('medal_drop_version') != 1:
        raise ValueError('Cầu nối không khớp database/cấu hình game.')
    return data


def listening(port):
    for name in ['/proc/net/tcp', '/proc/net/tcp6']:
        try:
            for line in Path(name).read_text().splitlines()[1:]:
                fields = line.split()
                if len(fields) > 3 and fields[3] == '0A' and int(fields[1].rsplit(':', 1)[1], 16) == port:
                    return True
        except OSError:
            continue
    return False


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('command', choices=['preflight', 'wait-ready', 'status'])
    args = parser.parse_args()
    root = Path(__file__).resolve().parent.parent
    try:
        if args.command == 'preflight':
            preflight(root)
            print('Preflight game: OK')
        elif args.command == 'status':
            data = status(root)
            print('Game/WebAdmin: OK; database=' + data['database'] + '; online=' + str(data['online'])
                  + '; heap=' + str(round(data['memory']['used'] / 1048576, 1)) + ' MB')
        else:
            deadline = time.monotonic() + 85
            game_port = int(game_config(root).get('port', '19129'))
            while time.monotonic() < deadline:
                try:
                    status(root)
                    if listening(game_port):
                        print('Game và WebAdmin đã sẵn sàng.')
                        return 0
                except Exception:
                    pass
                time.sleep(.5)
            raise ValueError('Chưa sẵn sàng sau 85 giây. Xem journalctl -u sparks -n 100.')
    except Exception as error:
        if isinstance(error, ValueError):
            print(str(error), file=sys.stderr)
        else:
            print('Chưa kiểm tra được game (' + type(error).__name__ + '). Xem nhật ký dịch vụ.', file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
