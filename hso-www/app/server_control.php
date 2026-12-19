<?php
declare(strict_types=1);

function server_control_config(): array
{
    global $appConfig;
    $path = $appConfig['game_supervisor_config'] ?? '';
    if (!is_string($path) || $path === '') {
        foreach (['game_bridge_config', 'game_config_path'] as $key) {
            $candidate = $appConfig[$key] ?? '';
            if (is_string($candidate) && app_connection_absolute($candidate)) {
                $path = dirname(str_replace('\\', '/', $candidate)) . '/server-control.properties';
                break;
            }
        }
    }
    if (!is_string($path) || $path === '') {
        throw new RuntimeException('Điền đường dẫn web-admin.properties hoặc server-control.properties bên dưới.');
    }
    return local_admin_properties($path, 'server-control.properties');
}

function server_control_request(?array $command = null): array
{
    global $appConfig;
    $reply = local_admin_http($command === null ? '/v1/status' : '/v1/control', $command, server_control_config(),
        'Chưa kết nối bộ điều khiển. Trên máy game, chạy WebAdmin/run-server-control.bat hoặc dịch vụ sparks-control.');
    if (($reply['control_version'] ?? null) !== 1 || !is_string($reply['instance_id'] ?? null)
        || !is_int($reply['revision'] ?? null) || !is_string($reply['state'] ?? null)) {
        throw new RuntimeException('Phản hồi từ bộ điều khiển server không hợp lệ.');
    }
    if (($reply['database'] ?? '') !== '' && $reply['database'] !== $appConfig['db_name']) {
        throw new RuntimeException('Website và bộ điều khiển đang dùng database khác nhau. Kiểm tra db_name và hso.conf.');
    }
    return $reply;
}

function server_control_view(?array $state, string $error): array
{
    $status = $state['state'] ?? 'unavailable';
    $labels = [
        'stopped' => 'Đã tắt', 'starting' => 'Đang bật', 'running' => 'Đang chạy',
        'stopping' => 'Đang lưu và tắt', 'restarting' => 'Đang khởi động lại',
        'external' => 'Cổng không sẵn sàng', 'failed' => 'Cần kiểm tra',
        'unready' => 'Game chưa sẵn sàng', 'unavailable' => 'Chưa kết nối',
    ];
    $busy = in_array($status, ['starting', 'stopping', 'restarting'], true);
    $databasePortConflict = ($state['port_conflict'] ?? '') === 'database' ? ($state['configured_port'] ?? null) : null;
    if ($status === 'failed' && $databasePortConflict !== null) $labels['failed'] = 'Trùng cổng MySQL/MariaDB';
    $ports = [];
    if (is_int($state['active_port'] ?? null)) $ports[] = 'Đang dùng cổng ' . $state['active_port'];
    if (is_int($state['configured_port'] ?? null)) $ports[] = 'Cấu hình cổng ' . $state['configured_port'];
    return [
        'state' => $status, 'label' => $labels[$status] ?? 'Đang kiểm tra', 'busy' => $busy,
        'tone' => $status === 'running' ? 'ok' : ($status === 'stopped' ? '' : 'warn'),
        'database' => $state['database'] ?? '', 'ports' => implode(' · ', $ports),
        'database_port_conflict' => $databasePortConflict,
        'message' => $state === null ? $error : ($state['message'] ?? ''),
        'revision' => $state['revision'] ?? 0, 'instance_id' => $state['instance_id'] ?? '',
        'can' => ['start' => !empty($state['can_start']), 'stop' => !empty($state['can_stop']),
            'restart' => !empty($state['can_restart'])],
    ];
}

function server_control_submit(): void
{
    global $appConfig;
    $action = input('server_action');
    $request = input('request_id');
    $instance = input('instance_id');
    $revision = input('server_revision');
    if (!in_array($action, ['start', 'stop', 'restart'], true)
        || !preg_match('/\A[a-f0-9-]{36}\z/D', $request)
        || !preg_match('/\A[a-f0-9-]{36}\z/D', $instance)
        || !preg_match('/\A[0-9]{1,10}\z/D', $revision)) {
        throw new InvalidArgumentException('Lệnh điều khiển không hợp lệ. Tải lại trang.');
    }
    audit('game_server_' . $action . '_requested', 'server game', ['request_id' => $request]);
    $reply = server_control_request([
        'action' => $action, 'request_id' => $request, 'instance_id' => $instance,
        'revision' => $revision, 'database' => $appConfig['db_name'],
    ]);
    if (($reply['command_id'] ?? '') !== $request) {
        throw new RuntimeException('Chưa nhận được xác nhận. Làm mới trạng thái để kiểm tra lệnh đã gửi.');
    }
    flash('Đã gửi lệnh. Xem tiến độ trong phần Máy chủ game.');
}
