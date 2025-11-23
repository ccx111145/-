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

$success_message = '';
$error_message = '';

// 处理删除操作
if (isset($_GET['delete_id'])) {
    // 检查是否有排班记录使用此班次
    $check_sql = "SELECT COUNT(*) as cnt FROM [dbo].[排班计划表] WHERE [班次id] = ?";
    $check_stmt = sqlsrv_query($conn, $check_sql, array($_GET['delete_id']));
    if ($check_stmt) {
        $row = sqlsrv_fetch_array($check_stmt, SQLSRV_FETCH_ASSOC);
        if ($row['cnt'] > 0) {
            $error_message = "该班次正在使用中，无法删除！";
        } else {
            $delete_sql = "DELETE FROM [dbo].[班次表] WHERE [idbc] = ?";
            $delete_stmt = sqlsrv_query($conn, $delete_sql, array($_GET['delete_id']));
            if ($delete_stmt) {
                $success_message = "班次删除成功！";
            } else {
                $error_message = "删除失败: " . print_r(sqlsrv_errors(), true);
            }
        }
        sqlsrv_free_stmt($check_stmt);
    }
}

// 处理添加/编辑操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['班次编号']) || empty($_POST['班次名称']) || empty($_POST['开始时间']) || empty($_POST['结束时间'])) {
        $error_message = "班次编号、名称和时间不能为空！";
    } else {
        $shiftCode = trim($_POST['班次编号']);
        $shiftName = trim($_POST['班次名称']);
        $startTime = trim($_POST['开始时间']);
        $endTime = trim($_POST['结束时间']);
        $workHours = floatval($_POST['工作时长'] ?? 8.0);
        $isOvernight = isset($_POST['是否跨天']) ? 1 : 0;
        $shiftType = trim($_POST['班次类型'] ?? '白班');
        $description = trim($_POST['班次描述'] ?? '');
        $isValid = isset($_POST['是否有效']) ? 1 : 0;
        $sortOrder = intval($_POST['排序号'] ?? 0);
        
        // 验证时间
        if (!$isOvernight && $startTime >= $endTime) {
            $error_message = "非跨天班次的结束时间必须晚于开始时间！";
        } else {
            if (isset($_POST['edit_id'])) {
                // 编辑班次
                $editId = intval($_POST['edit_id']);
                $sql = "UPDATE [dbo].[班次表] SET 
                        [班次编号] = ?,
                        [班次名称] = ?,
                        [开始时间] = ?,
                        [结束时间] = ?,
                        [工作时长] = ?,
                        [是否跨天] = ?,
                        [班次类型] = ?,
                        [班次描述] = ?,
                        [是否有效] = ?,
                        [排序号] = ?,
                        [更新时间] = GETDATE()
                        WHERE [idbc] = ?";
                $params = array(
                    $shiftCode, $shiftName, $startTime, $endTime, $workHours,
                    $isOvernight, $shiftType, $description ?: null, $isValid, $sortOrder, $editId
                );
            } else {
                // 添加班次（检查编号是否已存在）
                $check_sql = "SELECT [idbc] FROM [dbo].[班次表] WHERE [班次编号] = ?";
                $check_stmt = sqlsrv_query($conn, $check_sql, array($shiftCode));
                if ($check_stmt && sqlsrv_fetch_array($check_stmt)) {
                    $error_message = "班次编号已存在！";
                    sqlsrv_free_stmt($check_stmt);
                } else {
                    sqlsrv_free_stmt($check_stmt);
                    $sql = "INSERT INTO [dbo].[班次表] 
                            ([班次编号], [班次名称], [开始时间], [结束时间], [工作时长], 
                            [是否跨天], [班次类型], [班次描述], [是否有效], [排序号]) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $params = array(
                        $shiftCode, $shiftName, $startTime, $endTime, $workHours,
                        $isOvernight, $shiftType, $description ?: null, $isValid, $sortOrder
                    );
                }
            }
            
            if (!isset($error_message) || empty($error_message)) {
                $stmt = sqlsrv_query($conn, $sql, $params);
                if ($stmt) {
                    $success_message = isset($_POST['edit_id']) ? "班次更新成功！" : "班次添加成功！";
                    if (isset($_POST['edit_id'])) {
                        header('Location: man_bc.php');
                        exit;
                    }
                } else {
                    $errors = sqlsrv_errors();
                    $error_message = "操作失败";
                    if ($errors) {
                        $error_message .= ": " . $errors[0]['message'];
                    }
                }
            }
        }
    }
}

// 获取编辑的班次记录
$edit_shift = null;
if (isset($_GET['edit_id'])) {
    $edit_sql = "SELECT * FROM [dbo].[班次表] WHERE [idbc] = ?";
    $edit_stmt = sqlsrv_query($conn, $edit_sql, array($_GET['edit_id']));
    if ($edit_stmt) {
        $edit_shift = sqlsrv_fetch_array($edit_stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($edit_stmt);
    }
}

// 获取班次列表
$shifts_sql = "SELECT bc.*, 
               (SELECT COUNT(*) FROM [dbo].[排班计划表] WHERE [班次id] = bc.[idbc]) as [使用次数]
               FROM [dbo].[班次表] bc 
               ORDER BY [排序号], [班次编号]";
$shifts_stmt = sqlsrv_query($conn, $shifts_sql);
$shifts = array();
if ($shifts_stmt) {
    while ($row = sqlsrv_fetch_array($shifts_stmt, SQLSRV_FETCH_ASSOC)) {
        $shifts[] = $row;
    }
    sqlsrv_free_stmt($shifts_stmt);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>班次管理</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
            opacity: 0.9;
            font-size: 14px;
        }
        
        .nav-btns {
            display: flex;
            gap: 10px;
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
            max-height: 85vh;
            overflow-y: auto;
        }
        
        .table-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .section-title {
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 20px;
            color: #333;
            border-bottom: 2px solid #667eea;
            padding-bottom: 10px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #555;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }
        
        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }
        
        .form-group input[type="checkbox"] {
            width: auto;
            margin-right: 5px;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: #667eea;
            color: white;
        }
        
        .btn-primary:hover {
            background: #5568d3;
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        .table-container {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .status-badge {
            padding: 4px 8px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .status-有效 {
            background: #e8f5e9;
            color: #388e3c;
        }
        
        .status-无效 {
            background: #ffebee;
            color: #c62828;
        }
        
        .action-btns {
            display: flex;
            gap: 5px;
        }
        
        .btn-sm {
            padding: 5px 10px;
            font-size: 12px;
        }
        
        .overnight-badge {
            background: #fff3e0;
            color: #f57c00;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
        }
        
        @media (max-width: 1200px) {
            .management-panel {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div class="logo">
                <h1><i class="fas fa-clock"></i> 班次管理</h1>
                <p>管理班次类型和配置</p>
            </div>
            <div class="nav-btns">
                <button class="nav-btn" onclick="window.location.href='man_pb.php'">
                    <i class="fas fa-calendar-alt"></i> 排班管理
                </button>
                <button class="nav-btn" onclick="window.location.href='main.php'">
                    <i class="fas fa-home"></i> 返回主页
                </button>
            </div>
        </div>
    </div>
    
    <div class="container">
        <?php if ($success_message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>
        
        <div class="management-panel">
            <!-- 左侧：表单区域 -->
            <div class="form-section">
                <h2 class="section-title">
                    <i class="fas fa-plus-circle"></i> 
                    <?php echo isset($edit_shift) ? '编辑班次' : '添加班次'; ?>
                </h2>
                
                <form method="POST" action="" onsubmit="return validateTime()">
                    <?php if (isset($edit_shift)): ?>
                        <input type="hidden" name="edit_id" value="<?php echo $edit_shift['idbc']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label for="班次编号">班次编号 <span style="color: red;">*</span></label>
                        <input type="text" name="班次编号" id="班次编号" 
                               value="<?php echo isset($edit_shift) ? htmlspecialchars($edit_shift['班次编号']) : ''; ?>" 
                               required maxlength="20">
                    </div>
                    
                    <div class="form-group">
                        <label for="班次名称">班次名称 <span style="color: red;">*</span></label>
                        <input type="text" name="班次名称" id="班次名称" 
                               value="<?php echo isset($edit_shift) ? htmlspecialchars($edit_shift['班次名称']) : ''; ?>" 
                               required maxlength="50">
                    </div>
                    
                    <div class="form-group">
                        <label for="开始时间">开始时间 <span style="color: red;">*</span></label>
                        <input type="time" name="开始时间" id="开始时间" 
                               value="<?php echo isset($edit_shift) ? $edit_shift['开始时间']->format('H:i') : '09:00'; ?>" 
                               required>
                    </div>
                    
                    <div class="form-group">
                        <label for="结束时间">结束时间 <span style="color: red;">*</span></label>
                        <input type="time" name="结束时间" id="结束时间" 
                               value="<?php echo isset($edit_shift) ? $edit_shift['结束时间']->format('H:i') : '18:00'; ?>" 
                               required>
                    </div>
                    
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="是否跨天" id="是否跨天" value="1"
                                   <?php echo (isset($edit_shift) && $edit_shift['是否跨天']) ? 'checked' : ''; ?>
                                   onchange="toggleOvernight()">
                            是否跨天（如夜班）
                        </label>
                    </div>
                    
                    <div class="form-group">
                        <label for="工作时长">工作时长（小时） <span style="color: red;">*</span></label>
                        <input type="number" name="工作时长" id="工作时长" step="0.5" min="0" max="24" 
                               value="<?php echo isset($edit_shift) ? $edit_shift['工作时长'] : '8.0'; ?>" 
                               required>
                    </div>
                    
                    <div class="form-group">
                        <label for="班次类型">班次类型</label>
                        <select name="班次类型" id="班次类型">
                            <option value="早班" <?php echo (isset($edit_shift) && $edit_shift['班次类型'] == '早班') ? 'selected' : ''; ?>>早班</option>
                            <option value="中班" <?php echo (isset($edit_shift) && $edit_shift['班次类型'] == '中班') ? 'selected' : ''; ?>>中班</option>
                            <option value="晚班" <?php echo (isset($edit_shift) && $edit_shift['班次类型'] == '晚班') ? 'selected' : ''; ?>>晚班</option>
                            <option value="白班" <?php echo (isset($edit_shift) && $edit_shift['班次类型'] == '白班') ? 'selected' : ''; ?>>白班</option>
                            <option value="夜班" <?php echo (isset($edit_shift) && $edit_shift['班次类型'] == '夜班') ? 'selected' : ''; ?>>夜班</option>
                            <option value="弹性班" <?php echo (isset($edit_shift) && $edit_shift['班次类型'] == '弹性班') ? 'selected' : ''; ?>>弹性班</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="班次描述">班次描述</label>
                        <textarea name="班次描述" id="班次描述" maxlength="200"><?php echo isset($edit_shift) ? htmlspecialchars($edit_shift['班次描述']) : ''; ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="排序号">排序号</label>
                        <input type="number" name="排序号" id="排序号" 
                               value="<?php echo isset($edit_shift) ? $edit_shift['排序号'] : '0'; ?>" 
                               min="0">
                    </div>
                    
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="是否有效" value="1" 
                                   <?php echo (isset($edit_shift) && $edit_shift['是否有效']) ? 'checked' : 'checked'; ?>>
                            是否有效
                        </label>
                    </div>
                    
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> <?php echo isset($edit_shift) ? '更新' : '添加'; ?>
                        </button>
                        <?php if (isset($edit_shift)): ?>
                            <button type="button" class="btn btn-secondary" onclick="window.location.href='man_bc.php'">
                                <i class="fas fa-times"></i> 取消
                            </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            
            <!-- 右侧：列表区域 -->
            <div class="table-section">
                <h2 class="section-title">
                    <i class="fas fa-list"></i> 班次列表
                </h2>
                
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>班次编号</th>
                                <th>班次名称</th>
                                <th>时间</th>
                                <th>工作时长</th>
                                <th>类型</th>
                                <th>状态</th>
                                <th>使用次数</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($shifts)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 40px; color: #999;">
                                        <i class="fas fa-inbox" style="font-size: 48px; opacity: 0.3;"></i>
                                        <p style="margin-top: 10px;">暂无班次记录，请先执行数据库脚本创建班次表</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($shifts as $shift): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($shift['班次编号']); ?></td>
                                        <td><?php echo htmlspecialchars($shift['班次名称']); ?></td>
                                        <td>
                                            <?php 
                                            $startTime = $shift['开始时间']->format('H:i');
                                            $endTime = $shift['结束时间']->format('H:i');
                                            echo $startTime . ' - ' . $endTime;
                                            if ($shift['是否跨天']) {
                                                echo ' <span class="overnight-badge">跨天</span>';
                                            }
                                            ?>
                                        </td>
                                        <td><?php echo $shift['工作时长']; ?>小时</td>
                                        <td><?php echo htmlspecialchars($shift['班次类型']); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $shift['是否有效'] ? '有效' : '无效'; ?>">
                                                <?php echo $shift['是否有效'] ? '有效' : '无效'; ?>
                                            </span>
                                        </td>
                                        <td><?php echo $shift['使用次数']; ?>次</td>
                                        <td>
                                            <div class="action-btns">
                                                <a href="?edit_id=<?php echo $shift['idbc']; ?>" 
                                                   class="btn btn-primary btn-sm" title="编辑">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="?delete_id=<?php echo $shift['idbc']; ?>" 
                                                   class="btn btn-danger btn-sm" 
                                                   onclick="return confirm('确定要删除这个班次吗？\n注意：如果该班次正在使用中，将无法删除。')" 
                                                   title="删除">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function toggleOvernight() {
            const isOvernight = document.getElementById('是否跨天').checked;
            const endTime = document.getElementById('结束时间');
            if (isOvernight) {
                endTime.setAttribute('data-overnight', '1');
            } else {
                endTime.removeAttribute('data-overnight');
            }
        }
        
        function validateTime() {
            const startTime = document.getElementById('开始时间').value;
            const endTime = document.getElementById('结束时间').value;
            const isOvernight = document.getElementById('是否跨天').checked;
            
            if (!isOvernight && startTime >= endTime) {
                alert('非跨天班次的结束时间必须晚于开始时间！');
                return false;
            }
            
            return true;
        }
    </script>
</body>
</html>


