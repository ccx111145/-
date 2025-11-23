<?php
// 在文件最开头，确保没有任何输出
ob_start();

header('Content-Type: application/json');

// 启用错误报告（仅用于开发环境）
error_reporting(E_ALL);
ini_set('display_errors', 0); // 不要直接输出错误到浏览器

// 添加CORS头，允许跨域请求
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

// 记录接收到的POST数据
error_log("Received POST data: " . print_r($_POST, true));

// 获取POST数据
$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';

// 验证输入
if (empty($username) || empty($password)) {
    error_log("Login attempt with empty username or password");
    echo json_encode([
        'success' => false,
        'message' => '用户名和密码不能为空'
    ]);
    ob_end_flush();
    exit;
}

try {
    // 连接SQL Server数据库
    $conn = sqlsrv_connect($serverName, $connectionOptions);
    
    if ($conn === false) {
        $errors = sqlsrv_errors();
        $errorMessage = "数据库连接失败";
        if ($errors) {
            $errorMessage .= ": " . $errors[0]['message'];
        }
        
        error_log("SQL Server连接错误: " . print_r($errors, true));
        
        echo json_encode([
            'success' => false,
            'message' => $errorMessage
        ]);
        ob_end_flush();
        exit;
    }
    
    // 准备SQL查询 - 使用正确的字段名
    $sql = "SELECT * FROM [dbo].[用户表] WHERE [用户账号] = ?";
    $params = array($username);
    
    $stmt = sqlsrv_query($conn, $sql, $params);
    
    if ($stmt === false) {
        $errors = sqlsrv_errors();
        $errorMessage = "查询执行失败";
        if ($errors) {
            $errorMessage .= ": " . $errors[0]['message'];
        }
        
        error_log("SQL查询错误: " . print_r($errors, true));
        
        echo json_encode([
            'success' => false,
            'message' => $errorMessage
        ]);
        sqlsrv_close($conn);
        ob_end_flush();
        exit;
    }
    
    // 检查是否有匹配的用户
    if (sqlsrv_has_rows($stmt)) {
        $user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        
        // 验证密码
        if ($user['登录密码'] === $password) {
            // 登录成功
            // 更新最后登录时间和登录失败次数
            $updateSql = "UPDATE [dbo].[用户表] SET [最后登录时间] = GETDATE(), [登录失败次数] = 0 WHERE [用户账号] = ?";
            $updateParams = array($username);
            sqlsrv_query($conn, $updateSql, $updateParams);
            
            // 启动会话并保存用户信息
            session_start();
            $_SESSION['user_id'] = $user['idus'];
            $_SESSION['username'] = $user['用户账号'];
            $_SESSION['user_type'] = $user['用户类型'];
            
            error_log("用户 {$username} 登录成功");
            
            echo json_encode([
                'success' => true,
                'message' => '登录成功！',
                'redirect' => 'php/main.php' // 修正跳转路径
            ]);
        } else {
            // 密码错误
            // 更新登录失败次数
            $updateSql = "UPDATE [dbo].[用户表] SET [登录失败次数] = ISNULL([登录失败次数], 0) + 1 WHERE [用户账号] = ?";
            $updateParams = array($username);
            sqlsrv_query($conn, $updateSql, $updateParams);
            
            error_log("用户 {$username} 密码错误");
            
            echo json_encode([
                'success' => false,
                'message' => '密码错误'
            ]);
        }
    } else {
        // 用户不存在
        error_log("用户 {$username} 不存在");
        
        echo json_encode([
            'success' => false,
            'message' => '用户不存在'
        ]);
    }
    
    // 释放资源
    sqlsrv_free_stmt($stmt);
    sqlsrv_close($conn);
    
} catch (Exception $e) {
    error_log("登录系统异常: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => '系统错误，请稍后重试'
    ]);
}

ob_end_flush();
?>