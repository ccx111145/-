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
    $delete_sql = "DELETE FROM [dbo].[薪资记录表] WHERE [idxz] = ?";
    $delete_stmt = sqlsrv_query($conn, $delete_sql, array($_GET['delete_id']));
    if ($delete_stmt) {
        $success_message = "薪资记录删除成功！";
    } else {
        $error_message = "删除失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 处理添加/编辑操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 计算应发工资和实发工资
    $基本工资 = floatval($_POST['基本工资'] ?? 0);
    $岗位津贴 = floatval($_POST['岗位津贴'] ?? 0);
    $绩效奖金 = floatval($_POST['绩效奖金'] ?? 0);
    $加班工资 = floatval($_POST['加班工资'] ?? 0);
    $考勤扣款 = floatval($_POST['考勤扣款'] ?? 0);
    $社保扣款 = floatval($_POST['社保扣款'] ?? 0);
    $个税扣款 = floatval($_POST['个税扣款'] ?? 0);
    
    $应发工资 = $基本工资 + $岗位津贴 + $绩效奖金 + $加班工资;
    $实发工资 = $应发工资 - $考勤扣款 - $社保扣款 - $个税扣款;
    
    if (isset($_POST['edit_id'])) {
        // 编辑薪资记录
        $sql = "UPDATE [dbo].[薪资记录表] SET 
                [员工id] = ?, [发薪月份] = ?, [基本工资] = ?, [岗位津贴] = ?,
                [绩效奖金] = ?, [加班工资] = ?, [考勤扣款] = ?, [社保扣款] = ?,
                [个税扣款] = ?, [应发工资] = ?, [实发工资] = ?,
                [发放状态] = ?, [发放日期] = ?, [更新时间] = GETDATE()
                WHERE [idxz] = ?";
        $params = array(
            $_POST['员工id'], $_POST['发薪月份'],
            $基本工资, $岗位津贴, $绩效奖金, $加班工资,
            $考勤扣款, $社保扣款, $个税扣款,
            $应发工资, $实发工资,
            $_POST['发放状态'],
            $_POST['发放日期'] ? $_POST['发放日期'] : null,
            $_POST['edit_id']
        );
    } else {
        // 添加薪资记录
        $sql = "INSERT INTO [dbo].[薪资记录表] 
                ([员工id], [发薪月份], [基本工资], [岗位津贴], [绩效奖金], [加班工资],
                [考勤扣款], [社保扣款], [个税扣款], [应发工资], [实发工资], [发放状态], [发放日期]) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $params = array(
            $_POST['员工id'], $_POST['发薪月份'],
            $基本工资, $岗位津贴, $绩效奖金, $加班工资,
            $考勤扣款, $社保扣款, $个税扣款,
            $应发工资, $实发工资,
            $_POST['发放状态'],
            $_POST['发放日期'] ? $_POST['发放日期'] : null
        );
    }
    
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt) {
        $success_message = isset($_POST['edit_id']) ? "薪资记录更新成功！" : "薪资记录添加成功！";
    } else {
        $error_message = "操作失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 获取编辑的薪资记录
$edit_salary = null;
if (isset($_GET['edit_id'])) {
    $edit_sql = "SELECT * FROM [dbo].[薪资记录表] WHERE [idxz] = ?";
    $edit_stmt = sqlsrv_query($conn, $edit_sql, array($_GET['edit_id']));
    if ($edit_stmt) {
        $edit_salary = sqlsrv_fetch_array($edit_stmt, SQLSRV_FETCH_ASSOC);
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
    <title>薪资管理</title>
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
        
        .calc-result {
            background: #e7f3ff;
            padding: 10px;
            border-radius: 5px;
            margin-top: 10px;
        }
        
        .calc-result strong {
            color: #0066cc;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div class="logo">
                <h1>薪资管理系统</h1>
                <p>管理员工薪资计算和发放记录</p>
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
                <h3><?php echo $edit_salary ? '编辑薪资记录' : '添加薪资记录'; ?></h3>
                <form method="POST" id="salaryForm" oninput="calculateSalary()">
                    <?php if ($edit_salary): ?>
                        <input type="hidden" name="edit_id" value="<?php echo $edit_salary['idxz']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label>员工 *</label>
                        <select name="员工id" required>
                            <option value="">请选择员工</option>
                            <?php foreach ($employees as $emp): ?>
                                <option value="<?php echo $emp['idyg']; ?>" 
                                    <?php echo ($edit_salary && $edit_salary['员工id'] == $emp['idyg']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($emp['员工编号'] . ' - ' . $emp['名字']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>发薪月份 *</label>
                        <?php
                        $salaryMonth = '';
                        if ($edit_salary && $edit_salary['发薪月份']) {
                            $salaryMonth = $edit_salary['发薪月份']->format('Y-m-d');
                        }
                        ?>
                        <input type="date" name="发薪月份" value="<?php echo $salaryMonth; ?>" required>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>基本工资</label>
                            <input type="number" step="0.01" name="基本工资" id="基本工资" 
                                value="<?php echo $edit_salary ? htmlspecialchars($edit_salary['基本工资']) : '0'; ?>" 
                                oninput="calculateSalary()">
                        </div>
                        
                        <div class="form-group">
                            <label>岗位津贴</label>
                            <input type="number" step="0.01" name="岗位津贴" id="岗位津贴" 
                                value="<?php echo $edit_salary ? htmlspecialchars($edit_salary['岗位津贴']) : '0'; ?>" 
                                oninput="calculateSalary()">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>绩效奖金</label>
                            <input type="number" step="0.01" name="绩效奖金" id="绩效奖金" 
                                value="<?php echo $edit_salary ? htmlspecialchars($edit_salary['绩效奖金']) : '0'; ?>" 
                                oninput="calculateSalary()">
                        </div>
                        
                        <div class="form-group">
                            <label>加班工资</label>
                            <input type="number" step="0.01" name="加班工资" id="加班工资" 
                                value="<?php echo $edit_salary ? htmlspecialchars($edit_salary['加班工资']) : '0'; ?>" 
                                oninput="calculateSalary()">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>考勤扣款</label>
                            <input type="number" step="0.01" name="考勤扣款" id="考勤扣款" 
                                value="<?php echo $edit_salary ? htmlspecialchars($edit_salary['考勤扣款']) : '0'; ?>" 
                                oninput="calculateSalary()">
                        </div>
                        
                        <div class="form-group">
                            <label>社保扣款</label>
                            <input type="number" step="0.01" name="社保扣款" id="社保扣款" 
                                value="<?php echo $edit_salary ? htmlspecialchars($edit_salary['社保扣款']) : '0'; ?>" 
                                oninput="calculateSalary()">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>个税扣款</label>
                        <input type="number" step="0.01" name="个税扣款" id="个税扣款" 
                            value="<?php echo $edit_salary ? htmlspecialchars($edit_salary['个税扣款']) : '0'; ?>" 
                            oninput="calculateSalary()">
                    </div>
                    
                    <div class="calc-result">
                        <div><strong>应发工资：</strong><span id="应发工资显示">0.00</span> 元</div>
                        <div><strong>实发工资：</strong><span id="实发工资显示">0.00</span> 元</div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>发放状态</label>
                            <select name="发放状态">
                                <option value="未发放" <?php echo ($edit_salary && $edit_salary['发放状态'] == '未发放') ? 'selected' : ''; ?>>未发放</option>
                                <option value="已发放" <?php echo ($edit_salary && $edit_salary['发放状态'] == '已发放') ? 'selected' : ''; ?>>已发放</option>
                                <option value="发放失败" <?php echo ($edit_salary && $edit_salary['发放状态'] == '发放失败') ? 'selected' : ''; ?>>发放失败</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>发放日期</label>
                            <?php
                            $payDate = '';
                            if ($edit_salary && $edit_salary['发放日期']) {
                                $payDate = $edit_salary['发放日期']->format('Y-m-d');
                            }
                            ?>
                            <input type="date" name="发放日期" value="<?php echo $payDate; ?>">
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 10px; margin-top: 20px;">
                        <button type="submit" class="btn btn-primary"><?php echo $edit_salary ? '更新记录' : '添加记录'; ?></button>
                        <?php if ($edit_salary): ?>
                            <button type="button" class="btn btn-secondary" onclick="window.location.href='man_xz.php'">取消编辑</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- 表格区域 -->
            <div class="table-section">
                <div class="search-box">
                    <input type="text" id="searchInput" placeholder="搜索薪资记录..." onkeyup="filterTable()">
                </div>
                <div style="overflow-x: auto;">
                    <table id="salaryTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>员工编号</th>
                                <th>员工姓名</th>
                                <th>发薪月份</th>
                                <th>基本工资</th>
                                <th>岗位津贴</th>
                                <th>绩效奖金</th>
                                <th>加班工资</th>
                                <th>应发工资</th>
                                <th>实发工资</th>
                                <th>发放状态</th>
                                <th>发放日期</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $sql = "SELECT xz.*, yg.[员工编号], yg.[名字] 
                                    FROM [dbo].[薪资记录表] xz
                                    LEFT JOIN [dbo].[员工表] yg ON xz.[员工id] = yg.[idyg]
                                    ORDER BY xz.[发薪月份] DESC, xz.[idxz] DESC";
                            $stmt = sqlsrv_query($conn, $sql);
                            if ($stmt) {
                                while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                    $salaryMonth = $row['发薪月份'] ? $row['发薪月份']->format('Y-m-d') : '';
                                    $payDate = $row['发放日期'] ? $row['发放日期']->format('Y-m-d') : '';
                                    
                                    echo "
                                    <tr>
                                        <td>{$row['idxz']}</td>
                                        <td>{$row['员工编号']}</td>
                                        <td>{$row['名字']}</td>
                                        <td>{$salaryMonth}</td>
                                        <td>" . number_format($row['基本工资'], 2) . "</td>
                                        <td>" . number_format($row['岗位津贴'], 2) . "</td>
                                        <td>" . number_format($row['绩效奖金'], 2) . "</td>
                                        <td>" . number_format($row['加班工资'], 2) . "</td>
                                        <td><strong>" . number_format($row['应发工资'], 2) . "</strong></td>
                                        <td><strong style='color: #28a745;'>" . number_format($row['实发工资'], 2) . "</strong></td>
                                        <td>{$row['发放状态']}</td>
                                        <td>{$payDate}</td>
                                        <td class='action-btns'>
                                            <button class='btn btn-warning' onclick=\"window.location.href='?edit_id={$row['idxz']}'\">编辑</button>
                                            <button class='btn btn-danger' onclick=\"if(confirm('确定删除这条记录吗？')) window.location.href='?delete_id={$row['idxz']}'\">删除</button>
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
        function calculateSalary() {
            var 基本工资 = parseFloat(document.getElementById('基本工资').value) || 0;
            var 岗位津贴 = parseFloat(document.getElementById('岗位津贴').value) || 0;
            var 绩效奖金 = parseFloat(document.getElementById('绩效奖金').value) || 0;
            var 加班工资 = parseFloat(document.getElementById('加班工资').value) || 0;
            var 考勤扣款 = parseFloat(document.getElementById('考勤扣款').value) || 0;
            var 社保扣款 = parseFloat(document.getElementById('社保扣款').value) || 0;
            var 个税扣款 = parseFloat(document.getElementById('个税扣款').value) || 0;
            
            var 应发工资 = 基本工资 + 岗位津贴 + 绩效奖金 + 加班工资;
            var 实发工资 = 应发工资 - 考勤扣款 - 社保扣款 - 个税扣款;
            
            document.getElementById('应发工资显示').textContent = 应发工资.toFixed(2);
            document.getElementById('实发工资显示').textContent = 实发工资.toFixed(2);
        }
        
        // 页面加载时计算一次
        window.onload = function() {
            calculateSalary();
        };
        
        function filterTable() {
            var input = document.getElementById('searchInput');
            var filter = input.value.toLowerCase();
            var table = document.getElementById('salaryTable');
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

