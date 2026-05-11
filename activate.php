<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

$dbFile = 'activations.json';
if (!file_exists($dbFile)) file_put_contents($dbFile, json_encode([]));

// ======================
// 你可以在这里添加注册码
// ======================
$REGISTER_CODES = [
    "IG2025" => [
        "expire" => "2026-01-01 00:00:00",
        "maxDevices" => 3,
        "allowBrowsers" => ["Chrome", "Edge", "Firefox"]
    ],
    "TEST123" => [
        "expire" => "2025-12-31 00:00:00",
        "maxDevices" => 1,
        "allowBrowsers" => ["Chrome", "Edge"]
    ]
];

$input = json_decode(file_get_contents('php://input'), true);
$code = trim($input['code'] ?? '');
$deviceId = trim($input['deviceId'] ?? '');
$browser = trim($input['browser'] ?? '');

if (!$code || !$deviceId || !isset($REGISTER_CODES[$code])) {
    echo json_encode(["code" => 1, "msg" => "注册码无效"]);
    exit;
}

$config = $REGISTER_CODES[$code];

// 浏览器限制
if (!in_array($browser, $config['allowBrowsers'])) {
    echo json_encode(["code" => 1, "msg" => "该浏览器不支持使用"]);
    exit;
}

// 过期检查
if (time() > strtotime($config['expire'])) {
    echo json_encode(["code" => 1, "msg" => "注册码已过期"]);
    exit;
}

// 读取在线设备
$activations = json_decode(file_get_contents($dbFile), true);
if (!is_array($activations)) $activations = [];
if (!isset($activations[$code])) $activations[$code] = [];

// 30分钟无心跳自动下线
$now = time();
foreach ($activations[$code] as $k => $v) {
    if ($now - $v['lastActive'] > 1800) {
        unset($activations[$code][$k]);
    }
}

$onlineCount = count($activations[$code]);

// 设备数量限制
if (!in_array($deviceId, array_column($activations[$code], 'deviceId'))) {
    if ($onlineCount >= $config['maxDevices']) {
        echo json_encode([
            "code" => 1,
            "msg" => "已超出最大在线设备数（{$onlineCount}/{$config['maxDevices']}）"
        ]);
        exit;
    }
}

// 更新在线状态
$found = false;
foreach ($activations[$code] as &$item) {
    if ($item['deviceId'] === $deviceId) {
        $item['lastActive'] = $now;
        $found = true;
        break;
    }
}
if (!$found) {
    $activations[$code][] = [
        "deviceId" => $deviceId,
        "browser" => $browser,
        "lastActive" => $now
    ];
}

file_put_contents($dbFile, json_encode($activations));

// 返回成功
echo json_encode([
    "code" => 0,
    "msg" => "激活成功",
    "expire" => $config['expire'],
    "maxDevices" => $config['maxDevices'],
    "onlineCount" => count($activations[$code])
]);
?>
