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
    $delete_sql = "DELETE FROM [dbo].[考勤记录表] WHERE [idkq] = ?";
    $delete_stmt = sqlsrv_query($conn, $delete_sql, array($_GET['delete_id']));
    if ($delete_stmt) {
        $success_message = "考勤记录删除成功！";
    } else {
        $error_message = "删除失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 处理添加/编辑操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 验证必填字段
    if (empty($_POST['员工id']) || empty($_POST['打卡日期'])) {
        $error_message = "员工和打卡日期不能为空！";
    } else {
        // 处理日期时间格式
        $punchDate = trim($_POST['打卡日期']);
        
        // 处理上班时间：将 datetime-local 格式转换为 SQL Server 可接受的格式
        $workStart = null;
        if (!empty($_POST['上班时间'])) {
            // datetime-local 格式: "2025-01-15T09:00" 需要转换为 "2025-01-15 09:00:00"
            $workStartInput = trim($_POST['上班时间']);
            $workStart = str_replace('T', ' ', $workStartInput);
            // 如果没有秒数，添加 :00
            if (substr_count($workStart, ':') == 1) {
                $workStart .= ':00';
            }
        }
        
        // 处理下班时间
        $workEnd = null;
        if (!empty($_POST['下班时间'])) {
            $workEndInput = trim($_POST['下班时间']);
            $workEnd = str_replace('T', ' ', $workEndInput);
            // 如果没有秒数，添加 :00
            if (substr_count($workEnd, ':') == 1) {
                $workEnd .= ':00';
            }
        }
        
        // 处理数值字段
        $workHours = null;
        if (!empty($_POST['工作时长']) && is_numeric($_POST['工作时长'])) {
            $workHours = floatval($_POST['工作时长']);
        }
        
        $overtimeHours = null;
        if (!empty($_POST['加班时长']) && is_numeric($_POST['加班时长'])) {
            $overtimeHours = floatval($_POST['加班时长']);
        }
        
        // 处理状态字段，确保有默认值
        $workStartStatus = !empty($_POST['上班状态']) ? trim($_POST['上班状态']) : '正常';
        $workEndStatus = !empty($_POST['下班状态']) ? trim($_POST['下班状态']) : '正常';
        $remark = !empty($_POST['考勤备注']) ? trim($_POST['考勤备注']) : '';
        
        $employeeId = intval($_POST['员工id']);
        
        if (isset($_POST['edit_id']) && !empty($_POST['edit_id'])) {
            // 编辑考勤记录
            $editId = intval($_POST['edit_id']);
            $sql = "UPDATE [dbo].[考勤记录表] SET 
                    [员工id] = ?, 
                    [打卡日期] = CONVERT(DATE, ?, 23), 
                    [上班时间] = CASE WHEN ? IS NULL OR ? = '' THEN NULL ELSE CONVERT(DATETIME2, ?, 120) END, 
                    [上班状态] = ?,
                    [下班时间] = CASE WHEN ? IS NULL OR ? = '' THEN NULL ELSE CONVERT(DATETIME2, ?, 120) END, 
                    [下班状态] = ?, 
                    [工作时长] = ?, 
                    [加班时长] = ?,
                    [考勤备注] = ?, 
                    [更新时间] = GETDATE()
                    WHERE [idkq] = ?";
            $params = array(
                $employeeId,
                $punchDate,
                $workStart, $workStart, $workStart,
                $workStartStatus,
                $workEnd, $workEnd, $workEnd,
                $workEndStatus,
                $workHours,
                $overtimeHours,
                $remark,
                $editId
            );
        } else {
            // 添加考勤记录
            $sql = "INSERT INTO [dbo].[考勤记录表] 
                    ([员工id], [打卡日期], [上班时间], [上班状态], [下班时间], [下班状态], 
                    [工作时长], [加班时长], [考勤备注]) 
                    VALUES (?, 
                            CONVERT(DATE, ?, 23), 
                            CASE WHEN ? IS NULL OR ? = '' THEN NULL ELSE CONVERT(DATETIME2, ?, 120) END, 
                            ?, 
                            CASE WHEN ? IS NULL OR ? = '' THEN NULL ELSE CONVERT(DATETIME2, ?, 120) END, 
                            ?, ?, ?, ?)";
            $params = array(
                $employeeId,
                $punchDate,
                $workStart, $workStart, $workStart,
                $workStartStatus,
                $workEnd, $workEnd, $workEnd,
                $workEndStatus,
                $workHours,
                $overtimeHours,
                $remark
            );
        }
        
        $stmt = sqlsrv_query($conn, $sql, $params);
        if ($stmt) {
            $success_message = isset($_POST['edit_id']) ? "考勤记录更新成功！" : "考勤记录添加成功！";
            // 如果是编辑，重定向到列表页避免重复提交
            if (isset($_POST['edit_id'])) {
                header('Location: man_kq.php');
                exit;
            }
        } else {
            $errors = sqlsrv_errors();
            $error_message = "操作失败";
            if ($errors) {
                $error_message .= ": " . $errors[0]['message'];
                if (isset($errors[0]['SQLSTATE'])) {
                    $error_message .= " (SQLSTATE: " . $errors[0]['SQLSTATE'] . ")";
                }
            }
        }
    }
}

// 获取编辑的考勤记录
$edit_attendance = null;
if (isset($_GET['edit_id'])) {
    $edit_sql = "SELECT * FROM [dbo].[考勤记录表] WHERE [idkq] = ?";
    $edit_stmt = sqlsrv_query($conn, $edit_sql, array($_GET['edit_id']));
    if ($edit_stmt) {
        $edit_attendance = sqlsrv_fetch_array($edit_stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($edit_stmt);
    }
}

// 获取员工列表用于下拉选择
$employees_sql = "SELECT [idyg], [员工编号], [名字] FROM [dbo].[员工表] WHERE [员工状态] = '在职' ORDER BY [员工编号]";
$employees_stmt = sqlsrv_query($conn, $employees_sql);
$employees = array();
if ($employees_stmt) {
    while ($row = sqlsrv_fetch_array($employees_stmt, SQLSRV_FETCH_ASSOC)) {
        $employees[] = $row;
    }
    sqlsrv_free_stmt($employees_stmt);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>考勤管理</title>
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
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div class="logo">
                <h1>考勤管理系统</h1>
                <p>管理员工考勤记录和统计报表</p>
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
                <h3><?php echo $edit_attendance ? '编辑考勤记录' : '添加考勤记录'; ?></h3>
                <form method="POST">
                    <?php if ($edit_attendance): ?>
                        <input type="hidden" name="edit_id" value="<?php echo $edit_attendance['idkq']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label>员工 *</label>
                        <select name="员工id" required>
                            <option value="">请选择员工</option>
                            <?php foreach ($employees as $emp): ?>
                                <option value="<?php echo $emp['idyg']; ?>" 
                                    <?php echo ($edit_attendance && $edit_attendance['员工id'] == $emp['idyg']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($emp['员工编号'] . ' - ' . $emp['名字']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>打卡日期 *</label>
                        <?php
                        $punchDate = '';
                        if ($edit_attendance && $edit_attendance['打卡日期']) {
                            $punchDate = $edit_attendance['打卡日期']->format('Y-m-d');
                        }
                        ?>
                        <input type="date" name="打卡日期" value="<?php echo $punchDate; ?>" required>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>上班时间</label>
                            <?php
                            $workStart = '';
                            if ($edit_attendance && $edit_attendance['上班时间']) {
                                $workStart = $edit_attendance['上班时间']->format('Y-m-d\TH:i');
                            }
                            ?>
                            <input type="datetime-local" name="上班时间" value="<?php echo $workStart; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>上班状态</label>
                            <select name="上班状态">
                                <option value="正常" <?php echo ($edit_attendance && $edit_attendance['上班状态'] == '正常') ? 'selected' : ''; ?>>正常</option>
                                <option value="迟到" <?php echo ($edit_attendance && $edit_attendance['上班状态'] == '迟到') ? 'selected' : ''; ?>>迟到</option>
                                <option value="缺勤" <?php echo ($edit_attendance && $edit_attendance['上班状态'] == '缺勤') ? 'selected' : ''; ?>>缺勤</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>下班时间</label>
                            <?php
                            $workEnd = '';
                            if ($edit_attendance && $edit_attendance['下班时间']) {
                                $workEnd = $edit_attendance['下班时间']->format('Y-m-d\TH:i');
                            }
                            ?>
                            <input type="datetime-local" name="下班时间" value="<?php echo $workEnd; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>下班状态</label>
                            <select name="下班状态">
                                <option value="正常" <?php echo ($edit_attendance && $edit_attendance['下班状态'] == '正常') ? 'selected' : ''; ?>>正常</option>
                                <option value="早退" <?php echo ($edit_attendance && $edit_attendance['下班状态'] == '早退') ? 'selected' : ''; ?>>早退</option>
                                <option value="缺勤" <?php echo ($edit_attendance && $edit_attendance['下班状态'] == '缺勤') ? 'selected' : ''; ?>>缺勤</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>工作时长（小时）</label>
                            <input type="number" step="0.01" name="工作时长" value="<?php echo $edit_attendance ? htmlspecialchars($edit_attendance['工作时长']) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>加班时长（小时）</label>
                            <input type="number" step="0.01" name="加班时长" value="<?php echo $edit_attendance ? htmlspecialchars($edit_attendance['加班时长']) : ''; ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>考勤备注</label>
                        <textarea name="考勤备注" rows="3" style="width: 100%; padding: 8px 10px; border: 1px solid #ddd; border-radius: 5px; font-size: 13px;"><?php echo $edit_attendance ? htmlspecialchars($edit_attendance['考勤备注']) : ''; ?></textarea>
                    </div>
                    
                    <div style="display: flex; gap: 10px; margin-top: 20px;">
                        <button type="submit" class="btn btn-primary"><?php echo $edit_attendance ? '更新记录' : '添加记录'; ?></button>
                        <?php if ($edit_attendance): ?>
                            <button type="button" class="btn btn-secondary" onclick="window.location.href='man_kq.php'">取消编辑</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- 表格区域 -->
            <div class="table-section">
                <div class="search-box">
                    <input type="text" id="searchInput" placeholder="搜索考勤记录..." onkeyup="filterTable()">
                </div>
                <div style="overflow-x: auto;">
                    <table id="attendanceTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>员工编号</th>
                                <th>员工姓名</th>
                                <th>打卡日期</th>
                                <th>上班时间</th>
                                <th>上班状态</th>
                                <th>下班时间</th>
                                <th>下班状态</th>
                                <th>工作时长</th>
                                <th>加班时长</th>
                                <th>备注</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $sql = "SELECT kq.*, yg.[员工编号], yg.[名字] 
                                    FROM [dbo].[考勤记录表] kq
                                    LEFT JOIN [dbo].[员工表] yg ON kq.[员工id] = yg.[idyg]
                                    ORDER BY kq.[打卡日期] DESC, kq.[idkq] DESC";
                            $stmt = sqlsrv_query($conn, $sql);
                            if ($stmt) {
                                while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                    $punchDate = $row['打卡日期'] ? $row['打卡日期']->format('Y-m-d') : '';
                                    $workStart = $row['上班时间'] ? $row['上班时间']->format('Y-m-d H:i') : '';
                                    $workEnd = $row['下班时间'] ? $row['下班时间']->format('Y-m-d H:i') : '';
                                    
                                    echo "
                                    <tr>
                                        <td>{$row['idkq']}</td>
                                        <td>{$row['员工编号']}</td>
                                        <td>{$row['名字']}</td>
                                        <td>{$punchDate}</td>
                                        <td>{$workStart}</td>
                                        <td>{$row['上班状态']}</td>
                                        <td>{$workEnd}</td>
                                        <td>{$row['下班状态']}</td>
                                        <td>{$row['工作时长']}</td>
                                        <td>{$row['加班时长']}</td>
                                        <td>" . htmlspecialchars($row['考勤备注']) . "</td>
                                        <td class='action-btns'>
                                            <button class='btn btn-warning' onclick=\"window.location.href='?edit_id={$row['idkq']}'\">编辑</button>
                                            <button class='btn btn-danger' onclick=\"if(confirm('确定删除这条记录吗？')) window.location.href='?delete_id={$row['idkq']}'\">删除</button>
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
        function filterTable() {
            var input = document.getElementById('searchInput');
            var filter = input.value.toLowerCase();
            var table = document.getElementById('attendanceTable');
            var tr = table.getElementsByTagName('tr');
            
            for (var i = 1; i < tr.length; i++) {
                var td = tr[i].getElementsByTagName('td');
                var found = false;
                for (var j = 0; j < td.length; j++) {
                    if (td[j]) {
                        var txtValue = td[j].textContent || td[j].innerText;
                        if (txtValue.toLowerCase().indexOf(filter) > -1) {
                            found = true;
                            break;
                        }
                    }
                }
                tr[i].style.display = found ? '' : 'none';
            }
        }
    </script>
</body>
</html>
<?php
sqlsrv_close($conn);
ob_end_flush();
?>

