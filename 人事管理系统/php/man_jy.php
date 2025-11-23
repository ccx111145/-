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
    $delete_sql = "DELETE FROM [dbo].[员工教育表] WHERE [idedu] = ?";
    $delete_stmt = sqlsrv_query($conn, $delete_sql, array($_GET['delete_id']));
    if ($delete_stmt) {
        header('Location: man_jy.php?success=delete');
        exit;
    } else {
        $error_message = "删除失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 处理成功消息
if (isset($_GET['success'])) {
    if ($_GET['success'] == 'delete') {
        $success_message = "教育信息删除成功！";
    } elseif ($_GET['success'] == 'update') {
        $success_message = "教育信息更新成功！";
    } elseif ($_GET['success'] == 'add') {
        $success_message = "教育信息添加成功！";
    }
}

// 处理添加/编辑操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 处理是否最高学历字段（BIT类型：是=1，否=0）
    $isHighest = (isset($_POST['是否最高学历']) && $_POST['是否最高学历'] == '是') ? 1 : 0;
    
    if (isset($_POST['edit_id'])) {
        // 编辑教育信息
        $sql = "UPDATE [dbo].[员工教育表] SET 
                [员工id] = ?, [学历层次] = ?, [学校名称] = ?, [专业] = ?, 
                [学历证书编号] = ?, [学位证书编号] = ?, [入学时间] = ?, 
                [毕业时间] = ?, [是否最高学历] = ?
                WHERE [idedu] = ?";
        $params = array(
            $_POST['员工id'], $_POST['学历层次'], $_POST['学校名称'], $_POST['专业'],
            $_POST['学历证书编号'], $_POST['学位证书编号'], 
            !empty($_POST['入学时间']) ? $_POST['入学时间'] : null,
            !empty($_POST['毕业时间']) ? $_POST['毕业时间'] : null,
            $isHighest, $_POST['edit_id']
        );
    } else {
        // 添加教育信息
        $sql = "INSERT INTO [dbo].[员工教育表] 
                ([员工id], [学历层次], [学校名称], [专业], [学历证书编号], [学位证书编号], 
                [入学时间], [毕业时间], [是否最高学历]) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $params = array(
            $_POST['员工id'], $_POST['学历层次'], $_POST['学校名称'], $_POST['专业'],
            $_POST['学历证书编号'], $_POST['学位证书编号'], 
            !empty($_POST['入学时间']) ? $_POST['入学时间'] : null,
            !empty($_POST['毕业时间']) ? $_POST['毕业时间'] : null,
            $isHighest
        );
    }
    
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt) {
        // 重定向以避免重复提交
        header('Location: man_jy.php?success=' . (isset($_POST['edit_id']) ? 'update' : 'add'));
        exit;
    } else {
        $error_message = "操作失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 获取编辑的教育信息
$edit_education = null;
if (isset($_GET['edit_id'])) {
$edit_sql = "SELECT * FROM [dbo].[员工教育表] WHERE [idedu] = ?";
    $edit_stmt = sqlsrv_query($conn, $edit_sql, array($_GET['edit_id']));
    if ($edit_stmt) {
        $edit_education = sqlsrv_fetch_array($edit_stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($edit_stmt);
    }
}

// 获取员工列表用于下拉选择
$employees = array();
$employee_sql = "SELECT [idyg], [员工编号], [名字] FROM [dbo].[员工表]";
$employee_stmt = sqlsrv_query($conn, $employee_sql);
if ($employee_stmt) {
    while ($row = sqlsrv_fetch_array($employee_stmt, SQLSRV_FETCH_ASSOC)) {
        $employees[] = $row;
    }
    sqlsrv_free_stmt($employee_stmt);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>教育信息管理</title>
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
        
        input, select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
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
                <h1>教育信息管理系统</h1>
                <p>管理员工学历、专业、毕业院校等信息</p>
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
            <div class="alert alert-success"><?php echo htmlspecialchars($success_message); ?></div>
        <?php endif; ?>
        <?php if (isset($error_message)): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <div class="management-panel">
            <!-- 表单区域 -->
            <div class="form-section">
                <h3><?php echo $edit_education ? '编辑教育信息' : '添加教育信息'; ?></h3>
                <form method="POST">
                    <?php if ($edit_education): ?>
                        <input type="hidden" name="edit_id" value="<?php echo $edit_education['idedu']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label>员工 *</label>
                        <select name="员工id" required>
                            <option value="">请选择员工</option>
                            <?php foreach ($employees as $employee): ?>
                                <option value="<?php echo $employee['idyg']; ?>" 
                                    <?php echo ($edit_education && $edit_education['员工id'] == $employee['idyg']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($employee['员工编号'] . ' - ' . $employee['名字']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>学历层次 *</label>
                            <select name="学历层次" required>
                                <option value="">请选择学历层次</option>
                                <option value="博士" <?php echo ($edit_education && $edit_education['学历层次'] == '博士') ? 'selected' : ''; ?>>博士</option>
                                <option value="硕士" <?php echo ($edit_education && $edit_education['学历层次'] == '硕士') ? 'selected' : ''; ?>>硕士</option>
                                <option value="本科" <?php echo ($edit_education && $edit_education['学历层次'] == '本科') ? 'selected' : ''; ?>>本科</option>
                                <option value="大专" <?php echo ($edit_education && $edit_education['学历层次'] == '大专') ? 'selected' : ''; ?>>大专</option>
                                <option value="中专" <?php echo ($edit_education && $edit_education['学历层次'] == '中专') ? 'selected' : ''; ?>>中专</option>
                                <option value="高中" <?php echo ($edit_education && $edit_education['学历层次'] == '高中') ? 'selected' : ''; ?>>高中</option>
                                <option value="初中" <?php echo ($edit_education && $edit_education['学历层次'] == '初中') ? 'selected' : ''; ?>>初中</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>是否最高学历</label>
                            <select name="是否最高学历">
                                <?php
                                $isHighest = $edit_education ? (is_bool($edit_education['是否最高学历']) ? $edit_education['是否最高学历'] : ($edit_education['是否最高学历'] == 1 || $edit_education['是否最高学历'] == '是')) : false;
                                ?>
                                <option value="是" <?php echo $isHighest ? 'selected' : ''; ?>>是</option>
                                <option value="否" <?php echo !$isHighest ? 'selected' : ''; ?>>否</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>学校名称 *</label>
                        <input type="text" name="学校名称" value="<?php echo $edit_education ? htmlspecialchars($edit_education['学校名称']) : ''; ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>专业</label>
                        <input type="text" name="专业" value="<?php echo $edit_education ? htmlspecialchars($edit_education['专业']) : ''; ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>学历证书编号</label>
                            <input type="text" name="学历证书编号" value="<?php echo $edit_education ? htmlspecialchars($edit_education['学历证书编号']) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>学位证书编号</label>
                            <input type="text" name="学位证书编号" value="<?php echo $edit_education ? htmlspecialchars($edit_education['学位证书编号']) : ''; ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>入学时间</label>
                            <?php
                            $startDate = '';
                            if ($edit_education && $edit_education['入学时间']) {
                                $startDate = $edit_education['入学时间']->format('Y-m-d');
                            }
                            ?>
                            <input type="date" name="入学时间" value="<?php echo $startDate; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>毕业时间</label>
                            <?php
                            $endDate = '';
                            if ($edit_education && $edit_education['毕业时间']) {
                                $endDate = $edit_education['毕业时间']->format('Y-m-d');
                            }
                            ?>
                            <input type="date" name="毕业时间" value="<?php echo $endDate; ?>">
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn <?php echo $edit_education ? 'btn-warning' : 'btn-success'; ?>">
                            <?php echo $edit_education ? '更新信息' : '添加教育信息'; ?>
                        </button>
                        <?php if ($edit_education): ?>
                            <button type="button" class="btn btn-secondary" onclick="window.location.href='man_jy.php'">取消编辑</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- 表格区域 -->
            <div class="table-section">
                <div class="search-box">
                    <input type="text" id="searchInput" placeholder="搜索教育信息..." onkeyup="filterTable()">
                </div>
                
                <div style="overflow-x: auto;">
                    <table id="educationTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>员工编号</th>
                                <th>员工姓名</th>
                                <th>学历层次</th>
                                <th>学校名称</th>
                                <th>专业</th>
                                <th>学历证书编号</th>
                                <th>学位证书编号</th>
                                <th>入学时间</th>
                                <th>毕业时间</th>
                                <th>是否最高学历</th>
                                <th>创建时间</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $sql = "SELECT edu.*, yg.[员工编号], yg.[名字] 
                                    FROM [dbo].[员工教育表] edu
                                    LEFT JOIN [dbo].[员工表] yg ON edu.[员工id] = yg.[idyg]
                                    ORDER BY edu.[idedu] DESC";
                            $stmt = sqlsrv_query($conn, $sql);
                            $hasData = false;
                            if ($stmt) {
                                while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                    $hasData = true;
                                    $startDate = $row['入学时间'] ? $row['入学时间']->format('Y-m-d') : '';
                                    $endDate = $row['毕业时间'] ? $row['毕业时间']->format('Y-m-d') : '';
                                    $createTime = $row['创建时间'] ? $row['创建时间']->format('Y-m-d H:i:s') : '';
                                    // 处理是否最高学历（BIT类型：1=是，0=否）
                                    $isHighest = (is_bool($row['是否最高学历']) ? $row['是否最高学历'] : ($row['是否最高学历'] == 1)) ? '是' : '否';
                                    $employeeCode = htmlspecialchars($row['员工编号'] ?: '');
                                    $employeeName = htmlspecialchars($row['名字'] ?: '');
                                    $educationLevel = htmlspecialchars($row['学历层次'] ?: '');
                                    $schoolName = htmlspecialchars($row['学校名称'] ?: '');
                                    $major = htmlspecialchars($row['专业'] ?: '');
                                    $degreeCert = htmlspecialchars($row['学历证书编号'] ?: '');
                                    $degreeCert2 = htmlspecialchars($row['学位证书编号'] ?: '');
                                    
                                    echo "
                                    <tr>
                                        <td>{$row['idedu']}</td>
                                        <td>{$employeeCode}</td>
                                        <td>{$employeeName}</td>
                                        <td>{$educationLevel}</td>
                                        <td>{$schoolName}</td>
                                        <td>{$major}</td>
                                        <td>{$degreeCert}</td>
                                        <td>{$degreeCert2}</td>
                                        <td>{$startDate}</td>
                                        <td>{$endDate}</td>
                                        <td>{$isHighest}</td>
                                        <td>{$createTime}</td>
                                        <td class='action-btns'>
                                            <button class='btn btn-primary' onclick=\"editEducation({$row['idedu']})\">编辑</button>
                                            <button class='btn btn-danger' onclick=\"deleteEducation({$row['idedu']})\">删除</button>
                                        </td>
                                    </tr>";
                                }
                                sqlsrv_free_stmt($stmt);
                                
                                if (!$hasData) {
                                    echo "<tr><td colspan='13' style='text-align: center; padding: 30px; color: #7f8c8d;'>暂无教育信息数据，请添加教育信息</td></tr>";
                                }
                            } else {
                                echo "<tr><td colspan='13' style='text-align: center; padding: 30px; color: #e74c3c;'>查询失败: " . htmlspecialchars(print_r(sqlsrv_errors(), true)) . "</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        function editEducation(id) {
            window.location.href = 'man_jy.php?edit_id=' + id;
        }
        
        function deleteEducation(id) {
            if (confirm('确定要删除这个教育信息吗？此操作不可恢复！')) {
                window.location.href = 'man_jy.php?delete_id=' + id;
            }
        }
        
        function filterTable() {
            const input = document.getElementById('searchInput');
            const filter = input.value.toLowerCase();
            const table = document.getElementById('educationTable');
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