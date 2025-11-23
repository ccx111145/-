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
    $delete_sql = "DELETE FROM [dbo].[员工变动表] WHERE [idtr] = ?";
    $delete_stmt = sqlsrv_query($conn, $delete_sql, array($_GET['delete_id']));
    if ($delete_stmt) {
        $success_message = "员工变动记录删除成功！";
    } else {
        $error_message = "删除失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 处理添加/编辑操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['edit_id'])) {
        // 编辑员工变动
        $sql = "UPDATE [dbo].[员工变动表] SET 
                [员工id] = ?, [变动类型] = ?, [变动日期] = ?, [原部门id] = ?, 
                [新部门id] = ?, [变动原因] = ?, [备注] = ?, [操作人id] = ?
                WHERE [idtr] = ?";
        $params = array(
            $_POST['员工id'], $_POST['变动类型'], $_POST['变动日期'], 
            $_POST['原部门id'], $_POST['新部门id'], $_POST['变动原因'], 
            $_POST['备注'], $_POST['操作人id'], $_POST['edit_id']
        );
    } else {
        // 添加员工变动
        $sql = "INSERT INTO [dbo].[员工变动表] 
                ([员工id], [变动类型], [变动日期], [原部门id], [新部门id], [变动原因], [备注], [操作人id]) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $params = array(
            $_POST['员工id'], $_POST['变动类型'], $_POST['变动日期'], 
            $_POST['原部门id'], $_POST['新部门id'], $_POST['变动原因'], 
            $_POST['备注'], $_POST['操作人id']
        );
    }
    
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt) {
        $success_message = isset($_POST['edit_id']) ? "员工变动记录更新成功！" : "员工变动记录添加成功！";
    } else {
        $error_message = "操作失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 获取编辑的员工变动信息
$edit_change = null;
if (isset($_GET['edit_id'])) {
    $edit_sql = "SELECT * FROM [dbo].[员工变动表] WHERE [idtr] = ?";
    $edit_stmt = sqlsrv_query($conn, $edit_sql, array($_GET['edit_id']));
    if ($edit_stmt) {
        $edit_change = sqlsrv_fetch_array($edit_stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($edit_stmt);
    }
}

// 获取员工列表和部门列表用于下拉选择
$employees = array();
$departments = array();

$employee_sql = "SELECT [idyg], [员工编号], [名字] FROM [dbo].[员工表]";
$employee_stmt = sqlsrv_query($conn, $employee_sql);
if ($employee_stmt) {
    while ($row = sqlsrv_fetch_array($employee_stmt, SQLSRV_FETCH_ASSOC)) {
        $employees[] = $row;
    }
    sqlsrv_free_stmt($employee_stmt);
}

$department_sql = "SELECT [idbm], [部门编号], [部门名称] FROM [dbo].[部门表]";
$department_stmt = sqlsrv_query($conn, $department_sql);
if ($department_stmt) {
    while ($row = sqlsrv_fetch_array($department_stmt, SQLSRV_FETCH_ASSOC)) {
        $departments[] = $row;
    }
    sqlsrv_free_stmt($department_stmt);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>员工变动管理</title>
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
            grid-template-columns: 400px 1fr;
            gap: 20px;
        }
        
        .form-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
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
            height: 80px;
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
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div class="logo">
                <h1>员工变动管理系统</h1>
                <p>管理员工部门调动、职位变更等变动记录</p>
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
                <h3><?php echo $edit_change ? '编辑员工变动记录' : '添加员工变动记录'; ?></h3>
                <form method="POST">
                    <?php if ($edit_change): ?>
                        <input type="hidden" name="edit_id" value="<?php echo $edit_change['idtr']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>员工 *</label>
                            <select name="员工id" required>
                                <option value="">请选择员工</option>
                                <?php foreach ($employees as $employee): ?>
                                    <option value="<?php echo $employee['idyg']; ?>" 
                                        <?php echo ($edit_change && $edit_change['员工id'] == $employee['idyg']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($employee['员工编号'] . ' - ' . $employee['名字']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>变动类型 *</label>
                            <select name="变动类型" required>
                                <option value="">请选择变动类型</option>
                                <option value="部门调动" <?php echo ($edit_change && $edit_change['变动类型'] == '部门调动') ? 'selected' : ''; ?>>部门调动</option>
                                <option value="职位变更" <?php echo ($edit_change && $edit_change['变动类型'] == '职位变更') ? 'selected' : ''; ?>>职位变更</option>
                                <option value="晋升" <?php echo ($edit_change && $edit_change['变动类型'] == '晋升') ? 'selected' : ''; ?>>晋升</option>
                                <option value="降职" <?php echo ($edit_change && $edit_change['变动类型'] == '降职') ? 'selected' : ''; ?>>降职</option>
                                <option value="离职" <?php echo ($edit_change && $edit_change['变动类型'] == '离职') ? 'selected' : ''; ?>>离职</option>
                                <option value="入职" <?php echo ($edit_change && $edit_change['变动类型'] == '入职') ? 'selected' : ''; ?>>入职</option>
                                <option value="转正" <?php echo ($edit_change && $edit_change['变动类型'] == '转正') ? 'selected' : ''; ?>>转正</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>变动日期 *</label>
                            <?php
                            $changeDate = '';
                            if ($edit_change && $edit_change['变动日期']) {
                                $changeDate = $edit_change['变动日期']->format('Y-m-d');
                            }
                            ?>
                            <input type="date" name="变动日期" value="<?php echo $changeDate; ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>操作人ID</label>
                            <input type="number" name="操作人id" value="<?php echo $edit_change ? htmlspecialchars($edit_change['操作人id']) : htmlspecialchars($_SESSION['user_id']); ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>原部门</label>
                            <select name="原部门id">
                                <option value="">请选择原部门</option>
                                <?php foreach ($departments as $department): ?>
                                    <option value="<?php echo $department['idbm']; ?>" 
                                        <?php echo ($edit_change && $edit_change['原部门id'] == $department['idbm']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($department['部门编号'] . ' - ' . $department['部门名称']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>新部门</label>
                            <select name="新部门id">
                                <option value="">请选择新部门</option>
                                <?php foreach ($departments as $department): ?>
                                    <option value="<?php echo $department['idbm']; ?>" 
                                        <?php echo ($edit_change && $edit_change['新部门id'] == $department['idbm']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($department['部门编号'] . ' - ' . $department['部门名称']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>变动原因</label>
                        <textarea name="变动原因"><?php echo $edit_change ? htmlspecialchars($edit_change['变动原因']) : ''; ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>备注</label>
                        <textarea name="备注"><?php echo $edit_change ? htmlspecialchars($edit_change['备注']) : ''; ?></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn <?php echo $edit_change ? 'btn-warning' : 'btn-success'; ?>">
                            <?php echo $edit_change ? '更新记录' : '添加变动记录'; ?>
                        </button>
                        <?php if ($edit_change): ?>
                            <button type="button" class="btn btn-secondary" onclick="window.location.href='man_ygbd.php'">取消编辑</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- 表格区域 -->
            <div class="table-section">
                <div class="search-box">
                    <input type="text" id="searchInput" placeholder="搜索员工变动信息..." onkeyup="filterTable()">
                </div>
                
                <div style="overflow-x: auto;">
                    <table id="changeTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>员工ID</th>
                                <th>变动类型</th>
                                <th>变动日期</th>
                                <th>原部门ID</th>
                                <th>新部门ID</th>
                                <th>变动原因</th>
                                <th>备注</th>
                                <th>操作人ID</th>
                                <th>创建时间</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $sql = "SELECT * FROM [dbo].[员工变动表] ORDER BY [idtr] DESC";
                            $stmt = sqlsrv_query($conn, $sql);
                            if ($stmt) {
                                while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                    $changeDate = $row['变动日期'] ? $row['变动日期']->format('Y-m-d') : '';
                                    $createTime = $row['创建时间'] ? $row['创建时间']->format('Y-m-d H:i:s') : '';
                                    echo "
                                    <tr>
                                        <td>{$row['idtr']}</td>
                                        <td>{$row['员工id']}</td>
                                        <td>{$row['变动类型']}</td>
                                        <td>{$changeDate}</td>
                                        <td>{$row['原部门id']}</td>
                                        <td>{$row['新部门id']}</td>
                                        <td>{$row['变动原因']}</td>
                                        <td>{$row['备注']}</td>
                                        <td>{$row['操作人id']}</td>
                                        <td>{$createTime}</td>
                                        <td class='action-btns'>
                                            <button class='btn btn-primary' onclick=\"editChange({$row['idtr']})\">编辑</button>
                                            <button class='btn btn-danger' onclick=\"deleteChange({$row['idtr']})\">删除</button>
                                        </td>
                                    </tr>";
                                }
                                sqlsrv_free_stmt($stmt);
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        function editChange(id) {
            window.location.href = 'man_ygbd.php?edit_id=' + id;
        }
        
        function deleteChange(id) {
            if (confirm('确定要删除这个员工变动记录吗？此操作不可恢复！')) {
                window.location.href = 'man_ygbd.php?delete_id=' + id;
            }
        }
        
        function filterTable() {
            const input = document.getElementById('searchInput');
            const filter = input.value.toLowerCase();
            const table = document.getElementById('changeTable');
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