<?php
// 在文件最开头，确保没有任何输出
ob_start();
session_start();

// 检查用户是否登录
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.html');
    ob_end_flush();
    exit;
}

// 获取用户类型和员工ID
$user_type = isset($_SESSION['user_type']) ? $_SESSION['user_type'] : '普通用户';
$user_id = $_SESSION['user_id'];
$is_admin = ($user_type === '管理员');

// 数据库配置
$serverName = "localhost";
$connectionOptions = array(
    "Database" => "rsgl",
    "Uid" => "sa",
    "PWD" => "Cx978645213...",
    "CharacterSet" => "UTF-8"
);

// 连接数据库
$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn === false) {
    // 使用ob_clean清除可能的输出
    ob_clean();
    die("数据库连接失败: " . print_r(sqlsrv_errors(), true));
}

// 如果是普通用户，获取对应的员工ID
$employee_id = null;
if (!$is_admin) {
    $user_sql = "SELECT [员工id] FROM [dbo].[用户表] WHERE [idus] = ?";
    $user_stmt = sqlsrv_query($conn, $user_sql, array($user_id));
    if ($user_stmt && $row = sqlsrv_fetch_array($user_stmt, SQLSRV_FETCH_ASSOC)) {
        $employee_id = $row['员工id'];
    }
    sqlsrv_free_stmt($user_stmt);
}

// 引入存储过程处理类
require_once 'procedures_handler.php';
$procHandler = new ProceduresHandler($conn);

// 获取合同到期提醒（使用视图）
$contractReminders = $procHandler->getContractExpiryReminders();
$contractRemindersData = $contractReminders['success'] ? $contractReminders['data'] : array();

// 获取部门统计（使用视图）
$deptStats = $procHandler->getDepartmentStats();
$deptStatsData = $deptStats['success'] ? $deptStats['data'] : array();

// 处理AJAX请求
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    ob_clean();
    
    $action = $_POST['action'];
    $response = array('success' => false, 'message' => '');
    
    try {
        switch ($action) {
            case 'calculate_salary':
                $employeeId = intval($_POST['employee_id'] ?? 0);
                $salaryMonth = $_POST['salary_month'] ?? date('Y-m-01');
                $basicSalary = floatval($_POST['basic_salary'] ?? 0);
                $positionAllowance = floatval($_POST['position_allowance'] ?? 0);
                $performanceBonus = floatval($_POST['performance_bonus'] ?? 0);
                $overtimePay = floatval($_POST['overtime_pay'] ?? 0);
                $attendanceDeduction = floatval($_POST['attendance_deduction'] ?? 0);
                $socialSecurityDeduction = floatval($_POST['social_security_deduction'] ?? 0);
                $taxDeduction = floatval($_POST['tax_deduction'] ?? 0);
                
                $result = $procHandler->calculateEmployeeSalary(
                    $employeeId, $salaryMonth, $basicSalary, $positionAllowance,
                    $performanceBonus, $overtimePay, $attendanceDeduction,
                    $socialSecurityDeduction, $taxDeduction
                );
                $response = $result;
                break;
                
            case 'generate_attendance':
                $startDate = $_POST['start_date'] ?? date('Y-m-01');
                $endDate = $_POST['end_date'] ?? date('Y-m-t');
                $employeeId = !empty($_POST['employee_id']) ? intval($_POST['employee_id']) : null;
                
                $result = $procHandler->generateAttendanceRecords($startDate, $endDate, $employeeId);
                $response = $result;
                break;
                
            case 'generate_salary_report':
                $year = intval($_POST['year'] ?? date('Y'));
                $month = intval($_POST['month'] ?? date('m'));
                
                $result = $procHandler->generateMonthlySalaryReport($year, $month);
                $response = $result;
                break;
                
            case 'get_attendance_stats':
                $employeeId = intval($_POST['employee_id'] ?? 0);
                $startDate = $_POST['start_date'] ?? date('Y-m-01');
                $endDate = $_POST['end_date'] ?? date('Y-m-t');
                
                $result = $procHandler->getEmployeeAttendanceStats($employeeId, $startDate, $endDate);
                $response = $result;
                break;
                
            case 'get_birthday_reminders':
                $result = $procHandler->getBirthdayReminders();
                $response = $result;
                break;
                
            case 'get_probation_reminders':
                $result = $procHandler->getProbationReminders();
                $response = $result;
                break;
                
            case 'get_attendance_statistics':
                $employeeId = !empty($_POST['employee_id']) ? intval($_POST['employee_id']) : null;
                $result = $procHandler->getAttendanceStats($employeeId);
                $response = $result;
                break;
                
            case 'get_salary_statistics':
                $employeeId = !empty($_POST['employee_id']) ? intval($_POST['employee_id']) : null;
                $result = $procHandler->getSalaryStats($employeeId);
                $response = $result;
                break;
                
            case 'get_work_years_stats':
                $result = $procHandler->getWorkYearsStats();
                $response = $result;
                break;
                
            case 'get_notifications':
                $employeeId = !empty($_POST['employee_id']) ? intval($_POST['employee_id']) : null;
                $result = $procHandler->getSystemNotifications($employeeId);
                $response = $result;
                break;
                
            case 'mark_notification_read':
                $notificationId = !empty($_POST['notification_id']) ? intval($_POST['notification_id']) : null;
                $empId = !empty($_POST['employee_id']) ? intval($_POST['employee_id']) : null;
                $result = $procHandler->markNotificationRead($notificationId, $empId);
                $response = $result;
                break;
                
            case 'generate_birthday_reminders':
                $result = $procHandler->generateBirthdayReminders();
                $response = $result;
                break;
                
            case 'generate_probation_reminders':
                $result = $procHandler->generateProbationReminders();
                $response = $result;
                break;
                
            case 'create_custom_notification':
                if (!$is_admin) {
                    $response['message'] = '权限不足';
                    break;
                }
                $employeeIds = !empty($_POST['employee_ids']) ? json_decode($_POST['employee_ids'], true) : array();
                $notificationType = !empty($_POST['notification_type']) ? $_POST['notification_type'] : '系统通知';
                $notificationContent = !empty($_POST['notification_content']) ? $_POST['notification_content'] : '';
                $remindTime = !empty($_POST['remind_time']) ? $_POST['remind_time'] : null;
                $relatedLink = !empty($_POST['related_link']) ? $_POST['related_link'] : null;
                $result = $procHandler->createCustomNotification($employeeIds, $notificationType, $notificationContent, $remindTime, $relatedLink);
                $response = $result;
                break;
                
            case 'get_all_employees':
                $result = $procHandler->getAllEmployees();
                $response = $result;
                break;
                
            case 'get_dept_attendance_stats':
                $deptId = !empty($_POST['department_id']) ? intval($_POST['department_id']) : null;
                $startDate = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
                $endDate = !empty($_POST['end_date']) ? $_POST['end_date'] : null;
                $result = $procHandler->getDepartmentAttendanceStats($deptId, $startDate, $endDate);
                $response = $result;
                break;
                
            case 'get_department_salary_stats':
            case 'get_dept_salary_stats':  // 兼容旧版本
                $year = intval($_POST['year'] ?? date('Y'));
                $month = intval($_POST['month'] ?? date('m'));
                $departmentId = !empty($_POST['department_id']) ? intval($_POST['department_id']) : null;
                
                $result = $procHandler->getDepartmentSalaryStats($departmentId, $year, $month);
                $response = $result;
                break;
                
            case 'process_resignation':
                $employeeId = intval($_POST['employee_id'] ?? 0);
                $resignationDate = $_POST['resignation_date'] ?? date('Y-m-d');
                $reason = $_POST['reason'] ?? '个人原因';
                $operatorId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
                
                $result = $procHandler->processEmployeeResignation($employeeId, $resignationDate, $reason, $operatorId);
                $response = $result;
                break;
                
            case 'update_my_info':
                // 只允许普通用户更新自己的信息
                if ($is_admin) {
                    $response['message'] = '管理员不能使用此功能';
                    break;
                }
                
                if (!$employee_id) {
                    $response['message'] = '未找到员工信息';
                    break;
                }
                
                // 获取可编辑的字段
                $phone = trim($_POST['phone'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $emergencyContact = trim($_POST['emergency_contact'] ?? '');
                $emergencyPhone = trim($_POST['emergency_phone'] ?? '');
                $bankCard = trim($_POST['bank_card'] ?? '');
                $bankName = trim($_POST['bank_name'] ?? '');
                $socialSecurity = trim($_POST['social_security'] ?? '');
                $housingFund = trim($_POST['housing_fund'] ?? '');
                
                // 更新员工表
                $update_sql = "UPDATE [dbo].[员工表] SET 
                    [手机号] = ?,
                    [邮箱] = ?,
                    [紧急联系人] = ?,
                    [紧急联系人电话] = ?,
                    [银行卡号] = ?,
                    [开户行] = ?,
                    [社保账号] = ?,
                    [公积金账号] = ?,
                    [更新时间] = GETDATE()
                    WHERE [idyg] = ?";
                
                $update_params = array(
                    $phone ?: null,
                    $email ?: null,
                    $emergencyContact ?: null,
                    $emergencyPhone ?: null,
                    $bankCard ?: null,
                    $bankName ?: null,
                    $socialSecurity ?: null,
                    $housingFund ?: null,
                    $employee_id
                );
                
                $update_stmt = sqlsrv_query($conn, $update_sql, $update_params);
                
                if ($update_stmt) {
                    $response['success'] = true;
                    $response['message'] = '信息更新成功';
                } else {
                    $response['message'] = '更新失败: ' . print_r(sqlsrv_errors(), true);
                }
                
                if ($update_stmt) {
                    sqlsrv_free_stmt($update_stmt);
                }
                break;
                
            case 'apply_leave':
                // 普通用户申请请假
                if ($is_admin) {
                    $response['message'] = '管理员不能使用此功能';
                    break;
                }
                
                if (!$employee_id) {
                    $response['message'] = '未找到员工信息';
                    break;
                }
                
                $leave_type = trim($_POST['leave_type'] ?? '');
                $start_date = $_POST['start_date'] ?? '';
                $end_date = $_POST['end_date'] ?? '';
                $leave_days = floatval($_POST['leave_days'] ?? 0);
                $leave_reason = trim($_POST['leave_reason'] ?? '');
                
                if (empty($leave_type) || empty($start_date) || empty($end_date) || $leave_days <= 0) {
                    $response['message'] = '请填写完整的请假信息';
                    break;
                }
                
                // 验证日期
                if (strtotime($start_date) > strtotime($end_date)) {
                    $response['message'] = '结束日期不能早于开始日期';
                    break;
                }
                
                $insert_sql = "INSERT INTO [dbo].[请假表] 
                    ([员工id], [请假类型], [开始日期], [结束日期], [请假天数], [请假原因], [审批状态])
                    VALUES (?, ?, ?, ?, ?, ?, '待审批')";
                
                $insert_params = array(
                    $employee_id,
                    $leave_type,
                    $start_date,
                    $end_date,
                    $leave_days,
                    $leave_reason ?: null
                );
                
                $insert_stmt = sqlsrv_query($conn, $insert_sql, $insert_params);
                
                if ($insert_stmt) {
                    $response['success'] = true;
                    $response['message'] = '请假申请提交成功';
                    sqlsrv_free_stmt($insert_stmt);
                } else {
                    $response['message'] = '申请失败: ' . print_r(sqlsrv_errors(), true);
                }
                break;
                
            case 'approve_leave':
                // 管理员批准请假
                if (!$is_admin) {
                    $response['message'] = '无权限执行此操作';
                    break;
                }
                
                $leave_id = intval($_POST['leave_id'] ?? 0);
                $approval_status = trim($_POST['approval_status'] ?? '');
                $approval_comment = trim($_POST['approval_comment'] ?? '');
                
                if ($leave_id <= 0 || !in_array($approval_status, ['已批准', '已拒绝'])) {
                    $response['message'] = '参数错误';
                    break;
                }
                
                $update_sql = "UPDATE [dbo].[请假表] SET 
                    [审批状态] = ?,
                    [审批人id] = ?,
                    [审批时间] = GETDATE(),
                    [审批意见] = ?,
                    [更新时间] = GETDATE()
                    WHERE [idqj] = ?";
                
                $update_params = array(
                    $approval_status,
                    $user_id,
                    $approval_comment ?: null,
                    $leave_id
                );
                
                $update_stmt = sqlsrv_query($conn, $update_sql, $update_params);
                
                if ($update_stmt) {
                    $response['success'] = true;
                    $response['message'] = $approval_status === '已批准' ? '请假已批准' : '请假已拒绝';
                    sqlsrv_free_stmt($update_stmt);
                } else {
                    $response['message'] = '操作失败: ' . print_r(sqlsrv_errors(), true);
                }
                break;
                
            case 'set_compensatory_leave':
                // 管理员设置调休
                if (!$is_admin) {
                    $response['message'] = '无权限执行此操作';
                    break;
                }
                
                $leave_id = intval($_POST['leave_id'] ?? 0);
                $is_compensatory = intval($_POST['is_compensatory'] ?? 0);
                $compensatory_date = $_POST['compensatory_date'] ?? null;
                
                if ($leave_id <= 0) {
                    $response['message'] = '参数错误';
                    break;
                }
                
                $update_sql = "UPDATE [dbo].[请假表] SET 
                    [是否调休] = ?,
                    [调休日期] = ?,
                    [更新时间] = GETDATE()
                    WHERE [idqj] = ?";
                
                $update_params = array(
                    $is_compensatory ? 1 : 0,
                    $compensatory_date ?: null,
                    $leave_id
                );
                
                $update_stmt = sqlsrv_query($conn, $update_sql, $update_params);
                
                if ($update_stmt) {
                    $response['success'] = true;
                    $response['message'] = '调休设置成功';
                    sqlsrv_free_stmt($update_stmt);
                } else {
                    $response['message'] = '操作失败: ' . print_r(sqlsrv_errors(), true);
                }
                break;
                
            case 'get_leave_list':
                // 获取请假列表
                if ($is_admin) {
                    // 管理员查看所有请假记录
                    $sql = "SELECT qj.*, yg.[名字], yg.[员工编号], 
                            sp.[用户账号] as [审批人账号]
                            FROM [dbo].[请假表] qj
                            LEFT JOIN [dbo].[员工表] yg ON qj.[员工id] = yg.[idyg]
                            LEFT JOIN [dbo].[用户表] sp ON qj.[审批人id] = sp.[idus]
                            ORDER BY qj.[申请时间] DESC";
                } else {
                    // 普通用户只查看自己的请假记录
                    if (!$employee_id) {
                        $response['message'] = '未找到员工信息';
                        break;
                    }
                    $sql = "SELECT qj.*, yg.[名字], yg.[员工编号],
                            sp.[用户账号] as [审批人账号]
                            FROM [dbo].[请假表] qj
                            LEFT JOIN [dbo].[员工表] yg ON qj.[员工id] = yg.[idyg]
                            LEFT JOIN [dbo].[用户表] sp ON qj.[审批人id] = sp.[idus]
                            WHERE qj.[员工id] = ?
                            ORDER BY qj.[申请时间] DESC";
                }
                
                $params = $is_admin ? array() : array($employee_id);
                $stmt = sqlsrv_query($conn, $sql, $params);
                
                $leave_list = array();
                if ($stmt) {
                    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                        // 格式化日期
                        if ($row['开始日期'] instanceof DateTime) {
                            $row['开始日期'] = $row['开始日期']->format('Y-m-d');
                        }
                        if ($row['结束日期'] instanceof DateTime) {
                            $row['结束日期'] = $row['结束日期']->format('Y-m-d');
                        }
                        if ($row['申请时间'] instanceof DateTime) {
                            $row['申请时间'] = $row['申请时间']->format('Y-m-d H:i:s');
                        }
                        if ($row['审批时间'] instanceof DateTime) {
                            $row['审批时间'] = $row['审批时间']->format('Y-m-d H:i:s');
                        }
                        if ($row['调休日期'] instanceof DateTime) {
                            $row['调休日期'] = $row['调休日期']->format('Y-m-d');
                        }
                        $leave_list[] = $row;
                    }
                    sqlsrv_free_stmt($stmt);
                }
                
                $response['success'] = true;
                $response['data'] = $leave_list;
                break;
                
            default:
                $response['message'] = '未知的操作';
        }
    } catch (Exception $e) {
        $response['message'] = '错误: ' . $e->getMessage();
    }
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

// 获取员工列表用于下拉选择
$employees_sql = "SELECT [idyg], [员工编号], [名字] FROM [dbo].[员工表] WHERE [员工状态] = '在职' ORDER BY [员工编号]";
$employees_stmt = sqlsrv_query($conn, $employees_sql);
$employees_list = array();
if ($employees_stmt) {
    while ($row = sqlsrv_fetch_array($employees_stmt, SQLSRV_FETCH_ASSOC)) {
        $employees_list[] = $row;
    }
    sqlsrv_free_stmt($employees_stmt);
}

// 获取部门列表
$departments_sql = "SELECT [idbm], [部门名称] FROM [dbo].[部门表] WHERE [是否有效] = 1 ORDER BY [部门名称]";
$departments_stmt = sqlsrv_query($conn, $departments_sql);
$departments_list = array();
if ($departments_stmt) {
    while ($row = sqlsrv_fetch_array($departments_stmt, SQLSRV_FETCH_ASSOC)) {
        $departments_list[] = $row;
    }
    sqlsrv_free_stmt($departments_stmt);
}

// 获取图表数据（仅管理员）
$employee_status_data = array();
$attendance_monthly_data = array('labels' => array(), 'data' => array());
$salary_monthly_data = array('labels' => array(), 'count' => array(), 'total' => array());
$dept_employee_data = array('labels' => array(), 'data' => array());

if ($is_admin) {
    // 1. 员工状态统计
    $employee_status_sql = "SELECT [员工状态], COUNT(*) as count FROM [dbo].[员工表] GROUP BY [员工状态]";
    $employee_status_stmt = sqlsrv_query($conn, $employee_status_sql);
    if ($employee_status_stmt) {
        while ($row = sqlsrv_fetch_array($employee_status_stmt, SQLSRV_FETCH_ASSOC)) {
            $employee_status_data[$row['员工状态']] = $row['count'];
        }
        sqlsrv_free_stmt($employee_status_stmt);
    }

    // 2. 最近6个月考勤记录统计
    $attendance_monthly_sql = "SELECT 
        FORMAT([打卡日期], 'yyyy-MM') as month,
        COUNT(*) as count
    FROM [dbo].[考勤记录表]
    WHERE [打卡日期] >= DATEADD(MONTH, -6, GETDATE())
    GROUP BY FORMAT([打卡日期], 'yyyy-MM')
    ORDER BY month";
    $attendance_monthly_stmt = sqlsrv_query($conn, $attendance_monthly_sql);
    if ($attendance_monthly_stmt) {
        while ($row = sqlsrv_fetch_array($attendance_monthly_stmt, SQLSRV_FETCH_ASSOC)) {
            $attendance_monthly_data['labels'][] = $row['month'];
            $attendance_monthly_data['data'][] = $row['count'];
        }
        sqlsrv_free_stmt($attendance_monthly_stmt);
    }

    // 3. 最近6个月薪资记录统计
    $salary_monthly_sql = "SELECT 
        FORMAT([发薪月份], 'yyyy-MM') as month,
        COUNT(*) as count,
        SUM([实发工资]) as total_salary
    FROM [dbo].[薪资记录表]
    WHERE [发薪月份] >= DATEADD(MONTH, -6, GETDATE())
    GROUP BY FORMAT([发薪月份], 'yyyy-MM')
    ORDER BY month";
    $salary_monthly_stmt = sqlsrv_query($conn, $salary_monthly_sql);
    if ($salary_monthly_stmt) {
        while ($row = sqlsrv_fetch_array($salary_monthly_stmt, SQLSRV_FETCH_ASSOC)) {
            $salary_monthly_data['labels'][] = $row['month'];
            $salary_monthly_data['count'][] = $row['count'];
            $salary_monthly_data['total'][] = floatval($row['total_salary']);
        }
        sqlsrv_free_stmt($salary_monthly_stmt);
    }

    // 4. 部门员工分布
    $dept_employee_sql = "SELECT 
        bm.[部门名称],
        COUNT(yg.[idyg]) as count
    FROM [dbo].[部门表] bm
    LEFT JOIN [dbo].[员工表] yg ON bm.[idbm] = yg.[所属部门id] AND yg.[员工状态] = '在职'
    WHERE bm.[是否有效] = 1
    GROUP BY bm.[部门名称]
    ORDER BY count DESC";
    $dept_employee_stmt = sqlsrv_query($conn, $dept_employee_sql);
    if ($dept_employee_stmt) {
        while ($row = sqlsrv_fetch_array($dept_employee_stmt, SQLSRV_FETCH_ASSOC)) {
            if ($row['count'] > 0) {
                $dept_employee_data['labels'][] = $row['部门名称'];
                $dept_employee_data['data'][] = $row['count'];
            }
        }
        sqlsrv_free_stmt($dept_employee_stmt);
    }
} else {
    // 普通用户：获取个人考勤统计
    if ($employee_id) {
        $myattendance_monthly_sql = "SELECT 
            FORMAT([打卡日期], 'yyyy-MM') as month,
            COUNT(*) as count,
            SUM([工作时长]) as total_hours
        FROM [dbo].[考勤记录表]
        WHERE [员工id] = ? AND [打卡日期] >= DATEADD(MONTH, -6, GETDATE())
        GROUP BY FORMAT([打卡日期], 'yyyy-MM')
        ORDER BY month";
        $myattendance_monthly_stmt = sqlsrv_query($conn, $myattendance_monthly_sql, array($employee_id));
        if ($myattendance_monthly_stmt) {
            while ($row = sqlsrv_fetch_array($myattendance_monthly_stmt, SQLSRV_FETCH_ASSOC)) {
                $attendance_monthly_data['labels'][] = $row['month'];
                $attendance_monthly_data['data'][] = $row['count'];
            }
            sqlsrv_free_stmt($myattendance_monthly_stmt);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>人事管理系统 - 数据管理</title>
    <link rel="stylesheet" href="./css/main.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
    <!-- 使用Font Awesome图标 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* 基础样式，确保即使CSS文件加载失败也能正常显示 */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', 'Microsoft YaHei', sans-serif;
        }

        body {
            background: #f5f7fa;
            color: #333;
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            width: 250px;
            background: #495057;
            color: white;
            padding: 20px 0;
            border-right: 1px solid #dee2e6;
        }

        .sidebar-header {
            padding: 0 20px 20px;
            border-bottom: 1px solid #34495e;
            margin-bottom: 20px;
        }

        .sidebar-header h2 {
            font-size: 18px;
            margin-bottom: 5px;
        }

        .sidebar-header p {
            font-size: 12px;
            opacity: 0.7;
        }

        .nav-menu {
            list-style: none;
        }

        .nav-item {
            margin-bottom: 5px;
        }

        .nav-link {
            display: block;
            padding: 12px 20px;
            color: rgba(255,255,255,0.9);
            text-decoration: none;
            border-left: 3px solid transparent;
        }

        .nav-link:hover {
            background: #5a6268;
            color: white;
        }

        .nav-link.active {
            background: #6c757d;
            color: white;
            border-left-color: #007bff;
            font-weight: 500;
        }

        .nav-link i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }

        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .header {
            background: #495057;
            color: white;
            padding: 20px;
            border-bottom: 1px solid #dee2e6;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 100%;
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

        .user-actions {
            display: flex;
            gap: 10px;
            margin-top: 5px;
            justify-content: flex-end;
        }

        .action-btn {
            background: #6c757d;
            border: 1px solid #5a6268;
            color: white;
            padding: 8px 15px;
            border-radius: 3px;
            cursor: pointer;
            font-size: 14px;
        }

        .action-btn:hover {
            background: #5a6268;
        }

        .container {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
        }

        .dashboard {
            max-width: 1200px;
            margin: 0 auto;
        }

        .welcome-section {
            background: #6c757d;
            color: white;
            padding: 30px;
            border-radius: 5px;
            border: 1px solid #dee2e6;
            margin-bottom: 30px;
            text-align: center;
        }

        .welcome-section h2 {
            color: white;
            margin-bottom: 10px;
            font-size: 32px;
        }

        .welcome-section p {
            color: rgba(255,255,255,0.9);
            font-size: 18px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 3px;
            border: 1px solid #dee2e6;
            text-align: center;
            border-left: 3px solid #6c757d;
        }

        .stat-card:nth-child(1) { border-left-color: #6c757d; }
        .stat-card:nth-child(2) { border-left-color: #6c757d; }
        .stat-card:nth-child(3) { border-left-color: #6c757d; }
        .stat-card:nth-child(4) { border-left-color: #6c757d; }
        .stat-card:nth-child(5) { border-left-color: #6c757d; }
        .stat-card:nth-child(6) { border-left-color: #6c757d; }
        .stat-card:nth-child(7) { border-left-color: #6c757d; }

        .stat-card:hover {
            border-color: #adb5bd;
        }

        .stat-number {
            font-size: 36px;
            font-weight: bold;
            margin-bottom: 5px;
            color: #2c3e50;
        }

        .stat-label {
            color: #555;
            font-size: 14px;
            font-weight: 500;
        }

        /* 内容页样式 */
        .content-section {
            display: none;
        }

        .content-section.active {
            display: block;
        }

        .section-header {
            background: #6c757d;
            color: white;
            padding: 20px;
            border-radius: 3px 3px 0 0;
            border: 1px solid #dee2e6;
            border-bottom: none;
            margin-bottom: 0;
        }

        .section-header h2 {
            color: white;
            margin-bottom: 10px;
            font-size: 24px;
        }

        .section-header p {
            color: rgba(255,255,255,0.9);
        }

        .section-content {
            background: white;
            padding: 20px;
            border-radius: 0 0 3px 3px;
            border: 1px solid #dee2e6;
            border-top: none;
        }

        .table-container {
            overflow-x: auto;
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

        .search-box {
            margin-bottom: 20px;
        }

        .search-box input {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }

        .action-buttons {
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
        }

        .btn-primary {
            background: #007bff;
            color: white;
            border: 1px solid #007bff;
        }

        .btn-primary:hover {
            background: #0056b3;
            border-color: #0056b3;
        }

        .btn-success {
            background: #28a745;
            color: white;
            border: 1px solid #28a745;
        }

        .btn-success:hover {
            background: #218838;
            border-color: #218838;
        }

        .btn-warning {
            background: #ffc107;
            color: #212529;
            border: 1px solid #ffc107;
        }

        .btn-warning:hover {
            background: #e0a800;
            border-color: #e0a800;
        }

        /* 模态框样式 */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.5);
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 25px;
            border-radius: 3px;
            border: 1px solid #dee2e6;
            position: relative;
        }

        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            position: absolute;
            right: 20px;
            top: 15px;
        }

        .close:hover {
            color: #000;
        }

        .modal-header {
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #ddd;
        }

        .modal-header h3 {
            margin: 0;
            color: #333;
        }

        .modal-body {
            margin-bottom: 20px;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding-top: 15px;
            border-top: 1px solid #ddd;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #495057;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            font-family: inherit;
        }

        .form-group textarea {
            resize: vertical;
        }

        .form-control {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }

        .form-control:focus {
            outline: none;
            border-color: #007bff;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .form-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
            justify-content: flex-end;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background: #5a6268;
        }

        .loading-overlay {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            justify-content: center;
            align-items: center;
        }

        .loading-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            text-align: center;
        }

        .loading-spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #6c757d;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            margin: 0 auto 15px;
        }

        /* 响应式设计 */
        @media (max-width: 768px) {
            body {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                height: auto;
            }

            .header-content {
                flex-direction: column;
                text-align: center;
                gap: 15px;
            }

            .user-info {
                text-align: center;
            }

            .user-actions {
                justify-content: center;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            table {
                font-size: 12px;
            }

            th, td {
                padding: 8px 10px;
            }
        }

        .badge {
            background: #e74c3c;
            color: white;
            border-radius: 10px;
            padding: 2px 6px;
            font-size: 11px;
            margin-left: 5px;
        }

        .stats-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .tab-btn {
            padding: 10px 20px;
            border: 1px solid #ddd;
            background: white;
            cursor: pointer;
            border-radius: 5px;
        }

        .tab-btn:hover {
            background: #f8f9fa;
        }

        .tab-btn.active {
            background: #6c757d;
            color: white;
            border-color: #6c757d;
        }

        .stats-tab-content {
            padding: 20px 0;
        }
    </style>
</head>
<body>
    <!-- 侧边导航栏 -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h2>人事管理系统</h2>
            <p>企业人力资源平台</p>
        </div>
        <ul class="nav-menu">
            <li class="nav-item">
                <a href="#" class="nav-link active" onclick="showSection('dashboard')">
                    <i class="fas fa-home"></i>系统首页
                </a>
            </li>
            <?php if ($is_admin): ?>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('employees')">
                    <i class="fas fa-users"></i>员工管理
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('departments')">
                    <i class="fas fa-sitemap"></i>部门职位
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('attendance')">
                    <i class="fas fa-calendar-check"></i>考勤管理
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('schedule')">
                    <i class="fas fa-calendar-alt"></i>排班管理
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('salary')">
                    <i class="fas fa-money-bill-wave"></i>薪资管理
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('education')">
                    <i class="fas fa-graduation-cap"></i>教育信息
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('changes')">
                    <i class="fas fa-exchange-alt"></i>员工变动
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('leave')">
                    <i class="fas fa-calendar-times"></i>请假管理
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('notifications')">
                    <i class="fas fa-bell"></i>通知中心
                    <span id="notificationBadge" class="badge" style="display: none;">0</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('statistics')">
                    <i class="fas fa-chart-bar"></i>数据统计
                </a>
            </li>
            <?php else: ?>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('myinfo')">
                    <i class="fas fa-user"></i>我的信息
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('myattendance')">
                    <i class="fas fa-calendar-check"></i>我的考勤
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('mysalary')">
                    <i class="fas fa-money-bill-wave"></i>我的薪资
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('myleave')">
                    <i class="fas fa-calendar-times"></i>我的请假
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link" onclick="showSection('mynotifications')">
                    <i class="fas fa-bell"></i>我的通知
                    <span id="myNotificationBadge" class="badge" style="display: none;">0</span>
                </a>
            </li>
            <?php endif; ?>
        </ul>
    </div>

    <!-- 主内容区 -->
    <div class="main-content">
        <div class="header">
            <div class="header-content">
                <div class="logo">
                    <h1>人事数据管理系统</h1>
                    <p>欢迎使用企业人力资源信息管理平台</p>
                </div>
                <div class="user-info">
                    <div>欢迎，<?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars($_SESSION['user_type']); ?>)</div>
                    <div class="user-actions">
                        <button class="action-btn" onclick="logout()">退出登录</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="container">
            <!-- 系统首页 -->
            <div id="dashboard" class="content-section active">
                <div class="dashboard">
                    <div class="welcome-section">
                        <h2>欢迎使用人事管理系统</h2>
                        <p><?php echo $is_admin ? '高效管理企业人力资源，提升管理效率' : '查看个人信息、考勤记录和薪资信息'; ?></p>
                        <?php if ($is_admin && count($contractRemindersData) > 0): ?>
                            <div style="margin-top: 20px; padding: 15px; background: rgba(255,255,255,0.2); border-radius: 10px;">
                                <strong>⚠️ 合同到期提醒：</strong> 有 <?php echo count($contractRemindersData); ?> 名员工的合同即将到期
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($is_admin): ?>
                    <div class="stats">
                        <?php
                        // 获取各表统计信息（仅管理员可见）
                        $tables = [
                            '员工总数' => '[dbo].[员工表]',
                            '部门' => '[dbo].[部门表]',
                            '职位' => '[dbo].[职位表]',
                            '员工变动' => '[dbo].[员工变动表]',
                            '教育信息' => '[dbo].[员工教育表]',
                            '考勤记录' => '[dbo].[考勤记录表]',
                            '薪资记录' => '[dbo].[薪资记录表]'
                        ];
                        
                        foreach ($tables as $name => $table) {
                            $sql = "SELECT COUNT(*) as count FROM $table";
                            $stmt = sqlsrv_query($conn, $sql);
                            if ($stmt) {
                                $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
                                echo "
                                <div class='stat-card'>
                                    <div class='stat-number'>{$row['count']}</div>
                                    <div class='stat-label'>$name</div>
                                </div>";
                                sqlsrv_free_stmt($stmt);
                            } else {
                                echo "
                                <div class='stat-card'>
                                    <div class='stat-number'>0</div>
                                    <div class='stat-label'>$name</div>
                                </div>";
                            }
                        }
                        ?>
                    </div>
                    <?php else: ?>
                    <!-- 普通用户显示个人信息摘要 -->
                    <?php
                    if ($employee_id) {
                        $myinfo_sql = "SELECT yg.*, bm.[部门名称], zw.[职位名称] 
                                      FROM [dbo].[员工表] yg 
                                      LEFT JOIN [dbo].[部门表] bm ON yg.[所属部门id] = bm.[idbm] 
                                      LEFT JOIN [dbo].[职位表] zw ON yg.[职位id] = zw.[idzw]
                                      WHERE yg.[idyg] = ?";
                        $myinfo_stmt = sqlsrv_query($conn, $myinfo_sql, array($employee_id));
                        if ($myinfo_stmt && $myinfo = sqlsrv_fetch_array($myinfo_stmt, SQLSRV_FETCH_ASSOC)) {
                            $hireDate = $myinfo['入职日期'] ? $myinfo['入职日期']->format('Y-m-d') : '';
                            echo "
                            <div style='display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;'>
                                <div class='stat-card'>
                                    <div class='stat-label'>姓名</div>
                                    <div class='stat-number' style='font-size: 24px;'>{$myinfo['名字']}</div>
                                </div>
                                <div class='stat-card'>
                                    <div class='stat-label'>员工编号</div>
                                    <div class='stat-number' style='font-size: 24px;'>{$myinfo['员工编号']}</div>
                                </div>
                                <div class='stat-card'>
                                    <div class='stat-label'>部门</div>
                                    <div class='stat-number' style='font-size: 24px;'>" . htmlspecialchars($myinfo['部门名称'] ?: '未分配') . "</div>
                                </div>
                                <div class='stat-card'>
                                    <div class='stat-label'>职位</div>
                                    <div class='stat-number' style='font-size: 24px;'>" . htmlspecialchars($myinfo['职位名称'] ?: '未分配') . "</div>
                                </div>
                                <div class='stat-card'>
                                    <div class='stat-label'>入职日期</div>
                                    <div class='stat-number' style='font-size: 24px;'>{$hireDate}</div>
                                </div>
                                <div class='stat-card'>
                                    <div class='stat-label'>员工状态</div>
                                    <div class='stat-number' style='font-size: 24px;'>{$myinfo['员工状态']}</div>
                                </div>
                            </div>";
                            sqlsrv_free_stmt($myinfo_stmt);
                        }
                    }
                    ?>
                    <?php endif; ?>

                    <?php if ($is_admin && count($contractRemindersData) > 0): ?>
                    <div style="margin-top: 30px; background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="color: #e74c3c; margin-bottom: 15px;">
                            <i class="fas fa-exclamation-triangle"></i> 合同到期提醒
                        </h3>
                        <div style="max-height: 200px; overflow-y: auto;">
                            <table style="width: 100%; font-size: 13px;">
                                <thead>
                                    <tr style="background: #f8f9fa;">
                                        <th style="padding: 8px;">员工编号</th>
                                        <th style="padding: 8px;">姓名</th>
                                        <th style="padding: 8px;">部门</th>
                                        <th style="padding: 8px;">到期日期</th>
                                        <th style="padding: 8px;">剩余天数</th>
                                        <th style="padding: 8px;">提醒级别</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach (array_slice($contractRemindersData, 0, 10) as $reminder): ?>
                                    <tr>
                                        <td style="padding: 8px;"><?php echo htmlspecialchars($reminder['员工编号']); ?></td>
                                        <td style="padding: 8px;"><?php echo htmlspecialchars($reminder['名字']); ?></td>
                                        <td style="padding: 8px;"><?php echo htmlspecialchars($reminder['部门名称']); ?></td>
                                        <td style="padding: 8px;"><?php echo $reminder['合同到期日期']->format('Y-m-d'); ?></td>
                                        <td style="padding: 8px; color: <?php echo $reminder['剩余天数'] < 0 ? '#dc3545' : ($reminder['剩余天数'] < 7 ? '#ffc107' : '#28a745'); ?>;">
                                            <?php echo $reminder['剩余天数']; ?> 天
                                        </td>
                                        <td style="padding: 8px;">
                                            <span style="padding: 3px 8px; border-radius: 3px; font-size: 11px; 
                                                background: <?php 
                                                    echo $reminder['提醒级别'] == '已到期' ? '#dc3545' : 
                                                           ($reminder['提醒级别'] == '7天内到期' ? '#ffc107' : '#17a2b8'); 
                                                ?>; color: white;">
                                                <?php echo htmlspecialchars($reminder['提醒级别']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- 数据可视化图表区域 -->
                    <?php if ($is_admin): ?>
                    <div style="margin-top: 30px; display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 20px;">
                        <!-- 员工状态分布饼图 -->
                        <div style="background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                            <h3 style="color: #2c3e50; margin-bottom: 15px;">
                                <i class="fas fa-users"></i> 员工状态分布
                            </h3>
                            <canvas id="employeeStatusChart" style="max-height: 300px;"></canvas>
                        </div>
                        
                        <!-- 部门员工分布柱状图 -->
                        <div style="background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                            <h3 style="color: #2c3e50; margin-bottom: 15px;">
                                <i class="fas fa-sitemap"></i> 部门员工分布
                            </h3>
                            <canvas id="deptEmployeeChart" style="max-height: 300px;"></canvas>
                        </div>
                        
                        <!-- 考勤记录趋势图 -->
                        <div style="background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                            <h3 style="color: #2c3e50; margin-bottom: 15px;">
                                <i class="fas fa-calendar-check"></i> 考勤记录趋势（近6个月）
                            </h3>
                            <canvas id="attendanceTrendChart" style="max-height: 300px;"></canvas>
                    </div>
                        
                        <!-- 薪资发放趋势图 -->
                        <div style="background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                            <h3 style="color: #2c3e50; margin-bottom: 15px;">
                                <i class="fas fa-money-bill-wave"></i> 薪资发放趋势（近6个月）
                            </h3>
                            <canvas id="salaryTrendChart" style="max-height: 300px;"></canvas>
                </div>
            </div>
                    <?php else: ?>
                    <!-- 普通用户：个人考勤趋势图 -->
                    <?php if (count($attendance_monthly_data['labels']) > 0): ?>
                    <div style="margin-top: 30px; background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="color: #2c3e50; margin-bottom: 15px;">
                            <i class="fas fa-calendar-check"></i> 我的考勤趋势（近6个月）
                        </h3>
                        <canvas id="myAttendanceTrendChart" style="max-height: 300px;"></canvas>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                    
                    <?php if ($is_admin && count($deptStatsData) > 0): ?>
                    <div style="margin-top: 30px; background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="color: #2c3e50; margin-bottom: 15px;">
                            <i class="fas fa-chart-bar"></i> 部门人员统计
                        </h3>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                            <?php foreach (array_slice($deptStatsData, 0, 6) as $dept): ?>
                            <div style="padding: 15px; background: #34495e; border-radius: 10px; color: white;">
                                <div style="font-size: 24px; font-weight: bold; margin-bottom: 5px;">
                                    <?php echo $dept['在职人数']; ?>
                                </div>
                                <div style="font-size: 14px; opacity: 0.9;">
                                    <?php echo htmlspecialchars($dept['部门名称']); ?>
                                </div>
                                <div style="font-size: 12px; opacity: 0.7; margin-top: 5px;">
                                    总 <?php echo $dept['员工总数']; ?> 人
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($is_admin): ?>
            <!-- 员工管理 -->
            <div id="employees" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-users"></i> 员工管理</h2>
                    <p>管理员工基本信息、入职离职等操作</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-primary" onclick="window.location.href='man_yg.php'">进入管理</button>
                        <button class="btn btn-success" onclick="importEmployees()">批量导入</button>
                        <button class="btn btn-warning" onclick="exportEmployees()">导出数据</button>
                    </div>
                    <div class="search-box">
                        <input type="text" id="searchEmployees" placeholder="搜索员工信息..." onkeyup="filterTable('employeesTable', this.value)">
                    </div>
                    <div class="table-container">
                        <table id="employeesTable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>员工编号</th>
                                    <th>姓名</th>
                                    <th>性别</th>
                                    <th>出生日期</th>
                                    <th>手机号</th>
                                    <th>邮箱</th>
                                    <th>婚姻状态</th>
                                    <th>入职日期</th>
                                    <th>员工状态</th>
                                    <th>操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sql = "SELECT TOP 50 * FROM [dbo].[员工表] ORDER BY idyg DESC";
                                $stmt = sqlsrv_query($conn, $sql);
                                if ($stmt) {
                                    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                        $birthDate = $row['出生日期'] ? $row['出生日期']->format('Y-m-d') : '';
                                        $hireDate = $row['入职日期'] ? $row['入职日期']->format('Y-m-d') : '';
                                        
                                        echo "
                                        <tr>
                                            <td>{$row['idyg']}</td>
                                            <td>{$row['员工编号']}</td>
                                            <td>{$row['名字']}</td>
                                            <td>{$row['性别']}</td>
                                            <td>{$birthDate}</td>
                                            <td>{$row['手机号']}</td>
                                            <td>{$row['邮箱']}</td>
                                            <td>{$row['婚姻状态']}</td>
                                            <td>{$hireDate}</td>
                                            <td>{$row['员工状态']}</td>
                                            <td>
                                                <button class='btn btn-primary' style='padding: 5px 10px; font-size: 12px;' onclick=\"window.location.href='man_yg.php'\">进入管理</button>
                                            </td>
                                        </tr>";
                                    }
                                    sqlsrv_free_stmt($stmt);
                                } else {
                                    echo "<tr><td colspan='11' style='text-align: center; color: red;'>查询员工表失败: " . print_r(sqlsrv_errors(), true) . "</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 部门职位 -->
            <div id="departments" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-sitemap"></i> 部门职位管理</h2>
                    <p>管理组织架构和职位设置</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-primary" onclick="window.location.href='man_zw.php'">进入管理</button>
                    </div>
                    <div class="search-box">
                        <input type="text" id="searchDepartments" placeholder="搜索部门职位信息..." onkeyup="filterTable('departmentsTable', this.value)">
                    </div>
                    <div class="table-container">
                        <table id="departmentsTable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>部门编号</th>
                                    <th>部门名称</th>
                                    <th>上级部门ID</th>
                                    <th>职位ID</th>
                                    <th>职位名称</th>
                                    <th>职级</th>
                                    <th>职位描述</th>
                                    <th>创建时间</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sql = "SELECT TOP 50 bm.[idbm], bm.[部门编号], bm.[部门名称], bm.[上级部门id], 
                                        zw.[idzw] as [职位id], zw.[职位名称], zw.[职级], zw.[职位描述], 
                                        bm.[创建时间]
                                        FROM [dbo].[部门表] bm
                                        LEFT JOIN [dbo].[职位表] zw ON bm.[idbm] = zw.[所属部门id]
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
                                            <td>" . ($row['职位id'] ?: '') . "</td>
                                            <td>" . htmlspecialchars($row['职位名称'] ?: '') . "</td>
                                            <td>" . ($row['职级'] ?: '') . "</td>
                                            <td>" . htmlspecialchars($row['职位描述'] ?: '') . "</td>
                                            <td>{$createTime}</td>
                                        </tr>";
                                    }
                                    sqlsrv_free_stmt($stmt);
                                } else {
                                    echo "<tr><td colspan='9' style='text-align: center; color: red;'>查询部门表失败: " . print_r(sqlsrv_errors(), true) . "</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 考勤管理 -->
            <div id="attendance" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-calendar-check"></i> 考勤管理</h2>
                    <p>管理员工考勤记录和统计报表</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-primary" onclick="window.location.href='man_kq.php'">进入管理</button>
                        <button class="btn btn-success" onclick="generateAttendanceReport()">生成考勤报表</button>
                        <button class="btn btn-warning" onclick="batchGenerateAttendance()">批量生成考勤</button>
                    </div>
                    <div class="search-box">
                        <input type="text" id="searchAttendance" placeholder="搜索考勤记录..." onkeyup="filterTable('attendanceTable', this.value)">
                    </div>
                    <div class="table-container">
                        <table id="attendanceTable">
                            <thead>
                                <tr>
                                    <th>记录ID</th>
                                    <th>员工ID</th>
                                    <th>打卡日期</th>
                                    <th>上班时间</th>
                                    <th>上班状态</th>
                                    <th>下班时间</th>
                                    <th>下班状态</th>
                                    <th>工作时长</th>
                                    <th>加班时长</th>
                                    <th>考勤备注</th>
                                    <th>创建时间</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                // 检查考勤记录表是否存在
                                $sql = "SELECT TOP 50 * FROM [dbo].[考勤记录表] ORDER BY idkq DESC";
                                $stmt = sqlsrv_query($conn, $sql);
                                if ($stmt) {
                                    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                        $punchDate = $row['打卡日期'] ? $row['打卡日期']->format('Y-m-d') : '';
                                        $workStart = $row['上班时间'] ? $row['上班时间']->format('Y-m-d H:i:s') : '';
                                        $workEnd = $row['下班时间'] ? $row['下班时间']->format('Y-m-d H:i:s') : '';
                                        $createTime = $row['创建时间'] ? $row['创建时间']->format('Y-m-d H:i:s') : '';
                                        
                                        echo "
                                        <tr>
                                            <td>{$row['idkq']}</td>
                                            <td>{$row['员工id']}</td>
                                            <td>{$punchDate}</td>
                                            <td>{$workStart}</td>
                                            <td>{$row['上班状态']}</td>
                                            <td>{$workEnd}</td>
                                            <td>{$row['下班状态']}</td>
                                            <td>{$row['工作时长']}</td>
                                            <td>{$row['加班时长']}</td>
                                            <td>{$row['考勤备注']}</td>
                                            <td>{$createTime}</td>
                                        </tr>";
                                    }
                                    sqlsrv_free_stmt($stmt);
                                } else {
                                    echo "<tr><td colspan='11' style='text-align: center; color: red;'>查询考勤记录表失败或表不存在: " . print_r(sqlsrv_errors(), true) . "</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 排班管理 -->
            <div id="schedule" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-calendar-alt"></i> 排班管理</h2>
                    <p>管理员工排班计划和班次安排</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-primary" onclick="window.location.href='man_pb.php'">进入管理</button>
                        <button class="btn btn-success" onclick="generateScheduleReport()">生成排班报表</button>
                    </div>
                    <div class="search-box">
                        <input type="text" id="searchSchedule" placeholder="搜索排班记录..." onkeyup="filterTable('scheduleTable', this.value)">
                    </div>
                    <div class="table-container">
                        <table id="scheduleTable">
                            <thead>
                                <tr>
                                    <th>员工编号</th>
                                    <th>员工姓名</th>
                                    <th>部门</th>
                                    <th>班次</th>
                                    <th>排班日期</th>
                                    <th>状态</th>
                                    <th>是否加班</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                // 检查排班计划表是否存在
                                $schedule_sql = "SELECT TOP 50 
                                    pb.[idpb],
                                    yg.[员工编号],
                                    yg.[名字] AS [员工姓名],
                                    bm.[部门名称],
                                    bc.[班次名称],
                                    pb.[排班日期],
                                    pb.[排班状态],
                                    pb.[是否加班],
                                    pb.[加班时长]
                                FROM [dbo].[排班计划表] pb
                                INNER JOIN [dbo].[员工表] yg ON pb.[员工id] = yg.[idyg]
                                LEFT JOIN [dbo].[部门表] bm ON yg.[所属部门id] = bm.[idbm]
                                INNER JOIN [dbo].[班次表] bc ON pb.[班次id] = bc.[idbc]
                                WHERE yg.[员工状态] = '在职'
                                ORDER BY pb.[排班日期] DESC, yg.[员工编号]";
                                
                                $schedule_stmt = sqlsrv_query($conn, $schedule_sql);
                                if ($schedule_stmt) {
                                    $has_schedule = false;
                                    while ($row = sqlsrv_fetch_array($schedule_stmt, SQLSRV_FETCH_ASSOC)) {
                                        $has_schedule = true;
                                        $scheduleDate = $row['排班日期'] ? $row['排班日期']->format('Y-m-d') : '';
                                        $statusClass = 'status-' . htmlspecialchars($row['排班状态']);
                                        
                                        echo "
                                        <tr>
                                            <td>{$row['员工编号']}</td>
                                            <td>{$row['员工姓名']}</td>
                                            <td>" . ($row['部门名称'] ?? '-') . "</td>
                                            <td>{$row['班次名称']}</td>
                                            <td>{$scheduleDate}</td>
                                            <td><span class='status-badge {$statusClass}'>{$row['排班状态']}</span></td>
                                            <td>" . ($row['是否加班'] ? "<span style='color: #f57c00;'><i class='fas fa-clock'></i> {$row['加班时长']}小时</span>" : "否") . "</td>
                                        </tr>";
                                    }
                                    if (!$has_schedule) {
                                        echo "<tr><td colspan='7' style='text-align: center; color: #999; padding: 40px;'>
                                            <i class='fas fa-inbox' style='font-size: 48px; opacity: 0.3;'></i>
                                            <p style='margin-top: 10px;'>暂无排班记录，请先执行数据库脚本创建排班表</p>
                                        </td></tr>";
                                    }
                                    sqlsrv_free_stmt($schedule_stmt);
                                } else {
                                    // 检查是否是表不存在
                                    $errors = sqlsrv_errors();
                                    $error_msg = '';
                                    if ($errors) {
                                        $error_msg = $errors[0]['message'];
                                    }
                                    if (strpos($error_msg, '排班计划表') !== false || strpos($error_msg, 'Invalid object name') !== false) {
                                        echo "<tr><td colspan='7' style='text-align: center; color: #f57c00; padding: 40px;'>
                                            <i class='fas fa-exclamation-triangle' style='font-size: 48px;'></i>
                                            <p style='margin-top: 10px;'>排班管理功能尚未初始化</p>
                                            <p style='margin-top: 5px; font-size: 14px;'>请先执行 schedule_management.sql 脚本创建排班相关数据表</p>
                                        </td></tr>";
                                    } else {
                                        echo "<tr><td colspan='7' style='text-align: center; color: red;'>查询排班记录失败: " . htmlspecialchars($error_msg) . "</td></tr>";
                                    }
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 薪资管理 -->
            <div id="salary" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-money-bill-wave"></i> 薪资管理</h2>
                    <p>管理员工薪资计算和发放记录</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-primary" onclick="window.location.href='man_xz.php'">进入管理</button>
                        <button class="btn btn-success" onclick="calculateSalary()">计算薪资</button>
                        <button class="btn btn-warning" onclick="generateMonthlyReport()">生成月度报表</button>
                        <button class="btn btn-primary" onclick="showDepartmentSalaryStats()">部门薪资统计</button>
                    </div>
                    <div class="search-box">
                        <input type="text" id="searchSalary" placeholder="搜索薪资记录..." onkeyup="filterTable('salaryTable', this.value)">
                    </div>
                    <div class="table-container">
                        <table id="salaryTable">
                            <thead>
                                <tr>
                                    <th>记录ID</th>
                                    <th>员工ID</th>
                                    <th>发薪月份</th>
                                    <th>基本工资</th>
                                    <th>岗位津贴</th>
                                    <th>绩效奖金</th>
                                    <th>加班工资</th>
                                    <th>应发工资</th>
                                    <th>实发工资</th>
                                    <th>发放状态</th>
                                    <th>发放日期</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                // 检查薪资记录表是否存在
                                $sql = "SELECT TOP 50 * FROM [dbo].[薪资记录表] ORDER BY idxz DESC";
                                $stmt = sqlsrv_query($conn, $sql);
                                if ($stmt) {
                                    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                        $salaryMonth = $row['发薪月份'] ? $row['发薪月份']->format('Y-m-d') : '';
                                        $payDate = $row['发放日期'] ? $row['发放日期']->format('Y-m-d') : '';
                                        
                                        echo "
                                        <tr>
                                            <td>{$row['idxz']}</td>
                                            <td>{$row['员工id']}</td>
                                            <td>{$salaryMonth}</td>
                                            <td>{$row['基本工资']}</td>
                                            <td>{$row['岗位津贴']}</td>
                                            <td>{$row['绩效奖金']}</td>
                                            <td>{$row['加班工资']}</td>
                                            <td>{$row['应发工资']}</td>
                                            <td>{$row['实发工资']}</td>
                                            <td>{$row['发放状态']}</td>
                                            <td>{$payDate}</td>
                                        </tr>";
                                    }
                                    sqlsrv_free_stmt($stmt);
                                } else {
                                    echo "<tr><td colspan='11' style='text-align: center; color: red;'>查询薪资记录表失败或表不存在: " . print_r(sqlsrv_errors(), true) . "</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 教育信息管理 -->
            <div id="education" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-graduation-cap"></i> 教育信息管理</h2>
                    <p>管理员工学历和教育背景信息</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-primary" onclick="window.location.href='man_jy.php'">进入管理</button>
                </div>
                    <div class="search-box">
                        <input type="text" id="searchEducation" placeholder="搜索教育信息..." onkeyup="filterTable('educationTable', this.value)">
            </div>
                    <div class="table-container">
                        <table id="educationTable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>员工编号</th>
                                    <th>员工姓名</th>
                                    <th>学历层次</th>
                                    <th>学校名称</th>
                                    <th>专业</th>
                                    <th>入学时间</th>
                                    <th>毕业时间</th>
                                    <th>是否最高学历</th>
                                    <th>创建时间</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sql = "SELECT edu.*, yg.[员工编号], yg.[名字] 
                                        FROM [dbo].[员工教育表] edu
                                        LEFT JOIN [dbo].[员工表] yg ON edu.[员工id] = yg.[idyg]
                                        ORDER BY edu.[idedu] DESC";
                                $stmt = sqlsrv_query($conn, $sql);
                                if ($stmt) {
                                    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                        $enrollDate = $row['入学时间'] ? $row['入学时间']->format('Y-m-d') : '';
                                        $gradDate = $row['毕业时间'] ? $row['毕业时间']->format('Y-m-d') : '';
                                        $createTime = $row['创建时间'] ? $row['创建时间']->format('Y-m-d H:i:s') : '';
                                        $isHighest = $row['是否最高学历'] ? '是' : '否';
                                        
                                        echo "
                                        <tr>
                                            <td>{$row['idedu']}</td>
                                            <td>{$row['员工编号']}</td>
                                            <td>{$row['名字']}</td>
                                            <td>{$row['学历层次']}</td>
                                            <td>{$row['学校名称']}</td>
                                            <td>{$row['专业']}</td>
                                            <td>{$enrollDate}</td>
                                            <td>{$gradDate}</td>
                                            <td>{$isHighest}</td>
                                            <td>{$createTime}</td>
                                        </tr>";
                                    }
                                    sqlsrv_free_stmt($stmt);
                                } else {
                                    echo "<tr><td colspan='10' style='text-align: center; color: red;'>查询教育信息表失败或表不存在: " . print_r(sqlsrv_errors(), true) . "</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- 员工变动管理 -->
            <div id="changes" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-exchange-alt"></i> 员工变动管理</h2>
                    <p>管理员工岗位变动和状态变更记录</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-primary" onclick="window.location.href='man_ygbd.php'">进入管理</button>
                </div>
                    <div class="search-box">
                        <input type="text" id="searchChanges" placeholder="搜索员工变动记录..." onkeyup="filterTable('changesTable', this.value)">
            </div>
                    <div class="table-container">
                        <table id="changesTable">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>员工编号</th>
                                    <th>员工姓名</th>
                                    <th>变动类型</th>
                                    <th>变动日期</th>
                                    <th>原部门ID</th>
                                    <th>新部门ID</th>
                                    <th>原职位</th>
                                    <th>新职位</th>
                                    <th>变动原因</th>
                                    <th>创建时间</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sql = "SELECT tr.*, yg.[员工编号], yg.[名字] 
                                        FROM [dbo].[员工变动表] tr
                                        LEFT JOIN [dbo].[员工表] yg ON tr.[员工id] = yg.[idyg]
                                        ORDER BY tr.[变动日期] DESC, tr.[idtr] DESC";
                                $stmt = sqlsrv_query($conn, $sql);
                                if ($stmt) {
                                    while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                                        $changeDate = $row['变动日期'] ? $row['变动日期']->format('Y-m-d') : '';
                                        $createTime = $row['创建时间'] ? $row['创建时间']->format('Y-m-d H:i:s') : '';
                                        
                                        echo "
                                        <tr>
                                            <td>{$row['idtr']}</td>
                                            <td>{$row['员工编号']}</td>
                                            <td>{$row['名字']}</td>
                                            <td>{$row['变动类型']}</td>
                                            <td>{$changeDate}</td>
                                            <td>{$row['原部门id']}</td>
                                            <td>{$row['新部门id']}</td>
                                            <td>{$row['原职位']}</td>
                                            <td>{$row['新职位']}</td>
                                            <td>" . htmlspecialchars($row['变动原因']) . "</td>
                                            <td>{$createTime}</td>
                                        </tr>";
                                    }
                                    sqlsrv_free_stmt($stmt);
                                } else {
                                    echo "<tr><td colspan='11' style='text-align: center; color: red;'>查询员工变动表失败或表不存在: " . print_r(sqlsrv_errors(), true) . "</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if (!$is_admin && $employee_id): ?>
            <!-- 我的信息 -->
            <div id="myinfo" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-user"></i> 我的信息</h2>
                    <p>查看和编辑个人基本信息</p>
                    <div style="margin-top: 15px;">
                        <button id="editMyInfoBtn" class="btn btn-primary" onclick="toggleEditMyInfo()">
                            <i class="fas fa-edit"></i> 编辑信息
                        </button>
                        <button id="saveMyInfoBtn" class="btn btn-success" onclick="saveMyInfo()" style="display: none;">
                            <i class="fas fa-save"></i> 保存
                        </button>
                        <button id="cancelMyInfoBtn" class="btn btn-secondary" onclick="cancelEditMyInfo()" style="display: none;">
                            <i class="fas fa-times"></i> 取消
                        </button>
                    </div>
                </div>
                <div class="section-content">
                    <?php
                    $myinfo_sql = "SELECT yg.*, bm.[部门名称], zw.[职位名称] 
                                  FROM [dbo].[员工表] yg 
                                  LEFT JOIN [dbo].[部门表] bm ON yg.[所属部门id] = bm.[idbm] 
                                  LEFT JOIN [dbo].[职位表] zw ON yg.[职位id] = zw.[idzw]
                                  WHERE yg.[idyg] = ?";
                    $myinfo_stmt = sqlsrv_query($conn, $myinfo_sql, array($employee_id));
                    if ($myinfo_stmt && $myinfo = sqlsrv_fetch_array($myinfo_stmt, SQLSRV_FETCH_ASSOC)) {
                        $birthDate = $myinfo['出生日期'] ? $myinfo['出生日期']->format('Y-m-d') : '';
                        $hireDate = $myinfo['入职日期'] ? $myinfo['入职日期']->format('Y-m-d') : '';
                        $regularDate = $myinfo['转正日期'] ? $myinfo['转正日期']->format('Y-m-d') : '';
                        $contractDate = $myinfo['合同到期日期'] ? $myinfo['合同到期日期']->format('Y-m-d') : '';
                        ?>
                        <form id="myInfoForm">
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                                <div style="background: #f8f9fa; padding: 20px; border-radius: 10px;">
                                    <h3 style="margin-bottom: 15px; color: #2c3e50;">基本信息</h3>
                                    <table style="width: 100%;">
                                        <tr><td style="padding: 8px; font-weight: bold; width: 120px;">员工编号：</td><td style="padding: 8px;"><?php echo htmlspecialchars($myinfo['员工编号']); ?></td></tr>
                                        <tr><td style="padding: 8px; font-weight: bold;">姓名：</td><td style="padding: 8px;"><?php echo htmlspecialchars($myinfo['名字']); ?></td></tr>
                                        <tr><td style="padding: 8px; font-weight: bold;">性别：</td><td style="padding: 8px;"><?php echo htmlspecialchars($myinfo['性别']); ?></td></tr>
                                        <tr><td style="padding: 8px; font-weight: bold;">出生日期：</td><td style="padding: 8px;"><?php echo $birthDate; ?></td></tr>
                                        <tr><td style="padding: 8px; font-weight: bold;">身份证号：</td><td style="padding: 8px;"><?php echo htmlspecialchars($myinfo['身份证号']); ?></td></tr>
                                        <tr><td style="padding: 8px; font-weight: bold;">婚姻状态：</td><td style="padding: 8px;"><?php echo htmlspecialchars($myinfo['婚姻状态']); ?></td></tr>
                                    </table>
                                </div>
                                <div style="background: #f8f9fa; padding: 20px; border-radius: 10px;">
                                    <h3 style="margin-bottom: 15px; color: #2c3e50;">联系信息 <span style="font-size: 12px; color: #666;">(可编辑)</span></h3>
                                    <table style="width: 100%;">
                                        <tr>
                                            <td style="padding: 8px; font-weight: bold; width: 120px;">手机号：</td>
                                            <td style="padding: 8px;">
                                                <span class="myinfo-display"><?php echo htmlspecialchars($myinfo['手机号'] ?: ''); ?></span>
                                                <input type="text" name="phone" class="myinfo-edit form-control" value="<?php echo htmlspecialchars($myinfo['手机号'] ?: ''); ?>" style="display: none;" placeholder="请输入手机号">
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding: 8px; font-weight: bold;">邮箱：</td>
                                            <td style="padding: 8px;">
                                                <span class="myinfo-display"><?php echo htmlspecialchars($myinfo['邮箱'] ?: ''); ?></span>
                                                <input type="email" name="email" class="myinfo-edit form-control" value="<?php echo htmlspecialchars($myinfo['邮箱'] ?: ''); ?>" style="display: none;" placeholder="请输入邮箱">
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding: 8px; font-weight: bold;">紧急联系人：</td>
                                            <td style="padding: 8px;">
                                                <span class="myinfo-display"><?php echo htmlspecialchars($myinfo['紧急联系人'] ?: ''); ?></span>
                                                <input type="text" name="emergency_contact" class="myinfo-edit form-control" value="<?php echo htmlspecialchars($myinfo['紧急联系人'] ?: ''); ?>" style="display: none;" placeholder="请输入紧急联系人">
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding: 8px; font-weight: bold;">紧急联系人电话：</td>
                                            <td style="padding: 8px;">
                                                <span class="myinfo-display"><?php echo htmlspecialchars($myinfo['紧急联系人电话'] ?: ''); ?></span>
                                                <input type="text" name="emergency_phone" class="myinfo-edit form-control" value="<?php echo htmlspecialchars($myinfo['紧急联系人电话'] ?: ''); ?>" style="display: none;" placeholder="请输入紧急联系人电话">
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                                <div style="background: #f8f9fa; padding: 20px; border-radius: 10px;">
                                    <h3 style="margin-bottom: 15px; color: #2c3e50;">职位信息</h3>
                                    <table style="width: 100%;">
                                        <tr><td style="padding: 8px; font-weight: bold; width: 120px;">部门：</td><td style="padding: 8px;"><?php echo htmlspecialchars($myinfo['部门名称'] ?: '未分配'); ?></td></tr>
                                        <tr><td style="padding: 8px; font-weight: bold;">职位：</td><td style="padding: 8px;"><?php echo htmlspecialchars($myinfo['职位名称'] ?: '未分配'); ?></td></tr>
                                        <tr><td style="padding: 8px; font-weight: bold;">员工状态：</td><td style="padding: 8px;"><?php echo htmlspecialchars($myinfo['员工状态']); ?></td></tr>
                                        <tr><td style="padding: 8px; font-weight: bold;">入职日期：</td><td style="padding: 8px;"><?php echo $hireDate; ?></td></tr>
                                        <tr><td style="padding: 8px; font-weight: bold;">转正日期：</td><td style="padding: 8px;"><?php echo $regularDate; ?></td></tr>
                                        <tr><td style="padding: 8px; font-weight: bold;">合同到期日期：</td><td style="padding: 8px;"><?php echo $contractDate; ?></td></tr>
                                    </table>
                                </div>
                                <div style="background: #f8f9fa; padding: 20px; border-radius: 10px;">
                                    <h3 style="margin-bottom: 15px; color: #2c3e50;">财务信息 <span style="font-size: 12px; color: #666;">(可编辑)</span></h3>
                                    <table style="width: 100%;">
                                        <tr>
                                            <td style="padding: 8px; font-weight: bold; width: 120px;">银行卡号：</td>
                                            <td style="padding: 8px;">
                                                <span class="myinfo-display"><?php echo htmlspecialchars($myinfo['银行卡号'] ?: ''); ?></span>
                                                <input type="text" name="bank_card" class="myinfo-edit form-control" value="<?php echo htmlspecialchars($myinfo['银行卡号'] ?: ''); ?>" style="display: none;" placeholder="请输入银行卡号">
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding: 8px; font-weight: bold;">开户行：</td>
                                            <td style="padding: 8px;">
                                                <span class="myinfo-display"><?php echo htmlspecialchars($myinfo['开户行'] ?: ''); ?></span>
                                                <input type="text" name="bank_name" class="myinfo-edit form-control" value="<?php echo htmlspecialchars($myinfo['开户行'] ?: ''); ?>" style="display: none;" placeholder="请输入开户行">
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding: 8px; font-weight: bold;">社保账号：</td>
                                            <td style="padding: 8px;">
                                                <span class="myinfo-display"><?php echo htmlspecialchars($myinfo['社保账号'] ?: ''); ?></span>
                                                <input type="text" name="social_security" class="myinfo-edit form-control" value="<?php echo htmlspecialchars($myinfo['社保账号'] ?: ''); ?>" style="display: none;" placeholder="请输入社保账号">
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding: 8px; font-weight: bold;">公积金账号：</td>
                                            <td style="padding: 8px;">
                                                <span class="myinfo-display"><?php echo htmlspecialchars($myinfo['公积金账号'] ?: ''); ?></span>
                                                <input type="text" name="housing_fund" class="myinfo-edit form-control" value="<?php echo htmlspecialchars($myinfo['公积金账号'] ?: ''); ?>" style="display: none;" placeholder="请输入公积金账号">
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </form>
                        <?php
                        sqlsrv_free_stmt($myinfo_stmt);
                    } else {
                        echo "<div style='padding: 20px; text-align: center; color: #e74c3c;'>未找到个人信息</div>";
                    }
                    ?>
                </div>
            </div>
            
            <!-- 我的考勤 -->
            <div id="myattendance" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-calendar-check"></i> 我的考勤</h2>
                    <p>查看个人考勤记录</p>
                </div>
                <div class="section-content">
                    <div class="search-box">
                        <input type="text" id="searchMyAttendance" placeholder="搜索考勤记录..." onkeyup="filterTable('myAttendanceTable', this.value)">
                    </div>
                    <div class="table-container">
                        <table id="myAttendanceTable">
                            <thead>
                                <tr>
                                    <th>打卡日期</th>
                                    <th>上班时间</th>
                                    <th>上班状态</th>
                                    <th>下班时间</th>
                                    <th>下班状态</th>
                                    <th>工作时长（小时）</th>
                                    <th>加班时长（小时）</th>
                                    <th>备注</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $myattendance_sql = "SELECT * FROM [dbo].[考勤记录表] WHERE [员工id] = ? ORDER BY [打卡日期] DESC";
                                $myattendance_stmt = sqlsrv_query($conn, $myattendance_sql, array($employee_id));
                                if ($myattendance_stmt) {
                                    while ($row = sqlsrv_fetch_array($myattendance_stmt, SQLSRV_FETCH_ASSOC)) {
                                        $punchDate = $row['打卡日期'] ? $row['打卡日期']->format('Y-m-d') : '';
                                        $workStart = $row['上班时间'] ? $row['上班时间']->format('Y-m-d H:i') : '';
                                        $workEnd = $row['下班时间'] ? $row['下班时间']->format('Y-m-d H:i') : '';
                                        
                                        echo "
                                        <tr>
                                            <td>{$punchDate}</td>
                                            <td>{$workStart}</td>
                                            <td>{$row['上班状态']}</td>
                                            <td>{$workEnd}</td>
                                            <td>{$row['下班状态']}</td>
                                            <td>{$row['工作时长']}</td>
                                            <td>{$row['加班时长']}</td>
                                            <td>" . htmlspecialchars($row['考勤备注']) . "</td>
                                        </tr>";
                                    }
                                    sqlsrv_free_stmt($myattendance_stmt);
                                } else {
                                    echo "<tr><td colspan='8' style='text-align: center; color: red;'>查询考勤记录失败: " . print_r(sqlsrv_errors(), true) . "</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- 我的薪资 -->
            <div id="mysalary" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-money-bill-wave"></i> 我的薪资</h2>
                    <p>查看个人薪资记录</p>
                </div>
                <div class="section-content">
                    <div class="search-box">
                        <input type="text" id="searchMySalary" placeholder="搜索薪资记录..." onkeyup="filterTable('mySalaryTable', this.value)">
                    </div>
                    <div class="table-container">
                        <table id="mySalaryTable">
                            <thead>
                                <tr>
                                    <th>发薪月份</th>
                                    <th>基本工资</th>
                                    <th>岗位津贴</th>
                                    <th>绩效奖金</th>
                                    <th>加班工资</th>
                                    <th>考勤扣款</th>
                                    <th>社保扣款</th>
                                    <th>个税扣款</th>
                                    <th>应发工资</th>
                                    <th>实发工资</th>
                                    <th>发放状态</th>
                                    <th>发放日期</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                if ($employee_id) {
                                    $mysalary_sql = "SELECT * FROM [dbo].[薪资记录表] WHERE [员工id] = ? ORDER BY [发薪月份] DESC";
                                    $mysalary_stmt = sqlsrv_query($conn, $mysalary_sql, array($employee_id));
                                    if ($mysalary_stmt) {
                                        $hasRecords = false;
                                        while ($row = sqlsrv_fetch_array($mysalary_stmt, SQLSRV_FETCH_ASSOC)) {
                                            $hasRecords = true;
                                            $salaryMonth = $row['发薪月份'] ? $row['发薪月份']->format('Y-m') : '';
                                            $payDate = $row['发放日期'] ? $row['发放日期']->format('Y-m-d') : '';
                                            
                                            // 格式化金额，保留两位小数
                                            $basicSalary = $row['基本工资'] ? number_format($row['基本工资'], 2) : '0.00';
                                            $positionAllowance = $row['岗位津贴'] ? number_format($row['岗位津贴'], 2) : '0.00';
                                            $performanceBonus = $row['绩效奖金'] ? number_format($row['绩效奖金'], 2) : '0.00';
                                            $overtimePay = $row['加班工资'] ? number_format($row['加班工资'], 2) : '0.00';
                                            $attendanceDeduction = $row['考勤扣款'] ? number_format($row['考勤扣款'], 2) : '0.00';
                                            $socialDeduction = $row['社保扣款'] ? number_format($row['社保扣款'], 2) : '0.00';
                                            $taxDeduction = $row['个税扣款'] ? number_format($row['个税扣款'], 2) : '0.00';
                                            $grossSalary = $row['应发工资'] ? number_format($row['应发工资'], 2) : '0.00';
                                            $netSalary = $row['实发工资'] ? number_format($row['实发工资'], 2) : '0.00';
                                            
                                            echo "
                                            <tr>
                                                <td>{$salaryMonth}</td>
                                                <td style='text-align: right;'>{$basicSalary}</td>
                                                <td style='text-align: right;'>{$positionAllowance}</td>
                                                <td style='text-align: right;'>{$performanceBonus}</td>
                                                <td style='text-align: right;'>{$overtimePay}</td>
                                                <td style='text-align: right; color: #e74c3c;'>{$attendanceDeduction}</td>
                                                <td style='text-align: right; color: #e74c3c;'>{$socialDeduction}</td>
                                                <td style='text-align: right; color: #e74c3c;'>{$taxDeduction}</td>
                                                <td style='text-align: right; font-weight: bold;'>{$grossSalary}</td>
                                                <td style='text-align: right; font-weight: bold; color: #27ae60;'>{$netSalary}</td>
                                                <td>{$row['发放状态']}</td>
                                                <td>{$payDate}</td>
                                            </tr>";
                                        }
                                        if (!$hasRecords) {
                                            echo "<tr><td colspan='12' style='text-align: center; padding: 30px; color: #7f8c8d;'>暂无薪资记录</td></tr>";
                                        }
                                        sqlsrv_free_stmt($mysalary_stmt);
                                    } else {
                                        echo "<tr><td colspan='12' style='text-align: center; color: red;'>查询薪资记录失败: " . print_r(sqlsrv_errors(), true) . "</td></tr>";
                                    }
                                } else {
                                    echo "<tr><td colspan='12' style='text-align: center; color: red;'>无法获取员工信息</td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- 我的请假（普通用户） -->
            <div id="myleave" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-calendar-times"></i> 我的请假</h2>
                    <p>申请请假和查看请假记录</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-primary" onclick="showLeaveForm()">
                            <i class="fas fa-plus"></i> 申请请假
                        </button>
                        <button class="btn btn-secondary" onclick="loadMyLeaveList()">
                            <i class="fas fa-sync"></i> 刷新列表
                        </button>
                    </div>
                    
                    <!-- 请假申请表单 -->
                    <div id="leaveFormContainer" style="display: none; margin-bottom: 20px; padding: 20px; background: #f8f9fa; border-radius: 8px;">
                        <h3 style="margin-bottom: 15px;">请假申请</h3>
                        <form id="leaveForm" onsubmit="submitLeaveApplication(event)">
                            <div class="form-row">
                                <div class="form-group">
                                    <label>请假类型 <span style="color: red;">*</span></label>
                                    <select class="form-control" name="leave_type" required>
                                        <option value="">请选择</option>
                                        <option value="事假">事假</option>
                                        <option value="病假">病假</option>
                                        <option value="年假">年假</option>
                                        <option value="调休">调休</option>
                                        <option value="婚假">婚假</option>
                                        <option value="产假">产假</option>
                                        <option value="陪产假">陪产假</option>
                                        <option value="丧假">丧假</option>
                                        <option value="其他">其他</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>请假天数 <span style="color: red;">*</span></label>
                                    <input type="number" class="form-control" name="leave_days" step="0.5" min="0.5" required onchange="calculateLeaveDays()">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label>开始日期 <span style="color: red;">*</span></label>
                                    <input type="date" class="form-control" name="start_date" required onchange="calculateLeaveDays()">
                                </div>
                                <div class="form-group">
                                    <label>结束日期 <span style="color: red;">*</span></label>
                                    <input type="date" class="form-control" name="end_date" required onchange="calculateLeaveDays()">
                                </div>
                            </div>
                            <div class="form-group">
                                <label>请假原因</label>
                                <textarea class="form-control" name="leave_reason" rows="3" placeholder="请填写请假原因..."></textarea>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary">提交申请</button>
                                <button type="button" class="btn btn-secondary" onclick="hideLeaveForm()">取消</button>
                            </div>
                        </form>
                    </div>
                    
                    <div class="search-box">
                        <input type="text" id="searchMyLeave" placeholder="搜索请假记录..." onkeyup="filterTable('myLeaveTable', this.value)">
                    </div>
                    <div class="table-container">
                        <table id="myLeaveTable">
                            <thead>
                                <tr>
                                    <th>请假类型</th>
                                    <th>开始日期</th>
                                    <th>结束日期</th>
                                    <th>请假天数</th>
                                    <th>请假原因</th>
                                    <th>申请时间</th>
                                    <th>审批状态</th>
                                    <th>审批意见</th>
                                    <th>是否调休</th>
                                    <th>调休日期</th>
                                </tr>
                            </thead>
                            <tbody id="myLeaveTableBody">
                                <tr>
                                    <td colspan="10" style="text-align: center; padding: 30px; color: #7f8c8d;">正在加载...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($is_admin): ?>
            <!-- 请假管理（管理员） -->
            <div id="leave" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-calendar-times"></i> 请假管理</h2>
                    <p>审批请假申请和管理调休</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-secondary" onclick="loadLeaveList()">
                            <i class="fas fa-sync"></i> 刷新列表
                        </button>
                    </div>
                    <div class="search-box">
                        <input type="text" id="searchLeave" placeholder="搜索请假记录..." onkeyup="filterTable('leaveTable', this.value)">
                    </div>
                    <div class="table-container">
                        <table id="leaveTable">
                            <thead>
                                <tr>
                                    <th>员工编号</th>
                                    <th>员工姓名</th>
                                    <th>请假类型</th>
                                    <th>开始日期</th>
                                    <th>结束日期</th>
                                    <th>请假天数</th>
                                    <th>请假原因</th>
                                    <th>申请时间</th>
                                    <th>审批状态</th>
                                    <th>审批人</th>
                                    <th>审批时间</th>
                                    <th>审批意见</th>
                                    <th>是否调休</th>
                                    <th>调休日期</th>
                                    <th>操作</th>
                                </tr>
                            </thead>
                            <tbody id="leaveTableBody">
                                <tr>
                                    <td colspan="15" style="text-align: center; padding: 30px; color: #7f8c8d;">正在加载...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($is_admin): ?>
            <!-- 通知中心（管理员） -->
            <div id="notifications" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-bell"></i> 通知中心</h2>
                    <p>管理系统提醒和通知</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-success" onclick="showCreateNotificationModal()">
                            <i class="fas fa-plus-circle"></i> 创建通知
                        </button>
                        <button class="btn btn-primary" onclick="generateBirthdayReminders()">
                            <i class="fas fa-birthday-cake"></i> 生成生日提醒
                        </button>
                        <button class="btn btn-primary" onclick="generateProbationReminders()">
                            <i class="fas fa-user-check"></i> 生成转正提醒
                        </button>
                        <button class="btn btn-secondary" onclick="loadNotifications()">
                            <i class="fas fa-sync"></i> 刷新列表
                        </button>
                    </div>
                    <div class="search-box">
                        <input type="text" id="searchNotifications" placeholder="搜索通知..." onkeyup="filterTable('notificationsTable', this.value)">
                    </div>
                    <div class="table-container">
                        <table id="notificationsTable">
                            <thead>
                                <tr>
                                    <th>员工编号</th>
                                    <th>员工姓名</th>
                                    <th>提醒类型</th>
                                    <th>提醒内容</th>
                                    <th>提醒时间</th>
                                    <th>状态</th>
                                    <th>创建时间</th>
                                    <th>操作</th>
                                </tr>
                            </thead>
                            <tbody id="notificationsTableBody">
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 30px; color: #7f8c8d;">正在加载...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- 创建通知模态框（管理员） -->
            <div id="createNotificationModal" class="modal" style="display: none;">
                <div class="modal-content" style="max-width: 600px;">
                    <div class="modal-header">
                        <h3><i class="fas fa-bell"></i> 创建通知</h3>
                        <span class="close" onclick="closeCreateNotificationModal()">&times;</span>
                    </div>
                    <div class="modal-body">
                        <form id="createNotificationForm">
                            <div class="form-group">
                                <label for="notificationType">提醒类型 <span style="color: red;">*</span></label>
                                <select id="notificationType" class="form-control" required>
                                    <option value="系统通知">系统通知</option>
                                    <option value="生日提醒">生日提醒</option>
                                    <option value="转正提醒">转正提醒</option>
                                    <option value="考勤提醒">考勤提醒</option>
                                    <option value="薪资提醒">薪资提醒</option>
                                    <option value="会议通知">会议通知</option>
                                    <option value="培训通知">培训通知</option>
                                    <option value="其他">其他</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="notificationContent">提醒内容 <span style="color: red;">*</span></label>
                                <textarea id="notificationContent" class="form-control" rows="4" placeholder="请输入通知内容..." required></textarea>
                            </div>
                            <div class="form-group">
                                <label for="remindTime">提醒时间</label>
                                <input type="datetime-local" id="remindTime" class="form-control">
                                <small style="color: #666;">留空则使用当前时间</small>
                            </div>
                            <div class="form-group">
                                <label for="relatedLink">相关链接（可选）</label>
                                <input type="text" id="relatedLink" class="form-control" placeholder="例如: #employees">
                                <small style="color: #666;">可以是页面锚点或URL</small>
                            </div>
                            <div class="form-group">
                                <label>选择接收员工 <span style="color: red;">*</span></label>
                                <div style="margin-bottom: 10px;">
                                    <button type="button" class="btn btn-sm btn-secondary" onclick="selectAllEmployees()">全选</button>
                                    <button type="button" class="btn btn-sm btn-secondary" onclick="deselectAllEmployees()">全不选</button>
                                    <button type="button" class="btn btn-sm btn-secondary" onclick="loadEmployeesList()">刷新员工列表</button>
                                </div>
                                <div id="employeesListContainer" style="max-height: 300px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; border-radius: 5px;">
                                    <div style="text-align: center; padding: 20px; color: #7f8c8d;">正在加载员工列表...</div>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="closeCreateNotificationModal()">取消</button>
                        <button type="button" class="btn btn-primary" onclick="submitCreateNotification()">创建通知</button>
                    </div>
                </div>
            </div>
            
            <!-- 数据统计（管理员） -->
            <div id="statistics" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-chart-bar"></i> 数据统计</h2>
                    <p>查看各类数据统计和分析</p>
                </div>
                <div class="section-content">
                    <div class="stats-tabs" style="margin-bottom: 20px;">
                        <button class="tab-btn active" onclick="showStatsTab('attendance')">考勤统计</button>
                        <button class="tab-btn" onclick="showStatsTab('salary')">薪资统计</button>
                        <button class="tab-btn" onclick="showStatsTab('workyears')">工龄统计</button>
                        <button class="tab-btn" onclick="showStatsTab('birthday')">生日提醒</button>
                        <button class="tab-btn" onclick="showStatsTab('probation')">转正提醒</button>
                    </div>
                    
                    <!-- 考勤统计 -->
                    <div id="stats-attendance" class="stats-tab-content active">
                        <div class="action-buttons">
                            <button class="btn btn-secondary" onclick="loadAttendanceStatistics()">
                                <i class="fas fa-sync"></i> 刷新数据
                            </button>
                            <button class="btn btn-success" onclick="exportAttendanceStats()">
                                <i class="fas fa-download"></i> 导出数据
                            </button>
                        </div>
                        <div class="table-container">
                            <table id="attendanceStatsTable">
                                <thead>
                                    <tr>
                                        <th>员工编号</th>
                                        <th>员工姓名</th>
                                        <th>部门</th>
                                        <th>职位</th>
                                        <th>总打卡天数</th>
                                        <th>正常出勤</th>
                                        <th>迟到次数</th>
                                        <th>早退次数</th>
                                        <th>缺勤天数</th>
                                        <th>总工作时长</th>
                                        <th>总加班时长</th>
                                        <th>平均工作时长</th>
                                    </tr>
                                </thead>
                                <tbody id="attendanceStatsTableBody">
                                    <tr>
                                        <td colspan="12" style="text-align: center; padding: 30px; color: #7f8c8d;">正在加载...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- 薪资统计 -->
                    <div id="stats-salary" class="stats-tab-content" style="display: none;">
                        <div class="action-buttons">
                            <button class="btn btn-secondary" onclick="loadSalaryStatistics()">
                                <i class="fas fa-sync"></i> 刷新数据
                            </button>
                            <button class="btn btn-success" onclick="exportSalaryStats()">
                                <i class="fas fa-download"></i> 导出数据
                            </button>
                        </div>
                        <div class="table-container">
                            <table id="salaryStatsTable">
                                <thead>
                                    <tr>
                                        <th>员工编号</th>
                                        <th>员工姓名</th>
                                        <th>部门</th>
                                        <th>职位</th>
                                        <th>发薪次数</th>
                                        <th>平均基本工资</th>
                                        <th>平均岗位津贴</th>
                                        <th>平均绩效奖金</th>
                                        <th>平均应发工资</th>
                                        <th>平均实发工资</th>
                                        <th>累计应发工资</th>
                                        <th>累计实发工资</th>
                                    </tr>
                                </thead>
                                <tbody id="salaryStatsTableBody">
                                    <tr>
                                        <td colspan="12" style="text-align: center; padding: 30px; color: #7f8c8d;">正在加载...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- 工龄统计 -->
                    <div id="stats-workyears" class="stats-tab-content" style="display: none;">
                        <div class="action-buttons">
                            <button class="btn btn-secondary" onclick="loadWorkYearsStats()">
                                <i class="fas fa-sync"></i> 刷新数据
                            </button>
                            <button class="btn btn-success" onclick="exportWorkYearsStats()">
                                <i class="fas fa-download"></i> 导出数据
                            </button>
                        </div>
                        <div class="table-container">
                            <table id="workYearsStatsTable">
                                <thead>
                                    <tr>
                                        <th>员工编号</th>
                                        <th>员工姓名</th>
                                        <th>部门</th>
                                        <th>职位</th>
                                        <th>入职日期</th>
                                        <th>工龄（年）</th>
                                        <th>工龄（月）</th>
                                        <th>工龄（天）</th>
                                        <th>工龄段</th>
                                    </tr>
                                </thead>
                                <tbody id="workYearsStatsTableBody">
                                    <tr>
                                        <td colspan="9" style="text-align: center; padding: 30px; color: #7f8c8d;">正在加载...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- 生日提醒 -->
                    <div id="stats-birthday" class="stats-tab-content" style="display: none;">
                        <div class="action-buttons">
                            <button class="btn btn-secondary" onclick="loadBirthdayReminders()">
                                <i class="fas fa-sync"></i> 刷新数据
                            </button>
                        </div>
                        <div class="table-container">
                            <table id="birthdayRemindersTable">
                                <thead>
                                    <tr>
                                        <th>员工编号</th>
                                        <th>员工姓名</th>
                                        <th>部门</th>
                                        <th>出生日期</th>
                                        <th>年龄</th>
                                        <th>下次生日日期</th>
                                        <th>距离天数</th>
                                        <th>提醒级别</th>
                                    </tr>
                                </thead>
                                <tbody id="birthdayRemindersTableBody">
                                    <tr>
                                        <td colspan="8" style="text-align: center; padding: 30px; color: #7f8c8d;">正在加载...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- 转正提醒 -->
                    <div id="stats-probation" class="stats-tab-content" style="display: none;">
                        <div class="action-buttons">
                            <button class="btn btn-secondary" onclick="loadProbationReminders()">
                                <i class="fas fa-sync"></i> 刷新数据
                            </button>
                        </div>
                        <div class="table-container">
                            <table id="probationRemindersTable">
                                <thead>
                                    <tr>
                                        <th>员工编号</th>
                                        <th>员工姓名</th>
                                        <th>部门</th>
                                        <th>职位</th>
                                        <th>入职日期</th>
                                        <th>入职天数</th>
                                        <th>距离转正天数</th>
                                        <th>提醒级别</th>
                                    </tr>
                                </thead>
                                <tbody id="probationRemindersTableBody">
                                    <tr>
                                        <td colspan="8" style="text-align: center; padding: 30px; color: #7f8c8d;">正在加载...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <!-- 我的通知（普通用户） -->
            <div id="mynotifications" class="content-section">
                <div class="section-header">
                    <h2><i class="fas fa-bell"></i> 我的通知</h2>
                    <p>查看我的系统通知和提醒</p>
                </div>
                <div class="section-content">
                    <div class="action-buttons">
                        <button class="btn btn-primary" onclick="markAllNotificationsRead()">
                            <i class="fas fa-check-double"></i> 全部标记为已读
                        </button>
                        <button class="btn btn-secondary" onclick="loadMyNotifications()">
                            <i class="fas fa-sync"></i> 刷新列表
                        </button>
                    </div>
                    <div class="table-container">
                        <table id="myNotificationsTable">
                            <thead>
                                <tr>
                                    <th>提醒类型</th>
                                    <th>提醒内容</th>
                                    <th>提醒时间</th>
                                    <th>状态</th>
                                    <th>创建时间</th>
                                    <th>操作</th>
                                </tr>
                            </thead>
                            <tbody id="myNotificationsTableBody">
                                <tr>
                                    <td colspan="6" style="text-align: center; padding: 30px; color: #7f8c8d;">正在加载...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // 显示指定部分，隐藏其他部分
        function showSection(sectionId) {
            // 隐藏所有内容部分
            var sections = document.getElementsByClassName('content-section');
            for (var i = 0; i < sections.length; i++) {
                sections[i].classList.remove('active');
            }
            
            // 显示选中的部分
            document.getElementById(sectionId).classList.add('active');
            
            // 更新导航菜单活动状态
            var navLinks = document.getElementsByClassName('nav-link');
            for (var i = 0; i < navLinks.length; i++) {
                navLinks[i].classList.remove('active');
            }
            
            // 找到对应的导航链接并设置为活动状态
            var activeNav = document.querySelector(`.nav-link[onclick="showSection('${sectionId}')"]`);
            if (activeNav) {
                activeNav.classList.add('active');
            }
            
            // 如果是请假相关页面，自动加载数据
            if (sectionId === 'myleave') {
                setTimeout(function() {
                    loadMyLeaveList();
                }, 100);
            } else if (sectionId === 'leave') {
                setTimeout(function() {
                    loadLeaveList();
                }, 100);
            } else if (sectionId === 'notifications') {
                setTimeout(function() {
                    loadNotifications();
                }, 100);
            } else if (sectionId === 'mynotifications') {
                setTimeout(function() {
                    loadMyNotifications();
                }, 100);
            } else if (sectionId === 'statistics') {
                setTimeout(function() {
                    showStatsTab('attendance');
                    loadAttendanceStatistics();
                }, 100);
            }
        }
        
        function filterTable(tableId, searchText) {
            var table = document.getElementById(tableId);
            var rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
            
            for (var i = 0; i < rows.length; i++) {
                var rowText = rows[i].textContent || rows[i].innerText;
                if (rowText.toLowerCase().indexOf(searchText.toLowerCase()) > -1) {
                    rows[i].style.display = '';
                } else {
                    rows[i].style.display = 'none';
                }
            }
        }
        
        function logout() {
            if (confirm('确定要退出登录吗？')) {
                window.location.href = '../login.html';
            }
        }

        // 考勤管理功能
        function importAttendance() {
            alert('导入考勤数据功能开发中...');
        }

        function generateAttendanceReport() {
            alert('生成考勤报表功能开发中...');
        }

        // 排班管理功能
        function generateScheduleReport() {
            const startDate = prompt('请输入开始日期 (YYYY-MM-DD):', new Date().toISOString().split('T')[0]);
            if (!startDate) return;
            
            const endDate = prompt('请输入结束日期 (YYYY-MM-DD):', new Date().toISOString().split('T')[0]);
            if (!endDate) return;
            
            if (startDate > endDate) {
                alert('开始日期不能晚于结束日期！');
                return;
            }
            
            // 这里可以添加实际的报表生成逻辑
            alert('排班报表生成功能开发中...\n日期范围: ' + startDate + ' 至 ' + endDate);
        }

        // 薪资管理功能
        function calculateSalary() {
            showSalaryModal();
        }
        
        // 显示薪资计算模态框
        function showSalaryModal() {
            var modal = document.getElementById('salaryModal');
            if (!modal) {
                createSalaryModal();
                modal = document.getElementById('salaryModal');
            }
            modal.style.display = 'block';
        }
        
        // 创建薪资计算模态框
        function createSalaryModal() {
            var employees = <?php echo json_encode($employees_list, JSON_UNESCAPED_UNICODE); ?>;
            var optionsHtml = '<option value="">请选择员工</option>';
            employees.forEach(function(emp) {
                optionsHtml += '<option value="' + emp.idyg + '">' + emp.员工编号 + ' - ' + emp.名字 + '</option>';
            });
            
            var modal = document.createElement('div');
            modal.id = 'salaryModal';
            modal.className = 'modal';
            modal.innerHTML = `
                <div class="modal-content" style="max-width: 600px;">
                    <span class="close" onclick="closeModal('salaryModal')">&times;</span>
                    <h2>计算员工月度薪资</h2>
                    <form id="salaryForm" onsubmit="submitSalary(event)">
                        <div class="form-group">
                            <label>选择员工 *</label>
                            <select name="employee_id" required>
                                ${optionsHtml}
                            </select>
                        </div>
                        <div class="form-group">
                            <label>发薪月份 *</label>
                            <input type="date" name="salary_month" value="<?php echo date('Y-m-01'); ?>" required>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>基本工资</label>
                                <input type="number" step="0.01" name="basic_salary" value="0" required>
                            </div>
                            <div class="form-group">
                                <label>岗位津贴</label>
                                <input type="number" step="0.01" name="position_allowance" value="0">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>绩效奖金</label>
                                <input type="number" step="0.01" name="performance_bonus" value="0">
                            </div>
                            <div class="form-group">
                                <label>加班工资</label>
                                <input type="number" step="0.01" name="overtime_pay" value="0">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>考勤扣款</label>
                                <input type="number" step="0.01" name="attendance_deduction" value="0">
                            </div>
                            <div class="form-group">
                                <label>社保扣款</label>
                                <input type="number" step="0.01" name="social_security_deduction" value="0">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>个税扣款</label>
                            <input type="number" step="0.01" name="tax_deduction" value="0">
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">计算并保存</button>
                            <button type="button" class="btn btn-secondary" onclick="closeModal('salaryModal')">取消</button>
                        </div>
                    </form>
                </div>
            `;
            document.body.appendChild(modal);
        }
        
        // 提交薪资计算
        function submitSalary(event) {
            event.preventDefault();
            var form = event.target;
            var formData = new FormData(form);
            formData.append('action', 'calculate_salary');
            
            var submitBtn = form.querySelector('button[type="submit"]');
            submitBtn.disabled = true;
            submitBtn.textContent = '计算中...';
            
            fetch('main.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('薪资计算成功！\n' + data.data['结果'] + '\n实发工资：' + data.data['实发工资'] + ' 元');
                    closeModal('salaryModal');
                    location.reload();
                } else {
                    alert('计算失败：' + data.message);
                }
            })
            .catch(error => {
                alert('错误：' + error.message);
            })
            .finally(() => {
                submitBtn.disabled = false;
                submitBtn.textContent = '计算并保存';
            });
        }
        
        // 生成月度薪资报表
        function generateMonthlyReport() {
            var year = prompt('请输入年份（如：2025）', new Date().getFullYear());
            if (year) {
                var month = prompt('请输入月份（1-12）', new Date().getMonth() + 1);
                if (month) {
                    showLoading('正在生成报表...');
                    var formData = new FormData();
                    formData.append('action', 'generate_salary_report');
                    formData.append('year', year);
                    formData.append('month', month);
                    
                    fetch('main.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        hideLoading();
                        if (data.success && data.data.length > 0) {
                            showReportModal('月度薪资报表', data.data, year, month);
                        } else {
                            alert('该月份暂无薪资数据');
                        }
                    })
                    .catch(error => {
                        hideLoading();
                        alert('错误：' + error.message);
                    });
                }
            }
        }
        
        // 批量生成考勤记录
        function batchGenerateAttendance() {
            var startDate = prompt('请输入开始日期（格式：YYYY-MM-DD）', new Date().toISOString().split('T')[0]);
            if (startDate) {
                var endDate = prompt('请输入结束日期（格式：YYYY-MM-DD）', new Date().toISOString().split('T')[0]);
                if (endDate) {
                    if (confirm('确定要为所有在职员工生成 ' + startDate + ' 至 ' + endDate + ' 的考勤记录吗？')) {
                        showLoading('正在生成考勤记录...');
                        var formData = new FormData();
                        formData.append('action', 'generate_attendance');
                        formData.append('start_date', startDate);
                        formData.append('end_date', endDate);
                        
                        fetch('main.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            hideLoading();
                            if (data.success) {
                                alert('成功生成 ' + data.data['生成记录数'] + ' 条考勤记录！');
                                location.reload();
                            } else {
                                alert('生成失败：' + data.message);
                            }
                        })
                        .catch(error => {
                            hideLoading();
                            alert('错误：' + error.message);
                        });
                    }
                }
            }
        }
        
        // 显示报表模态框
        function showReportModal(title, data, year, month) {
            var modal = document.getElementById('reportModal');
            if (!modal) {
                modal = document.createElement('div');
                modal.id = 'reportModal';
                modal.className = 'modal';
                document.body.appendChild(modal);
            }
            
            var tableHtml = `
                <div class="modal-content" style="max-width: 90%; max-height: 90vh; overflow: auto;">
                    <span class="close" onclick="closeModal('reportModal')">&times;</span>
                    <h2>${title} - ${year}年${month}月</h2>
                    <table style="width: 100%; border-collapse: collapse; margin-top: 20px;">
                        <thead>
                            <tr style="background: #f8f9fa;">
                                <th style="padding: 10px; border: 1px solid #ddd;">员工编号</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">姓名</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">部门</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">职位</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">基本工资</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">岗位津贴</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">绩效奖金</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">加班工资</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">应发工资</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">实发工资</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">发放状态</th>
                            </tr>
                        </thead>
                        <tbody>
            `;
            
            var total = 0;
            data.forEach(function(row) {
                var salaryMonth = row['发薪月份'] ? new Date(row['发薪月份']).toLocaleDateString() : '';
                var payDate = row['发放日期'] ? new Date(row['发放日期']).toLocaleDateString() : '';
                total += parseFloat(row['实发工资'] || 0);
                
                tableHtml += `
                    <tr>
                        <td style="padding: 8px; border: 1px solid #ddd;">${row['员工编号'] || ''}</td>
                        <td style="padding: 8px; border: 1px solid #ddd;">${row['名字'] || ''}</td>
                        <td style="padding: 8px; border: 1px solid #ddd;">${row['部门名称'] || ''}</td>
                        <td style="padding: 8px; border: 1px solid #ddd;">${row['职位名称'] || ''}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right;">${parseFloat(row['基本工资'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right;">${parseFloat(row['岗位津贴'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right;">${parseFloat(row['绩效奖金'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right;">${parseFloat(row['加班工资'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right; font-weight: bold;">${parseFloat(row['应发工资'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right; font-weight: bold; color: #28a745;">${parseFloat(row['实发工资'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd;">${row['发放状态'] || ''}</td>
                    </tr>
                `;
            });
            
            tableHtml += `
                        </tbody>
                        <tfoot>
                            <tr style="background: #f8f9fa; font-weight: bold;">
                                <td colspan="9" style="padding: 10px; border: 1px solid #ddd; text-align: right;">合计：</td>
                                <td style="padding: 10px; border: 1px solid #ddd; text-align: right; color: #28a745;">${total.toFixed(2)}</td>
                                <td style="padding: 10px; border: 1px solid #ddd;"></td>
                            </tr>
                        </tfoot>
                    </table>
                    <div style="margin-top: 20px; text-align: center;">
                        <button class="btn btn-primary" onclick="exportReport()">导出Excel</button>
                        <button class="btn btn-secondary" onclick="closeModal('reportModal')">关闭</button>
                    </div>
                </div>
            `;
            
            modal.innerHTML = tableHtml;
            modal.style.display = 'block';
        }
        
        // 关闭模态框
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // 显示加载提示
        function showLoading(message) {
            var loading = document.getElementById('loading');
            if (!loading) {
                loading = document.createElement('div');
                loading.id = 'loading';
                loading.className = 'loading-overlay';
                document.body.appendChild(loading);
            }
            loading.innerHTML = `
                <div class="loading-content">
                    <div class="loading-spinner"></div>
                    <p>${message || '处理中...'}</p>
                </div>
            `;
            loading.style.display = 'flex';
        }
        
        // 隐藏加载提示
        function hideLoading() {
            var loading = document.getElementById('loading');
            if (loading) {
                loading.style.display = 'none';
            }
        }
        
        // 显示部门薪资统计
        function showDepartmentSalaryStats() {
            var year = prompt('请输入年份（如：2025）', new Date().getFullYear());
            if (year) {
                var month = prompt('请输入月份（1-12）', new Date().getMonth() + 1);
                if (month) {
                    showLoading('正在查询部门薪资统计...');
                    var formData = new FormData();
                    formData.append('action', 'get_department_salary_stats');
                    formData.append('year', year);
                    formData.append('month', month);
                    
                    fetch('main.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        hideLoading();
                        if (data.success && data.data.length > 0) {
                            showDeptStatsModal('部门薪资统计', data.data, year, month);
                        } else {
                            alert('该月份暂无部门薪资数据');
                        }
                    })
                    .catch(error => {
                        hideLoading();
                        alert('错误：' + error.message);
                    });
                }
            }
        }
        
        // 显示部门统计模态框
        function showDeptStatsModal(title, data, year, month) {
            var modal = document.getElementById('deptStatsModal');
            if (!modal) {
                modal = document.createElement('div');
                modal.id = 'deptStatsModal';
                modal.className = 'modal';
                document.body.appendChild(modal);
            }
            
            var tableHtml = `
                <div class="modal-content" style="max-width: 90%; max-height: 90vh; overflow: auto;">
                    <span class="close" onclick="closeModal('deptStatsModal')">&times;</span>
                    <h2>${title} - ${year}年${month}月</h2>
                    <table style="width: 100%; border-collapse: collapse; margin-top: 20px;">
                        <thead>
                            <tr style="background: #f8f9fa;">
                                <th style="padding: 10px; border: 1px solid #ddd;">部门名称</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">员工人数</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">基本工资总额</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">岗位津贴总额</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">绩效奖金总额</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">应发工资总额</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">实发工资总额</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">平均实发工资</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">最高工资</th>
                                <th style="padding: 10px; border: 1px solid #ddd;">最低工资</th>
                            </tr>
                        </thead>
                        <tbody>
            `;
            
            var grandTotal = 0;
            data.forEach(function(row) {
                grandTotal += parseFloat(row['实发工资总额'] || 0);
                
                tableHtml += `
                    <tr>
                        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">${row['部门名称'] || ''}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: center;">${row['员工人数'] || 0}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right;">${parseFloat(row['基本工资总额'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right;">${parseFloat(row['岗位津贴总额'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right;">${parseFloat(row['绩效奖金总额'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right; font-weight: bold;">${parseFloat(row['应发工资总额'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right; font-weight: bold; color: #28a745;">${parseFloat(row['实发工资总额'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right;">${parseFloat(row['平均实发工资'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right; color: #28a745;">${parseFloat(row['最高工资'] || 0).toFixed(2)}</td>
                        <td style="padding: 8px; border: 1px solid #ddd; text-align: right; color: #dc3545;">${parseFloat(row['最低工资'] || 0).toFixed(2)}</td>
                    </tr>
                `;
            });
            
            tableHtml += `
                        </tbody>
                        <tfoot>
                            <tr style="background: #f8f9fa; font-weight: bold;">
                                <td style="padding: 10px; border: 1px solid #ddd; text-align: right;" colspan="6">总计：</td>
                                <td style="padding: 10px; border: 1px solid #ddd; text-align: right; color: #28a745; font-size: 18px;">${grandTotal.toFixed(2)}</td>
                                <td colspan="3" style="padding: 10px; border: 1px solid #ddd;"></td>
                            </tr>
                        </tfoot>
                    </table>
                    <div style="margin-top: 20px; text-align: center;">
                        <button class="btn btn-secondary" onclick="closeModal('deptStatsModal')">关闭</button>
                    </div>
                </div>
            `;
            
            modal.innerHTML = tableHtml;
            modal.style.display = 'block';
        }
        
        // 导出报表
        function exportReport() {
            alert('导出功能开发中...');
        }
        
        // 点击模态框外部关闭
        window.onclick = function(event) {
            var modals = document.getElementsByClassName('modal');
            for (var i = 0; i < modals.length; i++) {
                if (event.target == modals[i]) {
                    modals[i].style.display = 'none';
                }
            }
        }

        function generatePayslip() {
            alert('生成工资条功能开发中...');
        }

        // 员工管理功能
        function importEmployees() {
            alert('批量导入员工功能开发中...');
        }

        function exportEmployees() {
            alert('导出员工数据功能开发中...');
        }
        
        // 我的信息编辑功能
        var originalMyInfoData = {}; // 保存原始数据用于取消编辑
        
        function toggleEditMyInfo() {
            var displays = document.querySelectorAll('.myinfo-display');
            var edits = document.querySelectorAll('.myinfo-edit');
            var editBtn = document.getElementById('editMyInfoBtn');
            var saveBtn = document.getElementById('saveMyInfoBtn');
            var cancelBtn = document.getElementById('cancelMyInfoBtn');
            
            // 保存原始数据
            edits.forEach(function(input) {
                originalMyInfoData[input.name] = input.value;
            });
            
            // 切换显示/编辑模式
            displays.forEach(function(span) {
                span.style.display = 'none';
            });
            edits.forEach(function(input) {
                input.style.display = 'block';
            });
            
            // 切换按钮显示
            editBtn.style.display = 'none';
            saveBtn.style.display = 'inline-block';
            cancelBtn.style.display = 'inline-block';
        }
        
        function cancelEditMyInfo() {
            var displays = document.querySelectorAll('.myinfo-display');
            var edits = document.querySelectorAll('.myinfo-edit');
            var editBtn = document.getElementById('editMyInfoBtn');
            var saveBtn = document.getElementById('saveMyInfoBtn');
            var cancelBtn = document.getElementById('cancelMyInfoBtn');
            
            // 恢复原始数据
            edits.forEach(function(input) {
                if (originalMyInfoData[input.name] !== undefined) {
                    input.value = originalMyInfoData[input.name];
                }
            });
            
            // 切换显示/编辑模式
            displays.forEach(function(span) {
                span.style.display = 'inline';
            });
            edits.forEach(function(input) {
                input.style.display = 'none';
            });
            
            // 切换按钮显示
            editBtn.style.display = 'inline-block';
            saveBtn.style.display = 'none';
            cancelBtn.style.display = 'none';
        }
        
        function saveMyInfo() {
            var form = document.getElementById('myInfoForm');
            var formData = new FormData(form);
            formData.append('action', 'update_my_info');
            
            // 显示加载提示
            showLoading('正在保存信息...');
            
            fetch('main.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    alert('信息更新成功！');
                    // 更新显示值
                    var edits = document.querySelectorAll('.myinfo-edit');
                    edits.forEach(function(input) {
                        var display = input.previousElementSibling;
                        if (display && display.classList.contains('myinfo-display')) {
                            display.textContent = input.value || '';
                        }
                    });
                    // 退出编辑模式
                    cancelEditMyInfo();
                    // 刷新页面以显示最新数据
                    location.reload();
                } else {
                    alert('更新失败：' + data.message);
                }
            })
            .catch(error => {
                hideLoading();
                alert('保存失败：' + error.message);
            });
        }
        
        // ========== 请假功能 ==========
        
        // 显示请假申请表单
        function showLeaveForm() {
            document.getElementById('leaveFormContainer').style.display = 'block';
            document.getElementById('leaveForm').reset();
        }
        
        // 隐藏请假申请表单
        function hideLeaveForm() {
            document.getElementById('leaveFormContainer').style.display = 'none';
        }
        
        // 计算请假天数
        function calculateLeaveDays() {
            var startDate = document.querySelector('input[name="start_date"]').value;
            var endDate = document.querySelector('input[name="end_date"]').value;
            var daysInput = document.querySelector('input[name="leave_days"]');
            
            if (startDate && endDate) {
                var start = new Date(startDate);
                var end = new Date(endDate);
                if (end >= start) {
                    var diffTime = Math.abs(end - start);
                    var diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
                    daysInput.value = diffDays;
                }
            }
        }
        
        // 提交请假申请
        function submitLeaveApplication(event) {
            event.preventDefault();
            
            var formData = new FormData(event.target);
            formData.append('action', 'apply_leave');
            
            showLoading();
            
            fetch('main.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    alert('请假申请提交成功！');
                    hideLeaveForm();
                    loadMyLeaveList();
                } else {
                    alert('提交失败：' + data.message);
                }
            })
            .catch(error => {
                hideLoading();
                alert('提交失败：' + error.message);
            });
        }
        
        // 加载我的请假列表（普通用户）
        function loadMyLeaveList() {
            var formData = new FormData();
            formData.append('action', 'get_leave_list');
            
            fetch('main.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                var tbody = document.getElementById('myLeaveTableBody');
                if (data.success && data.data) {
                    if (data.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="10" style="text-align: center; padding: 30px; color: #7f8c8d;">暂无请假记录</td></tr>';
                    } else {
                        var html = '';
                        data.data.forEach(function(item) {
                            var statusClass = '';
                            var statusText = item['审批状态'] || '待审批';
                            if (statusText === '已批准') {
                                statusClass = 'color: #27ae60; font-weight: bold;';
                            } else if (statusText === '已拒绝') {
                                statusClass = 'color: #e74c3c; font-weight: bold;';
                            } else if (statusText === '待审批') {
                                statusClass = 'color: #f39c12; font-weight: bold;';
                            }
                            
                            html += '<tr>';
                            html += '<td>' + (item['请假类型'] || '') + '</td>';
                            html += '<td>' + (item['开始日期'] || '') + '</td>';
                            html += '<td>' + (item['结束日期'] || '') + '</td>';
                            html += '<td>' + (item['请假天数'] || '0') + '</td>';
                            html += '<td>' + (item['请假原因'] || '') + '</td>';
                            html += '<td>' + (item['申请时间'] || '') + '</td>';
                            html += '<td style="' + statusClass + '">' + statusText + '</td>';
                            html += '<td>' + (item['审批意见'] || '') + '</td>';
                            html += '<td>' + (item['是否调休'] ? '是' : '否') + '</td>';
                            html += '<td>' + (item['调休日期'] || '') + '</td>';
                            html += '</tr>';
                        });
                        tbody.innerHTML = html;
                    }
                } else {
                    tbody.innerHTML = '<tr><td colspan="10" style="text-align: center; padding: 30px; color: #e74c3c;">加载失败：' + (data.message || '未知错误') + '</td></tr>';
                }
            })
            .catch(error => {
                document.getElementById('myLeaveTableBody').innerHTML = '<tr><td colspan="10" style="text-align: center; padding: 30px; color: #e74c3c;">加载失败：' + error.message + '</td></tr>';
            });
        }
        
        // 加载请假列表（管理员）
        function loadLeaveList() {
            var formData = new FormData();
            formData.append('action', 'get_leave_list');
            
            fetch('main.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                var tbody = document.getElementById('leaveTableBody');
                if (data.success && data.data) {
                    if (data.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="15" style="text-align: center; padding: 30px; color: #7f8c8d;">暂无请假记录</td></tr>';
                    } else {
                        var html = '';
                        data.data.forEach(function(item) {
                            var statusClass = '';
                            var statusText = item['审批状态'] || '待审批';
                            if (statusText === '已批准') {
                                statusClass = 'color: #27ae60; font-weight: bold;';
                            } else if (statusText === '已拒绝') {
                                statusClass = 'color: #e74c3c; font-weight: bold;';
                            } else if (statusText === '待审批') {
                                statusClass = 'color: #f39c12; font-weight: bold;';
                            }
                            
                            var actionHtml = '';
                            if (statusText === '待审批') {
                                actionHtml = '<button class="btn btn-success" onclick="approveLeave(' + item['idqj'] + ', \'已批准\')" style="margin-right: 5px;">批准</button>' +
                                           '<button class="btn btn-danger" onclick="approveLeave(' + item['idqj'] + ', \'已拒绝\')">拒绝</button>';
                            } else {
                                actionHtml = '<button class="btn btn-info" onclick="showCompensatoryModal(' + item['idqj'] + ', ' + (item['是否调休'] ? 1 : 0) + ', \'' + (item['调休日期'] || '') + '\')">设置调休</button>';
                            }
                            
                            html += '<tr>';
                            html += '<td>' + (item['员工编号'] || '') + '</td>';
                            html += '<td>' + (item['名字'] || '') + '</td>';
                            html += '<td>' + (item['请假类型'] || '') + '</td>';
                            html += '<td>' + (item['开始日期'] || '') + '</td>';
                            html += '<td>' + (item['结束日期'] || '') + '</td>';
                            html += '<td>' + (item['请假天数'] || '0') + '</td>';
                            html += '<td>' + (item['请假原因'] || '') + '</td>';
                            html += '<td>' + (item['申请时间'] || '') + '</td>';
                            html += '<td style="' + statusClass + '">' + statusText + '</td>';
                            html += '<td>' + (item['审批人账号'] || '') + '</td>';
                            html += '<td>' + (item['审批时间'] || '') + '</td>';
                            html += '<td>' + (item['审批意见'] || '') + '</td>';
                            html += '<td>' + (item['是否调休'] ? '是' : '否') + '</td>';
                            html += '<td>' + (item['调休日期'] || '') + '</td>';
                            html += '<td>' + actionHtml + '</td>';
                            html += '</tr>';
                        });
                        tbody.innerHTML = html;
                    }
                } else {
                    tbody.innerHTML = '<tr><td colspan="15" style="text-align: center; padding: 30px; color: #e74c3c;">加载失败：' + (data.message || '未知错误') + '</td></tr>';
                }
            })
            .catch(error => {
                document.getElementById('leaveTableBody').innerHTML = '<tr><td colspan="15" style="text-align: center; padding: 30px; color: #e74c3c;">加载失败：' + error.message + '</td></tr>';
            });
        }
        
        // 批准/拒绝请假
        function approveLeave(leaveId, status) {
            var comment = prompt('请输入审批意见（可选）：');
            if (comment === null) return; // 用户取消
            
            var formData = new FormData();
            formData.append('action', 'approve_leave');
            formData.append('leave_id', leaveId);
            formData.append('approval_status', status);
            formData.append('approval_comment', comment || '');
            
            showLoading();
            
            fetch('main.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    alert(data.message);
                    loadLeaveList();
                } else {
                    alert('操作失败：' + data.message);
                }
            })
            .catch(error => {
                hideLoading();
                alert('操作失败：' + error.message);
            });
        }
        
        // 显示调休设置模态框
        function showCompensatoryModal(leaveId, isCompensatory, compensatoryDate) {
            var isComp = confirm('是否设置为调休？\n点击"确定"设置为调休，点击"取消"取消调休');
            var date = '';
            if (isComp) {
                date = prompt('请输入调休日期（格式：YYYY-MM-DD）：', compensatoryDate || '');
                if (date === null) return; // 用户取消
            }
            
            var formData = new FormData();
            formData.append('action', 'set_compensatory_leave');
            formData.append('leave_id', leaveId);
            formData.append('is_compensatory', isComp ? 1 : 0);
            formData.append('compensatory_date', date || '');
            
            showLoading();
            
            fetch('main.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                hideLoading();
                if (data.success) {
                    alert(data.message);
                    loadLeaveList();
                } else {
                    alert('操作失败：' + data.message);
                }
            })
            .catch(error => {
                hideLoading();
                alert('操作失败：' + error.message);
            });
        }
        
        // 页面加载时自动加载请假列表
        document.addEventListener('DOMContentLoaded', function() {
            // 如果当前显示的是请假相关页面，自动加载数据
            setTimeout(function() {
                var activeSection = document.querySelector('.content-section.active');
                if (activeSection) {
                    if (activeSection.id === 'myleave') {
                        loadMyLeaveList();
                    } else if (activeSection.id === 'leave') {
                        loadLeaveList();
                    }
                }
            }, 100);
        });
        
        // 初始化图表
        document.addEventListener('DOMContentLoaded', function() {
            <?php if ($is_admin): ?>
            // 1. 员工状态分布饼图
            var employeeStatusCtx = document.getElementById('employeeStatusChart');
            if (employeeStatusCtx) {
                var employeeStatusData = <?php echo json_encode($employee_status_data, JSON_UNESCAPED_UNICODE); ?>;
                new Chart(employeeStatusCtx, {
                    type: 'pie',
                    data: {
                        labels: Object.keys(employeeStatusData),
                        datasets: [{
                            data: Object.values(employeeStatusData),
                            backgroundColor: [
                                '#3498db',
                                '#2ecc71',
                                '#e74c3c',
                                '#f39c12',
                                '#9b59b6',
                                '#1abc9c'
                            ]
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            }
                        }
                    }
                });
            }
            
            // 2. 部门员工分布柱状图
            var deptEmployeeCtx = document.getElementById('deptEmployeeChart');
            if (deptEmployeeCtx) {
                var deptEmployeeData = <?php echo json_encode($dept_employee_data, JSON_UNESCAPED_UNICODE); ?>;
                new Chart(deptEmployeeCtx, {
                    type: 'bar',
                    data: {
                        labels: deptEmployeeData.labels,
                        datasets: [{
                            label: '员工人数',
                            data: deptEmployeeData.data,
                            backgroundColor: '#3498db',
                            borderColor: '#2980b9',
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        scales: {
                            y: {
                                beginAtZero: true
                            }
                        },
                        plugins: {
                            legend: {
                                display: false
                            }
                        }
                    }
                });
            }
            
            // 3. 考勤记录趋势折线图
            var attendanceTrendCtx = document.getElementById('attendanceTrendChart');
            if (attendanceTrendCtx) {
                var attendanceTrendData = <?php echo json_encode($attendance_monthly_data, JSON_UNESCAPED_UNICODE); ?>;
                new Chart(attendanceTrendCtx, {
                    type: 'line',
                    data: {
                        labels: attendanceTrendData.labels,
                        datasets: [{
                            label: '考勤记录数',
                            data: attendanceTrendData.data,
                            borderColor: '#27ae60',
                            backgroundColor: 'rgba(39, 174, 96, 0.1)',
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        scales: {
                            y: {
                                beginAtZero: true
                            }
                        }
                    }
                });
            }
            
            // 4. 薪资发放趋势折线图（双Y轴）
            var salaryTrendCtx = document.getElementById('salaryTrendChart');
            if (salaryTrendCtx) {
                var salaryTrendData = <?php echo json_encode($salary_monthly_data, JSON_UNESCAPED_UNICODE); ?>;
                new Chart(salaryTrendCtx, {
                    type: 'line',
                    data: {
                        labels: salaryTrendData.labels,
                        datasets: [
                            {
                                label: '薪资记录数',
                                data: salaryTrendData.count,
                                borderColor: '#e67e22',
                                backgroundColor: 'rgba(230, 126, 34, 0.1)',
                                borderWidth: 2,
                                yAxisID: 'y',
                                tension: 0.4
                            },
                            {
                                label: '薪资总额（元）',
                                data: salaryTrendData.total,
                                borderColor: '#3498db',
                                backgroundColor: 'rgba(52, 152, 219, 0.1)',
                                borderWidth: 2,
                                yAxisID: 'y1',
                                tension: 0.4
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        interaction: {
                            mode: 'index',
                            intersect: false,
                        },
                        scales: {
                            y: {
                                type: 'linear',
                                display: true,
                                position: 'left',
                                beginAtZero: true,
                                title: {
                                    display: true,
                                    text: '记录数'
                                }
                            },
                            y1: {
                                type: 'linear',
                                display: true,
                                position: 'right',
                                beginAtZero: true,
                                title: {
                                    display: true,
                                    text: '薪资总额（元）'
                                },
                                grid: {
                                    drawOnChartArea: false
                                }
                            }
                        }
                    }
                });
        }
            <?php else: ?>
            // 普通用户：个人考勤趋势图
            var myAttendanceTrendCtx = document.getElementById('myAttendanceTrendChart');
            if (myAttendanceTrendCtx) {
                var myAttendanceTrendData = <?php echo json_encode($attendance_monthly_data, JSON_UNESCAPED_UNICODE); ?>;
                new Chart(myAttendanceTrendCtx, {
                    type: 'line',
                    data: {
                        labels: myAttendanceTrendData.labels,
                        datasets: [{
                            label: '考勤记录数',
                            data: myAttendanceTrendData.data,
                            borderColor: '#3498db',
                            backgroundColor: 'rgba(52, 152, 219, 0.1)',
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        scales: {
                            y: {
                                beginAtZero: true
                            }
                        }
                    }
                });
            }
            <?php endif; ?>
        });
        
        // ============================================
        // 通知中心功能
        // ============================================
        
        // 加载通知列表（管理员）
        function loadNotifications() {
            fetch('main.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_notifications'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    var tbody = document.getElementById('notificationsTableBody');
                    if (data.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 30px; color: #7f8c8d;">暂无通知</td></tr>';
                    } else {
                        tbody.innerHTML = data.data.map(item => {
                            var readStatus = item['是否已读'] ? '<span style="color: #95a5a6;">已读</span>' : '<span style="color: #e74c3c; font-weight: bold;">未读</span>';
                            var remindTime = item['提醒时间'] ? new Date(item['提醒时间']).toLocaleString('zh-CN') : '-';
                            var createTime = item['创建时间'] ? new Date(item['创建时间']).toLocaleString('zh-CN') : '-';
                            return `
                                <tr>
                                    <td>${item['员工编号'] || '-'}</td>
                                    <td>${item['名字'] || '-'}</td>
                                    <td>${item['提醒类型'] || '-'}</td>
                                    <td>${item['提醒内容'] || '-'}</td>
                                    <td>${remindTime}</td>
                                    <td>${readStatus}</td>
                                    <td>${createTime}</td>
                                    <td>
                                        ${!item['是否已读'] ? `<button class="btn btn-sm btn-primary" onclick="markNotificationRead(${item['idtx']})">标记已读</button>` : ''}
                                    </td>
                                </tr>
                            `;
                        }).join('');
                    }
                }
            });
        }
        
        // 加载我的通知（普通用户）
        function loadMyNotifications() {
            var employeeId = <?php echo $employee_id ? $employee_id : 'null'; ?>;
            if (!employeeId) return;
            
            fetch('main.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_notifications&employee_id=' + employeeId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    var tbody = document.getElementById('myNotificationsTableBody');
                    var unreadCount = 0;
                    if (data.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; padding: 30px; color: #7f8c8d;">暂无通知</td></tr>';
                    } else {
                        tbody.innerHTML = data.data.map(item => {
                            if (!item['是否已读']) unreadCount++;
                            var readStatus = item['是否已读'] ? '<span style="color: #95a5a6;">已读</span>' : '<span style="color: #e74c3c; font-weight: bold;">未读</span>';
                            var remindTime = item['提醒时间'] ? new Date(item['提醒时间']).toLocaleString('zh-CN') : '-';
                            var createTime = item['创建时间'] ? new Date(item['创建时间']).toLocaleString('zh-CN') : '-';
                            return `
                                <tr>
                                    <td>${item['提醒类型'] || '-'}</td>
                                    <td>${item['提醒内容'] || '-'}</td>
                                    <td>${remindTime}</td>
                                    <td>${readStatus}</td>
                                    <td>${createTime}</td>
                                    <td>
                                        ${!item['是否已读'] ? `<button class="btn btn-sm btn-primary" onclick="markNotificationRead(${item['idtx']})">标记已读</button>` : ''}
                                    </td>
                                </tr>
                            `;
                        }).join('');
                    }
                    // 更新通知徽章
                    var badge = document.getElementById('myNotificationBadge');
                    if (badge) {
                        if (unreadCount > 0) {
                            badge.textContent = unreadCount;
                            badge.style.display = 'inline-block';
                        } else {
                            badge.style.display = 'none';
                        }
                    }
                }
            });
        }
        
        // 标记通知为已读
        function markNotificationRead(notificationId) {
            fetch('main.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=mark_notification_read&notification_id=' + notificationId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    loadNotifications();
                    loadMyNotifications();
                } else {
                    alert('操作失败：' + data.message);
                }
            });
        }
        
        // 全部标记为已读
        function markAllNotificationsRead() {
            var employeeId = <?php echo $employee_id ? $employee_id : 'null'; ?>;
            if (!employeeId) return;
            
            if (confirm('确定要将所有通知标记为已读吗？')) {
                fetch('main.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'action=mark_notification_read&employee_id=' + employeeId
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('已将所有通知标记为已读');
                        loadMyNotifications();
                    } else {
                        alert('操作失败：' + data.message);
                    }
                });
            }
        }
        
        // 显示创建通知模态框
        function showCreateNotificationModal() {
            var modal = document.getElementById('createNotificationModal');
            modal.style.display = 'block';
            loadEmployeesList();
            
            // 点击模态框外部关闭
            window.onclick = function(event) {
                if (event.target == modal) {
                    closeCreateNotificationModal();
                }
            };
        }
        
        // 关闭创建通知模态框
        function closeCreateNotificationModal() {
            document.getElementById('createNotificationModal').style.display = 'none';
            document.getElementById('createNotificationForm').reset();
            document.getElementById('employeesListContainer').innerHTML = '<div style="text-align: center; padding: 20px; color: #7f8c8d;">正在加载员工列表...</div>';
        }
        
        // 加载员工列表
        function loadEmployeesList() {
            fetch('main.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_all_employees'
            })
            .then(response => response.json())
            .then(data => {
                var container = document.getElementById('employeesListContainer');
                if (data.success && data.data.length > 0) {
                    container.innerHTML = data.data.map(emp => {
                        return `
                            <div style="margin-bottom: 8px;">
                                <label style="display: flex; align-items: center; cursor: pointer;">
                                    <input type="checkbox" value="${emp['idyg']}" class="employee-checkbox" style="margin-right: 8px;">
                                    <span>${emp['员工编号']} - ${emp['名字']} ${emp['部门名称'] ? '(' + emp['部门名称'] + ')' : ''}</span>
                                </label>
                            </div>
                        `;
                    }).join('');
                } else {
                    container.innerHTML = '<div style="text-align: center; padding: 20px; color: #e74c3c;">加载员工列表失败</div>';
                }
            })
            .catch(error => {
                document.getElementById('employeesListContainer').innerHTML = '<div style="text-align: center; padding: 20px; color: #e74c3c;">加载失败：' + error + '</div>';
            });
        }
        
        // 全选员工
        function selectAllEmployees() {
            var checkboxes = document.querySelectorAll('.employee-checkbox');
            checkboxes.forEach(cb => cb.checked = true);
        }
        
        // 全不选员工
        function deselectAllEmployees() {
            var checkboxes = document.querySelectorAll('.employee-checkbox');
            checkboxes.forEach(cb => cb.checked = false);
        }
        
        // 提交创建通知
        function submitCreateNotification() {
            var notificationType = document.getElementById('notificationType').value;
            var notificationContent = document.getElementById('notificationContent').value.trim();
            var remindTime = document.getElementById('remindTime').value;
            var relatedLink = document.getElementById('relatedLink').value.trim();
            
            if (!notificationContent) {
                alert('请输入提醒内容');
                return;
            }
            
            // 获取选中的员工ID
            var selectedEmployees = [];
            var checkboxes = document.querySelectorAll('.employee-checkbox:checked');
            checkboxes.forEach(cb => {
                selectedEmployees.push(cb.value);
            });
            
            if (selectedEmployees.length === 0) {
                alert('请至少选择一个员工');
                return;
            }
            
            // 格式化提醒时间
            var remindTimeParam = '';
            if (remindTime) {
                // 将本地时间转换为服务器时间格式
                remindTimeParam = remindTime.replace('T', ' ');
            }
            
            // 发送请求
            var formData = new URLSearchParams();
            formData.append('action', 'create_custom_notification');
            formData.append('employee_ids', JSON.stringify(selectedEmployees));
            formData.append('notification_type', notificationType);
            formData.append('notification_content', notificationContent);
            if (remindTimeParam) {
                formData.append('remind_time', remindTimeParam);
            }
            if (relatedLink) {
                formData.append('related_link', relatedLink);
            }
            
            fetch('main.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: formData.toString()
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('成功创建 ' + data.success_count + ' 条通知！' + (data.error_count > 0 ? '\n失败 ' + data.error_count + ' 条' : ''));
                    closeCreateNotificationModal();
                    loadNotifications();
                } else {
                    alert('创建失败：' + data.message);
                }
            })
            .catch(error => {
                alert('创建失败：' + error);
            });
        }
        
        // 生成生日提醒
        function generateBirthdayReminders() {
            if (confirm('确定要生成生日提醒吗？')) {
                fetch('main.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'action=generate_birthday_reminders'
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('成功生成 ' + (data.data['生成提醒数'] || 0) + ' 条生日提醒');
                        loadNotifications();
                    } else {
                        alert('生成失败：' + data.message);
                    }
                });
            }
        }
        
        // 生成转正提醒
        function generateProbationReminders() {
            if (confirm('确定要生成转正提醒吗？')) {
                fetch('main.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'action=generate_probation_reminders'
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('成功生成 ' + (data.data['生成提醒数'] || 0) + ' 条转正提醒');
                        loadNotifications();
                    } else {
                        alert('生成失败：' + data.message);
                    }
                });
            }
        }
        
        // ============================================
        // 数据统计功能
        // ============================================
        
        // 切换统计标签
        function showStatsTab(tabName) {
            // 隐藏所有标签内容
            var tabs = document.querySelectorAll('.stats-tab-content');
            tabs.forEach(tab => tab.style.display = 'none');
            
            // 移除所有按钮活动状态
            var buttons = document.querySelectorAll('.tab-btn');
            buttons.forEach(btn => btn.classList.remove('active'));
            
            // 显示选中的标签内容
            document.getElementById('stats-' + tabName).style.display = 'block';
            
            // 设置按钮活动状态
            event.target.classList.add('active');
            
            // 加载对应数据
            switch(tabName) {
                case 'attendance':
                    loadAttendanceStatistics();
                    break;
                case 'salary':
                    loadSalaryStatistics();
                    break;
                case 'workyears':
                    loadWorkYearsStats();
                    break;
                case 'birthday':
                    loadBirthdayReminders();
                    break;
                case 'probation':
                    loadProbationReminders();
                    break;
            }
        }
        
        // 加载考勤统计
        function loadAttendanceStatistics() {
            fetch('main.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_attendance_statistics'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    var tbody = document.getElementById('attendanceStatsTableBody');
                    if (data.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="12" style="text-align: center; padding: 30px; color: #7f8c8d;">暂无数据</td></tr>';
                    } else {
                        tbody.innerHTML = data.data.map(item => `
                            <tr>
                                <td>${item['员工编号'] || '-'}</td>
                                <td>${item['名字'] || '-'}</td>
                                <td>${item['部门名称'] || '-'}</td>
                                <td>${item['职位名称'] || '-'}</td>
                                <td>${item['总打卡天数'] || 0}</td>
                                <td>${item['正常出勤天数'] || 0}</td>
                                <td>${item['迟到次数'] || 0}</td>
                                <td>${item['早退次数'] || 0}</td>
                                <td>${item['缺勤天数'] || 0}</td>
                                <td>${(item['总工作时长'] || 0).toFixed(2)}</td>
                                <td>${(item['总加班时长'] || 0).toFixed(2)}</td>
                                <td>${(item['平均工作时长'] || 0).toFixed(2)}</td>
                            </tr>
                        `).join('');
                    }
                }
            });
        }
        
        // 加载薪资统计
        function loadSalaryStatistics() {
            fetch('main.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_salary_statistics'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    var tbody = document.getElementById('salaryStatsTableBody');
                    if (data.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="12" style="text-align: center; padding: 30px; color: #7f8c8d;">暂无数据</td></tr>';
                    } else {
                        tbody.innerHTML = data.data.map(item => `
                            <tr>
                                <td>${item['员工编号'] || '-'}</td>
                                <td>${item['名字'] || '-'}</td>
                                <td>${item['部门名称'] || '-'}</td>
                                <td>${item['职位名称'] || '-'}</td>
                                <td>${item['发薪次数'] || 0}</td>
                                <td>${(item['平均基本工资'] || 0).toFixed(2)}</td>
                                <td>${(item['平均岗位津贴'] || 0).toFixed(2)}</td>
                                <td>${(item['平均绩效奖金'] || 0).toFixed(2)}</td>
                                <td>${(item['平均应发工资'] || 0).toFixed(2)}</td>
                                <td>${(item['平均实发工资'] || 0).toFixed(2)}</td>
                                <td>${(item['累计应发工资'] || 0).toFixed(2)}</td>
                                <td>${(item['累计实发工资'] || 0).toFixed(2)}</td>
                            </tr>
                        `).join('');
                    }
                }
            });
        }
        
        // 加载工龄统计
        function loadWorkYearsStats() {
            fetch('main.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_work_years_stats'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    var tbody = document.getElementById('workYearsStatsTableBody');
                    if (data.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="9" style="text-align: center; padding: 30px; color: #7f8c8d;">暂无数据</td></tr>';
                    } else {
                        tbody.innerHTML = data.data.map(item => {
                            var joinDate = item['入职日期'] ? new Date(item['入职日期']).toLocaleDateString('zh-CN') : '-';
                            return `
                                <tr>
                                    <td>${item['员工编号'] || '-'}</td>
                                    <td>${item['名字'] || '-'}</td>
                                    <td>${item['部门名称'] || '-'}</td>
                                    <td>${item['职位名称'] || '-'}</td>
                                    <td>${joinDate}</td>
                                    <td>${item['工龄年'] || 0}</td>
                                    <td>${item['工龄月'] || 0}</td>
                                    <td>${item['工龄天'] || 0}</td>
                                    <td>${item['工龄段'] || '-'}</td>
                                </tr>
                            `;
                        }).join('');
                    }
                }
            });
        }
        
        // 加载生日提醒
        function loadBirthdayReminders() {
            fetch('main.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_birthday_reminders'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    var tbody = document.getElementById('birthdayRemindersTableBody');
                    if (data.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 30px; color: #7f8c8d;">暂无数据</td></tr>';
                    } else {
                        tbody.innerHTML = data.data.map(item => {
                            var birthDate = item['出生日期'] ? new Date(item['出生日期']).toLocaleDateString('zh-CN') : '-';
                            var nextBirthday = item['下次生日日期'] ? new Date(item['下次生日日期']).toLocaleDateString('zh-CN') : '-';
                            return `
                                <tr>
                                    <td>${item['员工编号'] || '-'}</td>
                                    <td>${item['名字'] || '-'}</td>
                                    <td>${item['部门名称'] || '-'}</td>
                                    <td>${birthDate}</td>
                                    <td>${item['年龄'] || 0}</td>
                                    <td>${nextBirthday}</td>
                                    <td>${item['距离天数'] || 0}</td>
                                    <td>${item['提醒级别'] || '-'}</td>
                                </tr>
                            `;
                        }).join('');
                    }
                }
            });
        }
        
        // 加载转正提醒
        function loadProbationReminders() {
            fetch('main.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=get_probation_reminders'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    var tbody = document.getElementById('probationRemindersTableBody');
                    if (data.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 30px; color: #7f8c8d;">暂无数据</td></tr>';
                    } else {
                        tbody.innerHTML = data.data.map(item => {
                            var joinDate = item['入职日期'] ? new Date(item['入职日期']).toLocaleDateString('zh-CN') : '-';
                            return `
                                <tr>
                                    <td>${item['员工编号'] || '-'}</td>
                                    <td>${item['名字'] || '-'}</td>
                                    <td>${item['部门名称'] || '-'}</td>
                                    <td>${item['职位名称'] || '-'}</td>
                                    <td>${joinDate}</td>
                                    <td>${item['入职天数'] || 0}</td>
                                    <td>${item['距离转正天数'] || 0}</td>
                                    <td>${item['提醒级别'] || '-'}</td>
                                </tr>
                            `;
                        }).join('');
                    }
                }
            });
        }
        
        // 导出功能（占位函数）
        function exportAttendanceStats() {
            alert('导出功能开发中...');
        }
        
        function exportSalaryStats() {
            alert('导出功能开发中...');
        }
        
        function exportWorkYearsStats() {
            alert('导出功能开发中...');
        }
        
        // 页面加载时检查未读通知
        window.addEventListener('load', function() {
            <?php if (!$is_admin && $employee_id): ?>
            loadMyNotifications();
            <?php endif; ?>
        });
    </script>
</body>
</html>
<?php
// 关闭数据库连接
sqlsrv_close($conn);
ob_end_flush();
?>