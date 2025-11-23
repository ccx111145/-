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
    $delete_sql = "DELETE FROM [dbo].[排班计划表] WHERE [idpb] = ?";
    $delete_stmt = sqlsrv_query($conn, $delete_sql, array($_GET['delete_id']));
    if ($delete_stmt) {
        $success_message = "排班记录删除成功！";
    } else {
        $error_message = "删除失败: " . print_r(sqlsrv_errors(), true);
    }
}

// 处理批量删除
if (isset($_POST['batch_delete'])) {
    $ids = $_POST['selected_ids'] ?? array();
    if (!empty($ids)) {
        $placeholders = str_repeat('?,', count($ids) - 1) . '?';
        $delete_sql = "DELETE FROM [dbo].[排班计划表] WHERE [idpb] IN ($placeholders)";
        $delete_stmt = sqlsrv_query($conn, $delete_sql, $ids);
        if ($delete_stmt) {
            $success_message = "成功删除 " . count($ids) . " 条排班记录！";
        } else {
            $error_message = "批量删除失败: " . print_r(sqlsrv_errors(), true);
        }
    }
}

// 处理添加/编辑操作
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['batch_delete'])) {
    if (empty($_POST['员工id']) || empty($_POST['班次id']) || empty($_POST['排班日期'])) {
        $error_message = "员工、班次和排班日期不能为空！";
    } else {
        $employeeId = intval($_POST['员工id']);
        $shiftId = intval($_POST['班次id']);
        $scheduleDate = trim($_POST['排班日期']);
        $scheduleStatus = trim($_POST['排班状态'] ?? '已排班');
        $isOvertime = isset($_POST['是否加班']) ? 1 : 0;
        $overtimeHours = floatval($_POST['加班时长'] ?? 0);
        $remark = trim($_POST['备注'] ?? '');
        $creatorId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
        
        if (isset($_POST['edit_id'])) {
            // 编辑排班记录
            $editId = intval($_POST['edit_id']);
            $sql = "UPDATE [dbo].[排班计划表] SET 
                    [员工id] = ?,
                    [班次id] = ?,
                    [排班日期] = ?,
                    [排班状态] = ?,
                    [是否加班] = ?,
                    [加班时长] = ?,
                    [备注] = ?,
                    [更新时间] = GETDATE()
                    WHERE [idpb] = ?";
            $params = array(
                $employeeId,
                $shiftId,
                $scheduleDate,
                $scheduleStatus,
                $isOvertime,
                $overtimeHours,
                $remark ?: null,
                $editId
            );
        } else {
            // 添加排班记录（检查是否已存在该员工该日期的排班）
            $check_sql = "SELECT [idpb] FROM [dbo].[排班计划表] WHERE [员工id] = ? AND [排班日期] = ?";
            $check_stmt = sqlsrv_query($conn, $check_sql, array($employeeId, $scheduleDate));
            if ($check_stmt && sqlsrv_fetch_array($check_stmt)) {
                $error_message = "该员工在此日期已有排班记录，请先删除或编辑现有记录！";
                sqlsrv_free_stmt($check_stmt);
            } else {
                sqlsrv_free_stmt($check_stmt);
                $sql = "INSERT INTO [dbo].[排班计划表] 
                        ([员工id], [班次id], [排班日期], [排班状态], [是否加班], [加班时长], [备注], [创建人id]) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $params = array(
                    $employeeId,
                    $shiftId,
                    $scheduleDate,
                    $scheduleStatus,
                    $isOvertime,
                    $overtimeHours,
                    $remark ?: null,
                    $creatorId
                );
            }
        }
        
        if (!isset($error_message) || empty($error_message)) {
            $stmt = sqlsrv_query($conn, $sql, $params);
            if ($stmt) {
                $success_message = isset($_POST['edit_id']) ? "排班记录更新成功！" : "排班记录添加成功！";
                // 如果是编辑，重定向到列表页避免重复提交
                if (isset($_POST['edit_id'])) {
                    header('Location: man_pb.php');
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

// 获取编辑的排班记录
$edit_schedule = null;
if (isset($_GET['edit_id'])) {
    $edit_sql = "SELECT * FROM [dbo].[排班计划表] WHERE [idpb] = ?";
    $edit_stmt = sqlsrv_query($conn, $edit_sql, array($_GET['edit_id']));
    if ($edit_stmt) {
        $edit_schedule = sqlsrv_fetch_array($edit_stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($edit_stmt);
    }
}

// 获取员工列表用于下拉选择
$employees_sql = "SELECT [idyg], [员工编号], [名字], [所属部门id] 
                   FROM [dbo].[员工表] 
                   WHERE [员工状态] = '在职' 
                   ORDER BY [员工编号]";
$employees_stmt = sqlsrv_query($conn, $employees_sql);
$employees = array();
if ($employees_stmt) {
    while ($row = sqlsrv_fetch_array($employees_stmt, SQLSRV_FETCH_ASSOC)) {
        $employees[] = $row;
    }
    sqlsrv_free_stmt($employees_stmt);
}

// 获取班次列表
$shifts_sql = "SELECT [idbc], [班次编号], [班次名称], [开始时间], [结束时间], [工作时长], [是否跨天], [班次类型]
               FROM [dbo].[班次表] 
               WHERE [是否有效] = 1 
               ORDER BY [排序号], [班次编号]";
$shifts_stmt = sqlsrv_query($conn, $shifts_sql);
$shifts = array();
if ($shifts_stmt) {
    while ($row = sqlsrv_fetch_array($shifts_stmt, SQLSRV_FETCH_ASSOC)) {
        $shifts[] = $row;
    }
    sqlsrv_free_stmt($shifts_stmt);
}

// 获取部门列表（用于筛选）
$departments_sql = "SELECT [idbm], [部门编号], [部门名称] FROM [dbo].[部门表] WHERE [是否有效] = 1 ORDER BY [排序号]";
$departments_stmt = sqlsrv_query($conn, $departments_sql);
$departments = array();
if ($departments_stmt) {
    while ($row = sqlsrv_fetch_array($departments_stmt, SQLSRV_FETCH_ASSOC)) {
        $departments[] = $row;
    }
    sqlsrv_free_stmt($departments_stmt);
}

// 获取排班记录列表（使用视图）
$filter_dept = isset($_GET['filter_dept']) ? intval($_GET['filter_dept']) : 0;
$filter_date_start = isset($_GET['filter_date_start']) ? $_GET['filter_date_start'] : date('Y-m-01');
$filter_date_end = isset($_GET['filter_date_end']) ? $_GET['filter_date_end'] : date('Y-m-t');
$filter_employee = isset($_GET['filter_employee']) ? intval($_GET['filter_employee']) : 0;

$schedule_sql = "SELECT * FROM [dbo].[排班详情视图] 
                 WHERE [排班日期] >= ? AND [排班日期] <= ?";
$schedule_params = array($filter_date_start, $filter_date_end);

if ($filter_dept > 0) {
    $schedule_sql .= " AND [所属部门id] = ?";
    $schedule_params[] = $filter_dept;
}

if ($filter_employee > 0) {
    $schedule_sql .= " AND [员工id] = ?";
    $schedule_params[] = $filter_employee;
}

$schedule_sql .= " ORDER BY [排班日期] DESC, [员工编号]";

$schedule_stmt = sqlsrv_query($conn, $schedule_sql, $schedule_params);
$schedules = array();
if ($schedule_stmt) {
    while ($row = sqlsrv_fetch_array($schedule_stmt, SQLSRV_FETCH_ASSOC)) {
        $schedules[] = $row;
    }
    sqlsrv_free_stmt($schedule_stmt);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>排班管理</title>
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
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .btn-success:hover {
            background: #218838;
        }
        
        .filter-bar {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: end;
        }
        
        .filter-group {
            flex: 1;
            min-width: 150px;
        }
        
        .filter-group label {
            display: block;
            margin-bottom: 5px;
            font-size: 12px;
            color: #666;
        }
        
        .filter-group input,
        .filter-group select {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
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
            position: sticky;
            top: 0;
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
        
        .status-已排班 {
            background: #e3f2fd;
            color: #1976d2;
        }
        
        .status-已确认 {
            background: #e8f5e9;
            color: #388e3c;
        }
        
        .status-已取消 {
            background: #ffebee;
            color: #c62828;
        }
        
        .status-已调班 {
            background: #fff3e0;
            color: #f57c00;
        }
        
        .action-btns {
            display: flex;
            gap: 5px;
        }
        
        .btn-sm {
            padding: 5px 10px;
            font-size: 12px;
        }
        
        .batch-actions {
            margin-bottom: 15px;
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .shift-info {
            font-size: 12px;
            color: #666;
            margin-top: 2px;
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
                <h1><i class="fas fa-calendar-alt"></i> 排班管理</h1>
                <p>员工排班计划管理</p>
            </div>
            <div class="nav-btns">
                <button class="nav-btn" onclick="window.location.href='man_bc.php'">
                    <i class="fas fa-clock"></i> 班次管理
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
                    <?php echo isset($edit_schedule) ? '编辑排班' : '添加排班'; ?>
                </h2>
                
                <form method="POST" action="">
                    <?php if (isset($edit_schedule)): ?>
                        <input type="hidden" name="edit_id" value="<?php echo $edit_schedule['idpb']; ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label for="员工id">员工 <span style="color: red;">*</span></label>
                        <select name="员工id" id="员工id" required>
                            <option value="">请选择员工</option>
                            <?php foreach ($employees as $emp): ?>
                                <option value="<?php echo $emp['idyg']; ?>" 
                                    <?php echo (isset($edit_schedule) && $edit_schedule['员工id'] == $emp['idyg']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($emp['员工编号'] . ' - ' . $emp['名字']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="班次id">班次 <span style="color: red;">*</span></label>
                        <select name="班次id" id="班次id" required onchange="updateShiftInfo()">
                            <option value="">请选择班次</option>
                            <?php foreach ($shifts as $shift): ?>
                                <option value="<?php echo $shift['idbc']; ?>" 
                                    data-start="<?php echo $shift['开始时间']->format('H:i'); ?>"
                                    data-end="<?php echo $shift['结束时间']->format('H:i'); ?>"
                                    data-hours="<?php echo $shift['工作时长']; ?>"
                                    data-overnight="<?php echo $shift['是否跨天'] ? '1' : '0'; ?>"
                                    <?php echo (isset($edit_schedule) && $edit_schedule['班次id'] == $shift['idbc']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($shift['班次名称'] . ' (' . $shift['开始时间']->format('H:i') . '-' . $shift['结束时间']->format('H:i') . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div id="shiftInfo" class="shift-info" style="margin-top: 5px;"></div>
                    </div>
                    
                    <div class="form-group">
                        <label for="排班日期">排班日期 <span style="color: red;">*</span></label>
                        <input type="date" name="排班日期" id="排班日期" 
                               value="<?php echo isset($edit_schedule) ? date('Y-m-d', strtotime($edit_schedule['排班日期']->format('Y-m-d'))) : date('Y-m-d'); ?>" 
                               required>
                    </div>
                    
                    <div class="form-group">
                        <label for="排班状态">排班状态</label>
                        <select name="排班状态" id="排班状态">
                            <option value="已排班" <?php echo (isset($edit_schedule) && $edit_schedule['排班状态'] == '已排班') ? 'selected' : ''; ?>>已排班</option>
                            <option value="已确认" <?php echo (isset($edit_schedule) && $edit_schedule['排班状态'] == '已确认') ? 'selected' : ''; ?>>已确认</option>
                            <option value="已取消" <?php echo (isset($edit_schedule) && $edit_schedule['排班状态'] == '已取消') ? 'selected' : ''; ?>>已取消</option>
                            <option value="已调班" <?php echo (isset($edit_schedule) && $edit_schedule['排班状态'] == '已调班') ? 'selected' : ''; ?>>已调班</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="是否加班" value="1" 
                                   <?php echo (isset($edit_schedule) && $edit_schedule['是否加班']) ? 'checked' : ''; ?>>
                            是否加班
                        </label>
                    </div>
                    
                    <div class="form-group">
                        <label for="加班时长">加班时长（小时）</label>
                        <input type="number" name="加班时长" id="加班时长" step="0.5" min="0" 
                               value="<?php echo isset($edit_schedule) ? $edit_schedule['加班时长'] : '0'; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="备注">备注</label>
                        <textarea name="备注" id="备注"><?php echo isset($edit_schedule) ? htmlspecialchars($edit_schedule['备注']) : ''; ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> <?php echo isset($edit_schedule) ? '更新' : '添加'; ?>
                        </button>
                        <?php if (isset($edit_schedule)): ?>
                            <button type="button" class="btn btn-secondary" onclick="window.location.href='man_pb.php'">
                                <i class="fas fa-times"></i> 取消
                            </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            
            <!-- 右侧：列表区域 -->
            <div class="table-section">
                <h2 class="section-title">
                    <i class="fas fa-list"></i> 排班记录列表
                </h2>
                
                <!-- 筛选栏 -->
                <form method="GET" action="" class="filter-bar">
                    <div class="filter-group">
                        <label>开始日期</label>
                        <input type="date" name="filter_date_start" value="<?php echo htmlspecialchars($filter_date_start); ?>">
                    </div>
                    <div class="filter-group">
                        <label>结束日期</label>
                        <input type="date" name="filter_date_end" value="<?php echo htmlspecialchars($filter_date_end); ?>">
                    </div>
                    <div class="filter-group">
                        <label>部门</label>
                        <select name="filter_dept">
                            <option value="0">全部部门</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['idbm']; ?>" 
                                    <?php echo $filter_dept == $dept['idbm'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['部门名称']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>员工</label>
                        <select name="filter_employee">
                            <option value="0">全部员工</option>
                            <?php foreach ($employees as $emp): ?>
                                <option value="<?php echo $emp['idyg']; ?>" 
                                    <?php echo $filter_employee == $emp['idyg'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($emp['员工编号'] . ' - ' . $emp['名字']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <button type="submit" class="btn btn-primary" style="width: 100%;">
                            <i class="fas fa-search"></i> 筛选
                        </button>
                    </div>
                </form>
                
                <!-- 批量操作 -->
                <form method="POST" action="" id="batchForm" onsubmit="return confirm('确定要删除选中的记录吗？');">
                    <div class="batch-actions">
                        <button type="button" class="btn btn-success" onclick="selectAll()">
                            <i class="fas fa-check-square"></i> 全选
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="deselectAll()">
                            <i class="fas fa-square"></i> 取消全选
                        </button>
                        <button type="submit" name="batch_delete" class="btn btn-danger">
                            <i class="fas fa-trash"></i> 批量删除
                        </button>
                        <span style="margin-left: auto; color: #666;">
                            共 <?php echo count($schedules); ?> 条记录
                        </span>
                    </div>
                    
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th width="30"><input type="checkbox" id="selectAll" onchange="toggleAll()"></th>
                                    <th>员工编号</th>
                                    <th>员工姓名</th>
                                    <th>部门</th>
                                    <th>班次</th>
                                    <th>排班日期</th>
                                    <th>状态</th>
                                    <th>是否加班</th>
                                    <th>操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($schedules)): ?>
                                    <tr>
                                        <td colspan="9" style="text-align: center; padding: 40px; color: #999;">
                                            <i class="fas fa-inbox" style="font-size: 48px; opacity: 0.3;"></i>
                                            <p style="margin-top: 10px;">暂无排班记录</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($schedules as $schedule): ?>
                                        <tr>
                                            <td>
                                                <input type="checkbox" name="selected_ids[]" value="<?php echo $schedule['idpb']; ?>">
                                            </td>
                                            <td><?php echo htmlspecialchars($schedule['员工编号']); ?></td>
                                            <td><?php echo htmlspecialchars($schedule['员工姓名']); ?></td>
                                            <td><?php echo htmlspecialchars($schedule['部门名称'] ?? '-'); ?></td>
                                            <td>
                                                <?php echo htmlspecialchars($schedule['班次名称']); ?>
                                                <div class="shift-info">
                                                    <?php 
                                                    $startTime = $schedule['班次开始时间']->format('H:i');
                                                    $endTime = $schedule['班次结束时间']->format('H:i');
                                                    echo $startTime . '-' . $endTime;
                                                    if ($schedule['班次是否跨天']) echo ' (跨天)';
                                                    ?>
                                                </div>
                                            </td>
                                            <td><?php echo date('Y-m-d', strtotime($schedule['排班日期']->format('Y-m-d'))); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo htmlspecialchars($schedule['排班状态']); ?>">
                                                    <?php echo htmlspecialchars($schedule['排班状态']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($schedule['是否加班']): ?>
                                                    <span style="color: #f57c00;">
                                                        <i class="fas fa-clock"></i> 
                                                        <?php echo $schedule['加班时长']; ?>小时
                                                    </span>
                                                <?php else: ?>
                                                    <span style="color: #999;">否</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="action-btns">
                                                    <a href="?edit_id=<?php echo $schedule['idpb']; ?>" 
                                                       class="btn btn-primary btn-sm" title="编辑">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="?delete_id=<?php echo $schedule['idpb']; ?>" 
                                                       class="btn btn-danger btn-sm" 
                                                       onclick="return confirm('确定要删除这条排班记录吗？')" 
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
                </form>
            </div>
        </div>
    </div>
    
    <script>
        function updateShiftInfo() {
            const select = document.getElementById('班次id');
            const selectedOption = select.options[select.selectedIndex];
            const infoDiv = document.getElementById('shiftInfo');
            
            if (selectedOption.value) {
                const start = selectedOption.getAttribute('data-start');
                const end = selectedOption.getAttribute('data-end');
                const hours = selectedOption.getAttribute('data-hours');
                const overnight = selectedOption.getAttribute('data-overnight');
                
                let info = `工作时间: ${start} - ${end} (${hours}小时)`;
                if (overnight === '1') {
                    info += ' [跨天班次]';
                }
                infoDiv.textContent = info;
                infoDiv.style.color = '#666';
            } else {
                infoDiv.textContent = '';
            }
        }
        
        function toggleAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('input[name="selected_ids[]"]');
            checkboxes.forEach(cb => cb.checked = selectAll.checked);
        }
        
        function selectAll() {
            const checkboxes = document.querySelectorAll('input[name="selected_ids[]"]');
            checkboxes.forEach(cb => cb.checked = true);
            document.getElementById('selectAll').checked = true;
        }
        
        function deselectAll() {
            const checkboxes = document.querySelectorAll('input[name="selected_ids[]"]');
            checkboxes.forEach(cb => cb.checked = false);
            document.getElementById('selectAll').checked = false;
        }
        
        // 初始化班次信息显示
        if (document.getElementById('班次id').value) {
            updateShiftInfo();
        }
    </script>
</body>
</html>

