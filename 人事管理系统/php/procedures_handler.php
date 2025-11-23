<?php
/**
 * 存储过程调用处理类
 * 用于调用数据库中的存储过程
 */

class ProceduresHandler {
    private $conn;
    
    public function __construct($conn) {
        $this->conn = $conn;
    }
    
    /**
     * 计算员工月度薪资
     */
    public function calculateEmployeeSalary($employeeId, $salaryMonth, $basicSalary, $positionAllowance = 0, 
                                           $performanceBonus = 0, $overtimePay = 0, $attendanceDeduction = 0,
                                           $socialSecurityDeduction = 0, $taxDeduction = 0) {
        $sql = "EXEC [dbo].[sp_计算员工月度薪资] ?, ?, ?, ?, ?, ?, ?, ?, ?";
        $params = array(
            $employeeId,
            $salaryMonth,
            $basicSalary,
            $positionAllowance,
            $performanceBonus,
            $overtimePay,
            $attendanceDeduction,
            $socialSecurityDeduction,
            $taxDeduction
        );
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '计算失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $result = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $result);
    }
    
    /**
     * 批量生成考勤记录
     */
    public function generateAttendanceRecords($startDate, $endDate, $employeeId = null) {
        $sql = "EXEC [dbo].[sp_批量生成考勤记录] ?, ?, ?";
        $params = array($startDate, $endDate, $employeeId);
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '生成失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $result = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $result);
    }
    
    /**
     * 获取员工考勤统计
     */
    public function getEmployeeAttendanceStats($employeeId, $startDate, $endDate) {
        $sql = "EXEC [dbo].[sp_获取员工考勤统计] ?, ?, ?";
        $params = array($employeeId, $startDate, $endDate);
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $result = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $result);
    }
    
    /**
     * 员工离职处理
     */
    public function processEmployeeResignation($employeeId, $resignationDate, $reason = null, $operatorId = null) {
        $sql = "EXEC [dbo].[sp_员工离职处理] ?, ?, ?, ?";
        $params = array($employeeId, $resignationDate, $reason, $operatorId);
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '处理失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $result = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $result);
    }
    
    /**
     * 生成月度薪资报表
     */
    public function generateMonthlySalaryReport($year, $month) {
        $sql = "EXEC [dbo].[sp_生成月度薪资报表] ?, ?";
        $params = array($year, $month);
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '生成失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 使用视图查询员工详细信息
     */
    public function getEmployeeDetails($employeeId = null) {
        if ($employeeId) {
            $sql = "SELECT * FROM [dbo].[vw_员工详细信息] WHERE [idyg] = ?";
            $params = array($employeeId);
        } else {
            $sql = "SELECT TOP 100 * FROM [dbo].[vw_员工详细信息] ORDER BY [idyg] DESC";
            $params = null;
        }
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 使用视图查询合同到期提醒
     */
    public function getContractExpiryReminders() {
        $sql = "SELECT * FROM [dbo].[vw_合同到期提醒] ORDER BY [剩余天数] ASC";
        
        $stmt = sqlsrv_query($this->conn, $sql);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 使用视图查询部门人员统计
     */
    public function getDepartmentStats() {
        $sql = "SELECT * FROM [dbo].[vw_部门人员统计] ORDER BY [部门名称]";
        
        $stmt = sqlsrv_query($this->conn, $sql);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 获取员工生日提醒
     */
    public function getBirthdayReminders() {
        $sql = "SELECT * FROM [dbo].[vw_员工生日提醒] ORDER BY [距离天数] ASC";
        
        $stmt = sqlsrv_query($this->conn, $sql);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 获取员工转正提醒
     */
    public function getProbationReminders() {
        $sql = "SELECT * FROM [dbo].[vw_员工转正提醒] ORDER BY [距离转正天数] ASC";
        
        $stmt = sqlsrv_query($this->conn, $sql);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 获取考勤统计分析
     */
    public function getAttendanceStats($employeeId = null) {
        if ($employeeId) {
            $sql = "SELECT * FROM [dbo].[vw_考勤统计分析] WHERE [idyg] = ?";
            $params = array($employeeId);
        } else {
            $sql = "SELECT * FROM [dbo].[vw_考勤统计分析] ORDER BY [总打卡天数] DESC";
            $params = null;
        }
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 获取薪资统计分析
     */
    public function getSalaryStats($employeeId = null) {
        if ($employeeId) {
            $sql = "SELECT * FROM [dbo].[vw_薪资统计分析] WHERE [idyg] = ?";
            $params = array($employeeId);
        } else {
            $sql = "SELECT * FROM [dbo].[vw_薪资统计分析] ORDER BY [累计实发工资] DESC";
            $params = null;
        }
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 获取员工工龄统计
     */
    public function getWorkYearsStats() {
        $sql = "SELECT * FROM [dbo].[vw_员工工龄统计] ORDER BY [工龄天] DESC";
        
        $stmt = sqlsrv_query($this->conn, $sql);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 获取系统通知
     */
    public function getSystemNotifications($employeeId = null) {
        if ($employeeId) {
            $sql = "SELECT * FROM [dbo].[vw_系统通知中心] WHERE [员工id] = ? ORDER BY [创建时间] DESC";
            $params = array($employeeId);
        } else {
            $sql = "SELECT * FROM [dbo].[vw_系统通知中心] ORDER BY [创建时间] DESC";
            $params = null;
        }
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 自动生成生日提醒
     */
    public function generateBirthdayReminders() {
        $sql = "EXEC [dbo].[sp_自动生成生日提醒]";
        
        $stmt = sqlsrv_query($this->conn, $sql);
        if ($stmt === false) {
            return array('success' => false, 'message' => '生成失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $result = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $result);
    }
    
    /**
     * 自动生成转正提醒
     */
    public function generateProbationReminders() {
        $sql = "EXEC [dbo].[sp_自动生成转正提醒]";
        
        $stmt = sqlsrv_query($this->conn, $sql);
        if ($stmt === false) {
            return array('success' => false, 'message' => '生成失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $result = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $result);
    }
    
    /**
     * 获取部门考勤统计
     */
    public function getDepartmentAttendanceStats($departmentId = null, $startDate = null, $endDate = null) {
        $sql = "EXEC [dbo].[sp_获取部门考勤统计] ?, ?, ?";
        $params = array($departmentId, $startDate, $endDate);
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 获取部门薪资统计
     */
    public function getDepartmentSalaryStats($departmentId = null, $year = null, $month = null) {
        $sql = "EXEC [dbo].[sp_获取部门薪资统计] ?, ?, ?";
        $params = array($departmentId, $year, $month);
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
    
    /**
     * 标记通知为已读
     */
    public function markNotificationRead($notificationId = null, $employeeId = null) {
        $sql = "EXEC [dbo].[sp_标记通知已读] ?, ?";
        $params = array($notificationId, $employeeId);
        
        $stmt = sqlsrv_query($this->conn, $sql, $params);
        if ($stmt === false) {
            return array('success' => false, 'message' => '更新失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $result = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $result);
    }
    
    /**
     * 创建自定义通知
     */
    public function createCustomNotification($employeeIds, $notificationType, $notificationContent, $remindTime = null, $relatedLink = null) {
        if (empty($employeeIds) || !is_array($employeeIds)) {
            return array('success' => false, 'message' => '请至少选择一个员工');
        }
        
        if (empty($notificationType) || empty($notificationContent)) {
            return array('success' => false, 'message' => '提醒类型和提醒内容不能为空');
        }
        
        // 如果没有指定提醒时间，使用当前时间
        if ($remindTime === null) {
            $remindTime = date('Y-m-d H:i:s');
        }
        
        $successCount = 0;
        $errorCount = 0;
        $errors = array();
        
        foreach ($employeeIds as $employeeId) {
            $sql = "INSERT INTO [dbo].[系统提醒表] ([员工id], [提醒类型], [提醒内容], [提醒时间], [相关链接], [是否已读], [创建时间]) 
                    VALUES (?, ?, ?, ?, ?, 0, GETDATE())";
            
            $params = array(
                intval($employeeId),
                $notificationType,
                $notificationContent,
                $remindTime,
                $relatedLink
            );
            
            $stmt = sqlsrv_query($this->conn, $sql, $params);
            if ($stmt === false) {
                $errorCount++;
                $errors[] = '员工ID ' . $employeeId . ': ' . print_r(sqlsrv_errors(), true);
            } else {
                $successCount++;
                sqlsrv_free_stmt($stmt);
            }
        }
        
        return array(
            'success' => $successCount > 0,
            'message' => "成功创建 {$successCount} 条通知" . ($errorCount > 0 ? "，失败 {$errorCount} 条" : ""),
            'success_count' => $successCount,
            'error_count' => $errorCount,
            'errors' => $errors
        );
    }
    
    /**
     * 获取所有在职员工列表
     */
    public function getAllEmployees() {
        $sql = "SELECT yg.[idyg], yg.[员工编号], yg.[名字], bm.[部门名称] 
                FROM [dbo].[员工表] yg
                LEFT JOIN [dbo].[部门表] bm ON yg.[所属部门id] = bm.[idbm]
                WHERE yg.[员工状态] = '在职' 
                ORDER BY yg.[员工编号]";
        
        $stmt = sqlsrv_query($this->conn, $sql);
        if ($stmt === false) {
            return array('success' => false, 'message' => '查询失败: ' . print_r(sqlsrv_errors(), true));
        }
        
        $results = array();
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        sqlsrv_free_stmt($stmt);
        
        return array('success' => true, 'data' => $results);
    }
}

?>

