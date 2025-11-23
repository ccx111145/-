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
    $delete_sql = "DELETE FROM [dbo].[部门表] WHERE [idbm] = ?";
    $delete_stmt = sqlsrv_query($conn, $delete_sql, array($_GET['delete_id']));
    if ($delete_stmt) {
        $success_message = "部门删除成功！";
    } else {
        $error_message = "删除失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 处理添加/编辑操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['edit_id'])) {
        // 编辑部门
        $sql = "UPDATE [dbo].[部门表] SET 
                [部门编号] = ?, [部门名称] = ?, [上级部门id] = ?, [部门描述] = ?
                WHERE [idbm] = ?";
        $params = array(
            $_POST['部门编号'], $_POST['部门名称'], 
            !empty($_POST['上级部门id']) ? $_POST['上级部门id'] : null,
            $_POST['部门描述'], $_POST['edit_id']
        );
    } else {
        // 添加部门
        $sql = "INSERT INTO [dbo].[部门表] 
                ([部门编号], [部门名称], [上级部门id], [部门描述]) 
                VALUES (?, ?, ?, ?)";
        $params = array(
            $_POST['部门编号'], $_POST['部门名称'], 
            !empty($_POST['上级部门id']) ? $_POST['上级部门id'] : null,
            $_POST['部门描述']
        );
    }
    
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt) {
        $success_message = isset($_POST['edit_id']) ? "部门更新成功！" : "部门添加成功！";
    } else {
        $error_message = "操作失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 获取编辑的部门信息
$edit_department = null;
if (isset($_GET['edit_id'])) {
    $edit_sql = "SELECT * FROM [dbo].[部门表] WHERE [idbm] = ?";
    $edit_stmt = sqlsrv_query($conn, $edit_sql, array($_GET['edit_id']));
    if ($edit_stmt) {
        $edit_department = sqlsrv_fetch_array($edit_stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($edit_stmt);
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>部门职位管理</title>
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
            height: 100px;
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
                <h1>部门管理系统</h1>
                <p>管理部门结构和组织架构</p>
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
                <h3><?php echo $edit_department ? '编辑部门' : '添加部门'; ?></h3>
                <form method="POST">
                    <?php if ($edit_department): ?>
                        <input type="hidden" name="edit_id" value="<?php echo $edit_department['idbm']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>部门编号 *</label>
                            <input type="text" name="部门编号" value="<?php echo $edit_department ? htmlspecialchars($edit_department['部门编号']) : ''; ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>部门名称 *</label>
                            <input type="text" name="部门名称" value="<?php echo $edit_department ? htmlspecialchars($edit_department['部门名称']) : ''; ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>上级部门ID</label>
                        <input type="number" name="上级部门id" value="<?php echo $edit_department ? htmlspecialchars($edit_department['上级部门id']) : ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>部门描述</label>
                        <textarea name="部门描述"><?php echo $edit_department ? htmlspecialchars($edit_department['部门描述']) : ''; ?></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn <?php echo $edit_department ? 'btn-warning' : 'btn-success'; ?>">
                            <?php echo $edit_department ? '更新信息' : '添加部门'; ?>
                        </button>
                        <?php if ($edit_department): ?>
                            <button type="button" class="btn btn-secondary" onclick="window.location.href='man_zw.php'">取消编辑</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- 表格区域 -->
            <div class="table-section">
                <div class="search-box">
                    <input type="text" id="searchInput" placeholder="搜索部门信息..." onkeyup="filterTable()">
                </div>
                
                <div style="overflow-x: auto;">
                    <table id="departmentTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>部门编号</th>
                                <th>部门名称</th>
                                <th>上级部门ID</th>
                                <th>职位数量</th>
                                <th>部门描述</th>
                                <th>状态</th>
                                <th>创建时间</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $sql = "SELECT bm.*, 
                                    COUNT(zw.[idzw]) as [职位数量]
                                    FROM [dbo].[部门表] bm
                                    LEFT JOIN [dbo].[职位表] zw ON bm.[idbm] = zw.[所属部门id]
                                    GROUP BY bm.[idbm], bm.[部门编号], bm.[部门名称], bm.[上级部门id], 
                                             bm.[部门描述], bm.[是否有效], bm.[排序号], bm.[创建时间], bm.[更新时间]
                                    ORDER BY bm.[idbm] DESC";
                            $stmt = sqlsrv_query($conn, $sql);
                            if ($stmt) {
                                while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                    $createTime = $row['创建时间'] ? $row['创建时间']->format('Y-m-d H:i:s') : '';
                                    
                                    echo "
                                    <tr>
                                        <td>{$row['idbm']}</td>
                                        <td>{$row['部门编号']}</td>
                                        <td>{$row['部门名称']}</td>
                                        <td>" . ($row['上级部门id'] ?: '') . "</td>
                                        <td>{$row['职位数量']}</td>
                                        <td>" . htmlspecialchars($row['部门描述'] ?: '') . "</td>
                                        <td>" . ($row['是否有效'] ? '有效' : '无效') . "</td>
                                        <td>{$createTime}</td>
                                        <td class='action-btns'>
                                            <button class='btn btn-primary' onclick=\"editDepartment({$row['idbm']})\">编辑</button>
                                            <button class='btn btn-danger' onclick=\"deleteDepartment({$row['idbm']})\">删除</button>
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
        function editDepartment(id) {
            window.location.href = 'man_zw.php?edit_id=' + id;
        }
        
        function deleteDepartment(id) {
            if (confirm('确定要删除这个部门吗？此操作不可恢复！')) {
                window.location.href = 'man_zw.php?delete_id=' + id;
            }
        }
        
        function filterTable() {
            const input = document.getElementById('searchInput');
            const filter = input.value.toLowerCase();
            const table = document.getElementById('departmentTable');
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