<?php
ob_start();
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.html');
    exit;
}

// 检查用户权限（只有管理员可以访问）
$user_type = isset($_SESSION['user_type']) ? $_SESSION['user_type'] : '普通用户';
if ($user_type !== '管理员') {
    header('Location: main.php');
    exit;
}

$serverName = "localhost";
$connectionOptions = array(
    "Database" => "rsgl",
    "Uid" => "sa", 
    "PWD" => "Cx978645213...",
    "CharacterSet" => "UTF-8"
);

$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn === false) {
    die("数据库连接失败: " . print_r(sqlsrv_errors(), true));
}

// 处理删除操作
if (isset($_GET['delete_id'])) {
    $employee_id = intval($_GET['delete_id']);
    
    // 开始事务
    sqlsrv_begin_transaction($conn);
    
    $delete_success = true;
    $error_msg = '';
    
    try {
        // 按顺序删除相关子表记录（先删除子表，再删除主表）
        // 1. 删除系统提醒表
        $sql1 = "DELETE FROM [dbo].[系统提醒表] WHERE [员工id] = ?";
        $stmt1 = sqlsrv_query($conn, $sql1, array($employee_id));
        if ($stmt1 === false) {
            $delete_success = false;
            $error_msg = "删除系统提醒失败: " . print_r(sqlsrv_errors(), true);
        } else {
            sqlsrv_free_stmt($stmt1);
        }
        
        // 2. 删除员工教育表
        if ($delete_success) {
            $sql2 = "DELETE FROM [dbo].[员工教育表] WHERE [员工id] = ?";
            $stmt2 = sqlsrv_query($conn, $sql2, array($employee_id));
            if ($stmt2 === false) {
                $delete_success = false;
                $error_msg = "删除员工教育记录失败: " . print_r(sqlsrv_errors(), true);
            } else {
                sqlsrv_free_stmt($stmt2);
            }
        }
        
        // 3. 删除考勤记录表
        if ($delete_success) {
            $sql3 = "DELETE FROM [dbo].[考勤记录表] WHERE [员工id] = ?";
            $stmt3 = sqlsrv_query($conn, $sql3, array($employee_id));
            if ($stmt3 === false) {
                $delete_success = false;
                $error_msg = "删除考勤记录失败: " . print_r(sqlsrv_errors(), true);
            } else {
                sqlsrv_free_stmt($stmt3);
            }
        }
        
        // 4. 删除薪资记录表
        if ($delete_success) {
            $sql4 = "DELETE FROM [dbo].[薪资记录表] WHERE [员工id] = ?";
            $stmt4 = sqlsrv_query($conn, $sql4, array($employee_id));
            if ($stmt4 === false) {
                $delete_success = false;
                $error_msg = "删除薪资记录失败: " . print_r(sqlsrv_errors(), true);
            } else {
                sqlsrv_free_stmt($stmt4);
            }
        }
        
        // 5. 删除员工变动表
        if ($delete_success) {
            $sql5 = "DELETE FROM [dbo].[员工变动表] WHERE [员工id] = ?";
            $stmt5 = sqlsrv_query($conn, $sql5, array($employee_id));
            if ($stmt5 === false) {
                $delete_success = false;
                $error_msg = "删除员工变动记录失败: " . print_r(sqlsrv_errors(), true);
            } else {
                sqlsrv_free_stmt($stmt5);
            }
        }
        
        // 6. 删除员工合同表
        if ($delete_success) {
            $sql6 = "DELETE FROM [dbo].[员工合同表] WHERE [员工id] = ?";
            $stmt6 = sqlsrv_query($conn, $sql6, array($employee_id));
            if ($stmt6 === false) {
                $delete_success = false;
                $error_msg = "删除员工合同失败: " . print_r(sqlsrv_errors(), true);
            } else {
                sqlsrv_free_stmt($stmt6);
            }
        }
        
        // 7. 删除用户表（如果存在对应的用户账号）
        if ($delete_success) {
            $sql7 = "DELETE FROM [dbo].[用户表] WHERE [员工id] = ?";
            $stmt7 = sqlsrv_query($conn, $sql7, array($employee_id));
            if ($stmt7 === false) {
                $delete_success = false;
                $error_msg = "删除用户账号失败: " . print_r(sqlsrv_errors(), true);
            } else {
                sqlsrv_free_stmt($stmt7);
            }
        }
        
        // 8. 最后删除员工表
        if ($delete_success) {
            $sql8 = "DELETE FROM [dbo].[员工表] WHERE [idyg] = ?";
            $stmt8 = sqlsrv_query($conn, $sql8, array($employee_id));
            if ($stmt8 === false) {
                $delete_success = false;
                $error_msg = "删除员工记录失败: " . print_r(sqlsrv_errors(), true);
            } else {
                sqlsrv_free_stmt($stmt8);
            }
        }
        
        // 根据结果提交或回滚事务
        if ($delete_success) {
            sqlsrv_commit($conn);
            $success_message = "员工及其所有相关记录删除成功！";
        } else {
            sqlsrv_rollback($conn);
            $error_message = $error_msg;
        }
        
    } catch (Exception $e) {
        sqlsrv_rollback($conn);
        $error_message = "删除过程中发生错误: " . $e->getMessage();
    }
}

// 处理添加/编辑操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['edit_id'])) {
        // 编辑员工
        $sql = "UPDATE [dbo].[员工表] SET 
                [员工编号] = ?, [名字] = ?, [性别] = ?, [出生日期] = ?, [身份证号] = ?,
                [手机号] = ?, [邮箱] = ?, [婚姻状态] = ?, [入职日期] = ?, [所属部门id] = ?,
                [职位id] = ?, [员工状态] = ?, [紧急联系人] = ?, [紧急联系人电话] = ?,
                [银行卡号] = ?, [开户行] = ?, [社保账号] = ?, [公积金账号] = ?, [转正日期] = ?,
                [合同到期日期] = ?
                WHERE [idyg] = ?";
        $params = array(
            $_POST['员工编号'], $_POST['名字'], $_POST['性别'], $_POST['出生日期'], $_POST['身份证号'],
            $_POST['手机号'], $_POST['邮箱'], $_POST['婚姻状态'], $_POST['入职日期'], $_POST['所属部门id'],
            $_POST['职位id'], $_POST['员工状态'], $_POST['紧急联系人'], $_POST['紧急联系人电话'],
            $_POST['银行卡号'], $_POST['开户行'], $_POST['社保账号'], $_POST['公积金账号'], $_POST['转正日期'],
            $_POST['合同到期日期'], $_POST['edit_id']
        );
    } else {
        // 添加员工
        $sql = "INSERT INTO [dbo].[员工表] 
                ([员工编号], [名字], [性别], [出生日期], [身份证号], [手机号], [邮箱], [婚姻状态], 
                [入职日期], [所属部门id], [职位id], [员工状态], [紧急联系人], [紧急联系人电话],
                [银行卡号], [开户行], [社保账号], [公积金账号], [转正日期], [合同到期日期]) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $params = array(
            $_POST['员工编号'], $_POST['名字'], $_POST['性别'], $_POST['出生日期'], $_POST['身份证号'],
            $_POST['手机号'], $_POST['邮箱'], $_POST['婚姻状态'], $_POST['入职日期'], $_POST['所属部门id'],
            $_POST['职位id'], $_POST['员工状态'], $_POST['紧急联系人'], $_POST['紧急联系人电话'],
            $_POST['银行卡号'], $_POST['开户行'], $_POST['社保账号'], $_POST['公积金账号'], $_POST['转正日期'],
            $_POST['合同到期日期']
        );
    }
    
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt) {
        $success_message = isset($_POST['edit_id']) ? "员工信息更新成功！" : "员工添加成功！";
    } else {
        $error_message = "操作失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 获取编辑的员工信息
$edit_employee = null;
if (isset($_GET['edit_id'])) {
    $edit_sql = "SELECT * FROM [dbo].[员工表] WHERE [idyg] = ?";
    $edit_stmt = sqlsrv_query($conn, $edit_sql, array($_GET['edit_id']));
    if ($edit_stmt) {
        $edit_employee = sqlsrv_fetch_array($edit_stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($edit_stmt);
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>员工信息管理</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', 'Microsoft YaHei', sans-serif;
        }
        
        body {
            background: #f5f7fa;
            color: #333;
        }
        
        .header {
            background: #34495e;
            color: white;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .logo h1 {
            font-size: 24px;
            margin-bottom: 5px;
        }
        
        .logo p {
            opacity: 0.8;
            font-size: 14px;
        }
        
        .user-info {
            text-align: right;
        }
        
        .nav-btns {
            display: flex;
            gap: 10px;
            margin-top: 10px;
            justify-content: flex-end;
        }
        
        .nav-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            transition: background 0.3s;
            font-size: 14px;
        }
        
        .nav-btn:hover {
            background: rgba(255,255,255,0.3);
        }
        
        .container {
            max-width: 1400px;
            margin: 20px auto;
            padding: 0 20px;
        }
        
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .management-panel {
            display: grid;
            grid-template-columns: 500px 1fr;
            gap: 20px;
        }
        
        .form-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            max-height: 80vh;
            overflow-y: auto;
        }
        
        .table-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #495057;
            font-size: 14px;
        }
        
        input, select, textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }
        
        textarea {
            resize: vertical;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s;
            font-weight: 500;
        }
        
        .btn-primary {
            background: #3498db;
            color: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .btn-primary:hover {
            background: #2980b9;
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        
        .btn-success {
            background: #27ae60;
            color: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .btn-success:hover {
            background: #229954;
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        
        .btn-warning {
            background: #e67e22;
            color: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .btn-warning:hover {
            background: #d35400;
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        
        .btn-danger {
            background: #e74c3c;
            color: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .btn-danger:hover {
            background: #c0392b;
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        
        .btn-secondary {
            background: #95a5a6;
            color: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .btn-secondary:hover {
            background: #7f8c8d;
            box-shadow: 0 4px 8px rgba(0,0,0,0.15);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            font-size: 14px;
        }
        
        th, td {
            padding: 10px 12px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
            white-space: nowrap;
        }
        
        th {
            background: #f8f9fa;
            font-weight: 600;
            color: #495057;
            position: sticky;
            top: 0;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .action-btns {
            display: flex;
            gap: 5px;
        }
        
        .search-box {
            margin-bottom: 20px;
        }
        
        .search-box input {
            width: 100%;
            max-width: 400px;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        .form-section h3 {
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e0e0e0;
            color: #2c3e50;
            font-size: 20px;
        }
        
        .section-title {
            background: #f8f9fa;
            padding: 10px 15px;
            margin: 20px 0 15px;
            border-radius: 5px;
            font-weight: 600;
            font-size: 15px;
            color: #495057;
            border-left: 4px solid #3498db;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div class="logo">
                <h1>员工信息管理系统</h1>
                <p>管理员工基本信息、联系方式、职位状态等</p>
            </div>
            <div class="user-info">
                <div>欢迎，<?php echo htmlspecialchars($_SESSION['username']); ?></div>
                <div class="nav-btns">
                    <button class="nav-btn" onclick="window.location.href='main.php'">返回主页</button>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <?php if (isset($success_message)): ?>
            <div class="alert alert-success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        <?php if (isset($error_message)): ?>
            <div class="alert alert-error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="management-panel">
            <!-- 表单区域 -->
            <div class="form-section">
                <h3><?php echo $edit_employee ? '编辑员工信息' : '添加新员工'; ?></h3>
                <form method="POST">
                    <?php if ($edit_employee): ?>
                        <input type="hidden" name="edit_id" value="<?php echo $edit_employee['idyg']; ?>">
                    <?php endif; ?>
                    
                    <div class="section-title">基本信息</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>员工编号 *</label>
                            <input type="text" name="员工编号" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['员工编号']) : ''; ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>姓名 *</label>
                            <input type="text" name="名字" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['名字']) : ''; ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>性别 *</label>
                            <select name="性别" required>
                                <option value="男" <?php echo ($edit_employee && $edit_employee['性别'] == '男') ? 'selected' : ''; ?>>男</option>
                                <option value="女" <?php echo ($edit_employee && $edit_employee['性别'] == '女') ? 'selected' : ''; ?>>女</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>出生日期</label>
                            <?php
                            $birthDate = '';
                            if ($edit_employee && $edit_employee['出生日期']) {
                                $birthDate = $edit_employee['出生日期']->format('Y-m-d');
                            }
                            ?>
                            <input type="date" name="出生日期" value="<?php echo $birthDate; ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>身份证号 *</label>
                        <input type="text" name="身份证号" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['身份证号']) : ''; ?>" required>
                    </div>
                    
                    <div class="section-title">联系信息</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>手机号</label>
                            <input type="tel" name="手机号" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['手机号']) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>邮箱</label>
                            <input type="email" name="邮箱" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['邮箱']) : ''; ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>婚姻状态</label>
                            <select name="婚姻状态">
                                <option value="未婚" <?php echo ($edit_employee && $edit_employee['婚姻状态'] == '未婚') ? 'selected' : ''; ?>>未婚</option>
                                <option value="已婚" <?php echo ($edit_employee && $edit_employee['婚姻状态'] == '已婚') ? 'selected' : ''; ?>>已婚</option>
                                <option value="离异" <?php echo ($edit_employee && $edit_employee['婚姻状态'] == '离异') ? 'selected' : ''; ?>>离异</option>
                                <option value="丧偶" <?php echo ($edit_employee && $edit_employee['婚姻状态'] == '丧偶') ? 'selected' : ''; ?>>丧偶</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>入职日期</label>
                            <?php
                            $hireDate = '';
                            if ($edit_employee && $edit_employee['入职日期']) {
                                $hireDate = $edit_employee['入职日期']->format('Y-m-d');
                            }
                            ?>
                            <input type="date" name="入职日期" value="<?php echo $hireDate; ?>">
                        </div>
                    </div>
                    
                    <div class="section-title">职位信息</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>所属部门ID</label>
                            <input type="number" name="所属部门id" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['所属部门id']) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>职位ID</label>
                            <input type="number" name="职位id" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['职位id']) : ''; ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>员工状态</label>
                            <select name="员工状态">
                                <option value="在职" <?php echo ($edit_employee && $edit_employee['员工状态'] == '在职') ? 'selected' : ''; ?>>在职</option>
                                <option value="离职" <?php echo ($edit_employee && $edit_employee['员工状态'] == '离职') ? 'selected' : ''; ?>>离职</option>
                                <option value="退休" <?php echo ($edit_employee && $edit_employee['员工状态'] == '退休') ? 'selected' : ''; ?>>退休</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>转正日期</label>
                            <?php
                            $regularDate = '';
                            if ($edit_employee && $edit_employee['转正日期']) {
                                $regularDate = $edit_employee['转正日期']->format('Y-m-d');
                            }
                            ?>
                            <input type="date" name="转正日期" value="<?php echo $regularDate; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>合同到期日期</label>
                            <?php
                            $contractDate = '';
                            if ($edit_employee && $edit_employee['合同到期日期']) {
                                $contractDate = $edit_employee['合同到期日期']->format('Y-m-d');
                            }
                            ?>
                            <input type="date" name="合同到期日期" value="<?php echo $contractDate; ?>">
                        </div>
                    </div>
                    
                    <div class="section-title">紧急联系人</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>紧急联系人</label>
                            <input type="text" name="紧急联系人" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['紧急联系人']) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>紧急联系人电话</label>
                            <input type="tel" name="紧急联系人电话" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['紧急联系人电话']) : ''; ?>">
                        </div>
                    </div>
                    
                    <div class="section-title">财务信息</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>银行卡号</label>
                            <input type="text" name="银行卡号" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['银行卡号']) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>开户行</label>
                            <input type="text" name="开户行" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['开户行']) : ''; ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>社保账号</label>
                            <input type="text" name="社保账号" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['社保账号']) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>公积金账号</label>
                            <input type="text" name="公积金账号" value="<?php echo $edit_employee ? htmlspecialchars($edit_employee['公积金账号']) : ''; ?>">
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 10px; margin-top: 20px;">
                        <button type="submit" class="btn <?php echo $edit_employee ? 'btn-warning' : 'btn-success'; ?>">
                            <?php echo $edit_employee ? '更新信息' : '添加员工'; ?>
                        </button>
                        <?php if ($edit_employee): ?>
                            <button type="button" class="btn btn-secondary" onclick="window.location.href='man_yg.php'">取消编辑</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- 表格区域 -->
            <div class="table-section">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <div class="search-box">
                        <input type="text" id="searchInput" placeholder="搜索员工信息..." onkeyup="filterTable()">
                    </div>
                    <div>
                        <button class="btn btn-primary" onclick="window.location.href='man_yg.php'">刷新数据</button>
                    </div>
                </div>
                
                <div style="overflow-x: auto;">
                    <table id="employeeTable">
                        <thead>
                            <tr>
                                <th>操作</th>
                                <th>ID</th>
                                <th>员工编号</th>
                                <th>姓名</th>
                                <th>性别</th>
                                <th>出生日期</th>
                                <th>身份证号</th>
                                <th>手机号</th>
                                <th>邮箱</th>
                                <th>婚姻状态</th>
                                <th>入职日期</th>
                                <th>部门ID</th>
                                <th>职位ID</th>
                                <th>职位</th>
                                <th>状态</th>
                                <th>转正日期</th>
                                <th>合同到期</th>
                                <th>紧急联系人</th>
                                <th>紧急电话</th>
                                <th>银行卡号</th>
                                <th>开户行</th>
                                <th>社保账号</th>
                                <th>公积金账号</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $sql = "SELECT TOP 50 yg.*, bm.[部门名称], zw.[职位名称] 
                                    FROM [dbo].[员工表] yg
                                    LEFT JOIN [dbo].[部门表] bm ON yg.[所属部门id] = bm.[idbm]
                                    LEFT JOIN [dbo].[职位表] zw ON yg.[职位id] = zw.[idzw]
                                    ORDER BY yg.[idyg] DESC";
                            $stmt = sqlsrv_query($conn, $sql);
                            if ($stmt) {
                                while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                    $birthDate = $row['出生日期'] ? $row['出生日期']->format('Y-m-d') : '';
                                    $hireDate = $row['入职日期'] ? $row['入职日期']->format('Y-m-d') : '';
                                    $regularDate = $row['转正日期'] ? $row['转正日期']->format('Y-m-d') : '';
                                    $contractDate = $row['合同到期日期'] ? $row['合同到期日期']->format('Y-m-d') : '';
                                    
                                    echo "
                                    <tr>
                                        <td class='action-btns'>
                                            <button class='btn btn-primary' onclick=\"editEmployee({$row['idyg']})\">编辑</button>
                                            <button class='btn btn-danger' onclick=\"deleteEmployee({$row['idyg']})\">删除</button>
                                        </td>
                                        <td>{$row['idyg']}</td>
                                        <td>{$row['员工编号']}</td>
                                        <td>{$row['名字']}</td>
                                        <td>{$row['性别']}</td>
                                        <td>{$birthDate}</td>
                                        <td>{$row['身份证号']}</td>
                                        <td>{$row['手机号']}</td>
                                        <td>{$row['邮箱']}</td>
                                        <td>{$row['婚姻状态']}</td>
                                        <td>{$hireDate}</td>
                                        <td>" . htmlspecialchars($row['部门名称'] ?: $row['所属部门id']) . "</td>
                                        <td>{$row['职位id']}</td>
                                        <td>" . htmlspecialchars($row['职位名称'] ?: '') . "</td>
                                        <td>{$row['员工状态']}</td>
                                        <td>{$regularDate}</td>
                                        <td>{$contractDate}</td>
                                        <td>{$row['紧急联系人']}</td>
                                        <td>{$row['紧急联系人电话']}</td>
                                        <td>{$row['银行卡号']}</td>
                                        <td>{$row['开户行']}</td>
                                        <td>{$row['社保账号']}</td>
                                        <td>{$row['公积金账号']}</td>
                                    </tr>";
                                }
                                sqlsrv_free_stmt($stmt);
                            } else {
                                echo "<tr><td colspan='23' style='text-align: center; color: red;'>查询员工表失败: " . print_r(sqlsrv_errors(), true) . "</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        function editEmployee(id) {
            window.location.href = 'man_yg.php?edit_id=' + id;
        }
        
        function deleteEmployee(id) {
            if (confirm('确定要删除这个员工吗？此操作不可恢复！')) {
                window.location.href = 'man_yg.php?delete_id=' + id;
            }
        }
        
        function filterTable() {
            const input = document.getElementById('searchInput');
            const filter = input.value.toLowerCase();
            const table = document.getElementById('employeeTable');
            const tr = table.getElementsByTagName('tr');
            
            for (let i = 1; i < tr.length; i++) {
                const td = tr[i].getElementsByTagName('td');
                let show = false;
                for (let j = 0; j < td.length; j++) {
                    if (td[j]) {
                        if (td[j].innerText.toLowerCase().indexOf(filter) > -1) {
                            show = true;
                            break;
                        }
                    }
                }
                tr[i].style.display = show ? '' : 'none';
            }
        }
    </script>
</body>
</html>
<?php
sqlsrv_close($conn);
ob_end_flush();
?>