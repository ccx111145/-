<?php
// 微信扫码登录接口
ob_start();

header('Content-Type: application/json');

// 添加CORS头
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// 数据库配置
$serverName = "localhost";
$connectionOptions = array(
    "Database" => "rsgl",
    "Uid" => "sa",
    "PWD" => "Cx978645213...",
    "CharacterSet" => "UTF-8"
);

// 获取请求类型
$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    $conn = sqlsrv_connect($serverName, $connectionOptions);
    
    if ($conn === false) {
        throw new Exception("数据库连接失败");
    }
    
    // 生成二维码token
    if ($action === 'generate') {
        session_start();
        
        // 初始化qr_tokens数组（如果不存在）
        if (!isset($_SESSION['qr_tokens'])) {
            $_SESSION['qr_tokens'] = [];
        }
        
        // 生成唯一的token
        $token = bin2hex(random_bytes(16));
        $expire_time = time() + 300; // 5分钟过期
        
        // 将token存储到session
        $_SESSION['qr_tokens'][$token] = [
            'status' => 'waiting', // waiting, scanned, confirmed, expired
            'expire_time' => $expire_time,
            'user_id' => null,
            'username' => null
        ];
        
        // 生成二维码内容（实际应用中应该使用微信开放平台API）
        // 这里生成一个包含token的URL，用于演示
        $qr_url = "wechat://login?token=" . $token;
        
        // 使用在线二维码生成API（也可以使用本地库）
        $qr_code_url = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($qr_url);
        
        echo json_encode([
            'success' => true,
            'token' => $token,
            'qr_code_url' => $qr_code_url,
            'expire_time' => $expire_time
        ]);
    }
    // 检查扫码状态
    else if ($action === 'check') {
        $token = $_GET['token'] ?? $_POST['token'] ?? '';
        
        if (empty($token)) {
            echo json_encode([
                'success' => false,
                'message' => 'Token不能为空'
            ]);
            ob_end_flush();
            exit;
        }
        
        session_start();
        
        // 初始化qr_tokens数组（如果不存在）
        if (!isset($_SESSION['qr_tokens'])) {
            $_SESSION['qr_tokens'] = [];
        }
        
        // 检查token是否存在
        if (!isset($_SESSION['qr_tokens'][$token])) {
            echo json_encode([
                'success' => false,
                'status' => 'expired',
                'message' => '二维码已过期，请刷新'
            ]);
            ob_end_flush();
            exit;
        }
        
        $qr_data = $_SESSION['qr_tokens'][$token];
        
        // 检查是否过期
        if (time() > $qr_data['expire_time']) {
            unset($_SESSION['qr_tokens'][$token]);
            echo json_encode([
                'success' => false,
                'status' => 'expired',
                'message' => '二维码已过期，请刷新'
            ]);
            ob_end_flush();
            exit;
        }
        
        // 如果已确认，返回用户信息
        if ($qr_data['status'] === 'confirmed') {
            $response = [
                'success' => true,
                'status' => 'confirmed',
                'user_id' => $qr_data['user_id'],
                'username' => $qr_data['username'],
                'message' => '登录成功'
            ];
        } else {
            // 返回当前状态
            $response = [
                'success' => true,
                'status' => $qr_data['status'],
                'message' => getStatusMessage($qr_data['status'])
            ];
        }
        
        echo json_encode($response);
    }
    // 模拟扫码确认（实际应用中由微信回调）
    else if ($action === 'confirm') {
        $token = $_POST['token'] ?? '';
        $username = $_POST['username'] ?? '';
        
        if (empty($token) || empty($username)) {
            echo json_encode([
                'success' => false,
                'message' => '参数不完整'
            ]);
            ob_end_flush();
            exit;
        }
        
        session_start();
        
        // 初始化qr_tokens数组（如果不存在）
        if (!isset($_SESSION['qr_tokens'])) {
            $_SESSION['qr_tokens'] = [];
        }
        
        if (!isset($_SESSION['qr_tokens'][$token])) {
            echo json_encode([
                'success' => false,
                'message' => 'Token无效或已过期'
            ]);
            ob_end_flush();
            exit;
        }
        
        // 查询用户信息
        $sql = "SELECT * FROM [dbo].[用户表] WHERE [用户账号] = ?";
        $params = array($username);
        $stmt = sqlsrv_query($conn, $sql, $params);
        
        if ($stmt === false || !sqlsrv_has_rows($stmt)) {
            echo json_encode([
                'success' => false,
                'message' => '用户不存在'
            ]);
            ob_end_flush();
            exit;
        }
        
        $user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        
        // 更新token状态
        $_SESSION['qr_tokens'][$token]['status'] = 'confirmed';
        $_SESSION['qr_tokens'][$token]['user_id'] = $user['idus'];
        $_SESSION['qr_tokens'][$token]['username'] = $user['用户账号'];
        
        // 更新最后登录时间
        $updateSql = "UPDATE [dbo].[用户表] SET [最后登录时间] = GETDATE(), [登录失败次数] = 0 WHERE [用户账号] = ?";
        $updateParams = array($username);
        sqlsrv_query($conn, $updateSql, $updateParams);
        
        echo json_encode([
            'success' => true,
            'message' => '登录确认成功'
        ]);
        
        sqlsrv_free_stmt($stmt);
    }
    // 完成登录（设置session）
    else if ($action === 'login') {
        $token = $_POST['token'] ?? '';
        
        if (empty($token)) {
            echo json_encode([
                'success' => false,
                'message' => 'Token不能为空'
            ]);
            ob_end_flush();
            exit;
        }
        
        session_start();
        
        // 初始化qr_tokens数组（如果不存在）
        if (!isset($_SESSION['qr_tokens'])) {
            $_SESSION['qr_tokens'] = [];
        }
        
        if (!isset($_SESSION['qr_tokens'][$token]) || $_SESSION['qr_tokens'][$token]['status'] !== 'confirmed') {
            echo json_encode([
                'success' => false,
                'message' => '登录状态无效'
            ]);
            ob_end_flush();
            exit;
        }
        
        $qr_data = $_SESSION['qr_tokens'][$token];
        
        // 设置登录session
        $_SESSION['user_id'] = $qr_data['user_id'];
        $_SESSION['username'] = $qr_data['username'];
        
        // 查询用户类型
        $sql = "SELECT [用户类型] FROM [dbo].[用户表] WHERE [idus] = ?";
        $params = array($qr_data['user_id']);
        $stmt = sqlsrv_query($conn, $sql, $params);
        
        if ($stmt && sqlsrv_has_rows($stmt)) {
            $user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
            $_SESSION['user_type'] = $user['用户类型'];
        }
        
        // 清理token
        unset($_SESSION['qr_tokens'][$token]);
        
        echo json_encode([
            'success' => true,
            'message' => '登录成功！',
            'redirect' => 'php/main.php'
        ]);
        
        sqlsrv_free_stmt($stmt);
    }
    else {
        echo json_encode([
            'success' => false,
            'message' => '无效的操作'
        ]);
    }
    
    sqlsrv_close($conn);
    
} catch (Exception $e) {
    error_log("微信扫码登录错误: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => '系统错误: ' . $e->getMessage()
    ]);
}

ob_end_flush();

// 获取状态消息
function getStatusMessage($status) {
    $messages = [
        'waiting' => '等待扫码',
        'scanned' => '已扫码，等待确认',
        'confirmed' => '已确认，正在登录',
        'expired' => '二维码已过期'
    ];
    return $messages[$status] ?? '未知状态';
}
?>

