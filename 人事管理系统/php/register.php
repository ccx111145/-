<?php
// 在文件最开头，确保没有任何输出
ob_start();

// 处理OPTIONS预检请求
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    http_response_code(200);
    exit;
}

// 设置响应头
header('Content-Type: application/json; charset=UTF-8');

// 添加CORS头，允许跨域请求
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// 启用错误报告（仅用于开发环境）
error_reporting(E_ALL);
ini_set('display_errors', 0); // 不要直接输出错误到浏览器
ini_set('log_errors', 1); // 记录错误到日志

// 数据库配置
$serverName = "localhost";
$connectionOptions = array(
    "Database" => "rsgl",
    "Uid" => "sa",
    "PWD" => "Cx978645213...",
    "CharacterSet" => "UTF-8"
);

// 辅助函数：输出JSON并退出
function outputJson($data) {
    ob_clean();
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    if (ob_get_level() > 0) {
        ob_end_flush();
    }
    exit;
}

// 检查请求方法
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    outputJson([
        'success' => false,
        'message' => '请求方法错误，请使用POST方法'
    ]);
}

// 获取POST数据
$name = trim($_POST['name'] ?? ''); // 姓名（名字）
$department = trim($_POST['department'] ?? ''); // 部门名称
$username = trim($_POST['username'] ?? ''); // 用户账号
$password = trim($_POST['password'] ?? ''); // 密码
$confirmPassword = trim($_POST['confirmPassword'] ?? ''); // 确认密码

// 验证输入
if (empty($name) || empty($department) || empty($username) || empty($password) || empty($confirmPassword)) {
    outputJson([
        'success' => false,
        'message' => '所有字段都不能为空'
    ]);
}

// 验证密码是否一致
if ($password !== $confirmPassword) {
    outputJson([
        'success' => false,
        'message' => '两次输入的密码不一致'
    ]);
}

// 验证密码长度
if (strlen($password) < 6) {
    outputJson([
        'success' => false,
        'message' => '密码长度至少为6位'
    ]);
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
        
        outputJson([
            'success' => false,
            'message' => $errorMessage
        ]);
    }
    
    // 1. 先检查用户账号是否已存在
    $checkUserSql = "SELECT [idus] FROM [dbo].[用户表] WHERE [用户账号] = ?";
    $checkUserParams = array($username);
    $checkUserStmt = sqlsrv_query($conn, $checkUserSql, $checkUserParams);
    
    if ($checkUserStmt === false) {
        $errors = sqlsrv_errors();
        sqlsrv_close($conn);
        outputJson([
            'success' => false,
            'message' => '查询用户失败: ' . ($errors ? $errors[0]['message'] : '未知错误')
        ]);
    }
    
    if (sqlsrv_has_rows($checkUserStmt)) {
        sqlsrv_free_stmt($checkUserStmt);
        sqlsrv_close($conn);
        outputJson([
            'success' => false,
            'message' => '该用户账号已存在，请使用其他账号'
        ]);
    }
    sqlsrv_free_stmt($checkUserStmt);
    
    // 2. 查找部门ID（通过部门名称）
    $deptSql = "SELECT [idbm], [部门名称] FROM [dbo].[部门表] WHERE [部门名称] = ? AND [是否有效] = 1";
    $deptParams = array($department);
    $deptStmt = sqlsrv_query($conn, $deptSql, $deptParams);
    
    if ($deptStmt === false) {
        $errors = sqlsrv_errors();
        sqlsrv_close($conn);
        outputJson([
            'success' => false,
            'message' => '查询部门失败: ' . ($errors ? $errors[0]['message'] : '未知错误')
        ]);
    }
    
    $departmentId = null;
    if (sqlsrv_has_rows($deptStmt)) {
        $deptRow = sqlsrv_fetch_array($deptStmt, SQLSRV_FETCH_ASSOC);
        $departmentId = $deptRow['idbm'];
    }
    sqlsrv_free_stmt($deptStmt);
    
    if ($departmentId === null) {
        sqlsrv_close($conn);
        outputJson([
            'success' => false,
            'message' => '部门不存在，请确认部门名称是否正确'
        ]);
    }
    
    // 3. 查找员工（通过姓名和部门ID）
    $employeeSql = "SELECT [idyg], [名字], [所属部门id] FROM [dbo].[员工表] WHERE [名字] = ? AND [所属部门id] = ? AND [员工状态] = '在职'";
    $employeeParams = array($name, $departmentId);
    $employeeStmt = sqlsrv_query($conn, $employeeSql, $employeeParams);
    
    if ($employeeStmt === false) {
        $errors = sqlsrv_errors();
        sqlsrv_close($conn);
        outputJson([
            'success' => false,
            'message' => '查询员工失败: ' . ($errors ? $errors[0]['message'] : '未知错误')
        ]);
    }
    
    if (!sqlsrv_has_rows($employeeStmt)) {
        sqlsrv_free_stmt($employeeStmt);
        sqlsrv_close($conn);
        outputJson([
            'success' => false,
            'message' => '员工不存在，请确认姓名和部门是否正确，且员工状态为在职'
        ]);
    }
    
    $employeeRow = sqlsrv_fetch_array($employeeStmt, SQLSRV_FETCH_ASSOC);
    $employeeId = $employeeRow['idyg'];
    sqlsrv_free_stmt($employeeStmt);
    
    // 4. 检查该员工是否已有用户账号
    $checkEmployeeUserSql = "SELECT [idus] FROM [dbo].[用户表] WHERE [员工id] = ?";
    $checkEmployeeUserParams = array($employeeId);
    $checkEmployeeUserStmt = sqlsrv_query($conn, $checkEmployeeUserSql, $checkEmployeeUserParams);
    
    if ($checkEmployeeUserStmt === false) {
        $errors = sqlsrv_errors();
        sqlsrv_close($conn);
        outputJson([
            'success' => false,
            'message' => '查询员工用户失败: ' . ($errors ? $errors[0]['message'] : '未知错误')
        ]);
    }
    
    if (sqlsrv_has_rows($checkEmployeeUserStmt)) {
        sqlsrv_free_stmt($checkEmployeeUserStmt);
        sqlsrv_close($conn);
        outputJson([
            'success' => false,
            'message' => '该员工已有用户账号，无法重复注册'
        ]);
    }
    sqlsrv_free_stmt($checkEmployeeUserStmt);
    
    // 5. 插入用户表 - 确保用户名和密码正确保存
    // 清理输入，确保没有特殊字符导致问题
    $username = trim($username);
    $password = trim($password);
    
    $insertSql = "INSERT INTO [dbo].[用户表] ([用户账号], [登录密码], [员工id], [用户类型], [账户状态], [创建时间], [更新时间]) 
                  VALUES (?, ?, ?, '普通用户', '正常', GETDATE(), GETDATE())";
    
    // 使用参数化查询，确保数据正确插入
    $insertParams = array(
        $username,      // 用户账号
        $password,      // 登录密码
        $employeeId     // 员工ID
    );
    
    $insertStmt = sqlsrv_query($conn, $insertSql, $insertParams);
    
    if ($insertStmt === false) {
        $errors = sqlsrv_errors();
        $errorMsg = '注册失败';
        if ($errors) {
            $errorMsg .= ': ' . $errors[0]['message'];
            if (isset($errors[0]['SQLSTATE'])) {
                $errorMsg .= ' (SQLSTATE: ' . $errors[0]['SQLSTATE'] . ')';
            }
        }
        sqlsrv_close($conn);
        outputJson([
            'success' => false,
            'message' => $errorMsg
        ]);
    }
    
    sqlsrv_free_stmt($insertStmt);
    sqlsrv_close($conn);
    
    // 注册成功
    outputJson([
        'success' => true,
        'message' => '注册成功！请使用您的账号登录',
        'redirect' => 'login.html'
    ]);
    
} catch (Exception $e) {
    error_log("注册系统异常: " . $e->getMessage());
    outputJson([
        'success' => false,
        'message' => '系统错误，请稍后重试'
    ]);
} catch (Error $e) {
    error_log("注册系统致命错误: " . $e->getMessage());
    outputJson([
        'success' => false,
        'message' => '系统错误，请稍后重试'
    ]);
}
?>

