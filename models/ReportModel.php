<?php
class ReportModel {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    /**
     * Получить финансовый отчет по косметологу
     */
    public function getFinancialReport($cosmetologistId, $startDate, $endDate) {
        // Используем существующую процедуру или создаем новую SQL-запрос
        try {
            $sql = "CALL sp_get_financial_report_cosmetologist(?, ?, ?)";
            return $this->db->fetchAll($sql, [$cosmetologistId, $startDate, $endDate]);
        } catch (Exception $e) {
            // Если процедура не существует, используем обычный запрос
            $sql = "SELECT 
                p_start_date AS start_date,
                p_end_date AS end_date,
                v_total_revenue AS total_revenue,
                v_service_count AS completed_services_count,
                v_total_procurements AS total_procurements_cost,
                v_net_profit AS net_profit,
                v_profitability_percent AS profitability_percent,
                CASE 
                    WHEN v_net_profit > 0 THEN 'Profit'
                    WHEN v_net_profit = 0 THEN 'Break-even'
                    ELSE 'Loss'
                END AS profit_status
            FROM (
                -- Рассчитываем общую выручку (доход) от выполненных услуг конкретного косметолога
                SELECT 
                    ? AS p_start_date,
                    ? AS p_end_date,
                    COALESCE(SUM(s.price), 0) AS v_total_revenue,
                    COALESCE(COUNT(b.id), 0) AS v_service_count,
                    0 AS v_total_procurements,
                    0 AS v_net_profit,
                    0 AS v_profitability_percent
                FROM Books b
                JOIN Services s ON b.service_id = s.id
                WHERE b.cosmetologist_id = ?
                  AND b.status = 'completed'
                  AND DATE(b.schedule) BETWEEN ? AND ?
            ) AS revenue,
            (
                -- Рассчитываем общие затраты на закупки материалов косметолога
                SELECT 
                    COALESCE(SUM(p.price), 0) AS procurement_cost
                FROM Procurements p
                JOIN Materials m ON p.material_id = m.id
                WHERE m.cosmetologist = ?
                  AND DATE(p.date) BETWEEN ? AND ?
            ) AS procurements";
            
            $params = [
                $startDate, $endDate,  // Для дат в SELECT
                $cosmetologistId, $startDate, $endDate,  // Для выручки
                $cosmetologistId, $startDate, $endDate   // Для закупок
            ];
            
            $result = $this->db->fetchAll($sql, $params);
            
            if (!empty($result)) {
                $report = $result[0];
                $netProfit = $report['total_revenue'] - $report['total_procurements_cost'];
                $profitability = $report['total_revenue'] > 0 ? 
                    round(($netProfit * 100.0) / $report['total_revenue'], 2) : 0;
                
                return [[
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'total_revenue' => $report['total_revenue'],
                    'completed_services_count' => $report['completed_services_count'],
                    'total_procurements_cost' => $report['total_procurements_cost'],
                    'net_profit' => $netProfit,
                    'profitability_percent' => $profitability,
                    'profit_status' => $netProfit > 0 ? 'Profit' : ($netProfit == 0 ? 'Break-even' : 'Loss')
                ]];
            }
            
            return [];
        }
    }
    
    /**
     * Получить прибыль по услугам за последний месяц (косметолог)
     */
    public function getLastMonthProfit($cosmetologistId) {
        $sql = "SELECT 
                s.id AS service_id,
                s.service AS service,
                COUNT(CASE WHEN b.status = 'completed' THEN 1 END) AS completed_count,
                COUNT(CASE WHEN b.status != 'completed' THEN 1 END) AS uncompleted_count,
                SUM(CASE WHEN b.status = 'completed' THEN s.price ELSE 0 END) AS total_revenue
            FROM books b
            JOIN services s ON b.service_id = s.id
            WHERE 
                b.cosmetologist_id = ?
                AND YEAR(b.schedule) = YEAR(CURDATE() - INTERVAL 1 MONTH)
                AND MONTH(b.schedule) = MONTH(CURDATE() - INTERVAL 1 MONTH)
            GROUP BY s.id, s.service
            ORDER BY SUM(CASE WHEN b.status = 'completed' THEN s.price ELSE 0 END) DESC";
        
        $result = $this->db->fetchAll($sql, [$cosmetologistId]);
        
        // Рассчитываем проценты
        $total = array_sum(array_column($result, 'total_revenue'));
        foreach ($result as &$item) {
            $item['revenue_percentage'] = $total > 0 ? round(($item['total_revenue'] * 100) / $total, 2) : 0;
        }
        
        return $result;
    }
    
    /**
     * Получить статистику материалов косметолога
     */
    public function getInventoryStatistics($cosmetologistId) {
        $sql = "SELECT 
                m.material AS material,
                CASE 
                    WHEN m.is_stock THEN 'В наличии'
                    ELSE 'Отсутствует'
                END AS is_stock,
                DATE_FORMAT(MAX(p.date), '%d.%m.%Y') AS last_procurement,
                CONCAT(
                    FORMAT(
                        COALESCE(
                            (SELECT p2.price 
                             FROM procurements p2 
                             WHERE p2.material_id = m.id 
                             ORDER BY p2.date DESC 
                             LIMIT 1),
                            0
                        ),
                        2
                    ),
                    ' BYN'
                ) AS last_price,
                CONCAT(FORMAT(COALESCE(AVG(p.price), 0), 2), ' BYN') AS average_price,
                CONCAT(FORMAT(COALESCE(MAX(p.price), 0), 2), ' BYN') AS max_price,
                COUNT(p.id) AS procurements_count
            FROM materials m
            LEFT JOIN procurements p ON m.id = p.material_id
            WHERE m.cosmetologist = ? OR m.is_mutable = TRUE
            GROUP BY m.id, m.material, m.is_stock
            ORDER BY m.is_stock DESC, MAX(p.date) DESC, m.material";
        
        return $this->db->fetchAll($sql, [$cosmetologistId]);
    }
    
    /**
     * Получить отсутствующие материалы косметолога
     */
    public function getOutOfStockMaterials($cosmetologistId) {
        $sql = "SELECT 
                m.id AS material_id,
                m.material AS material_name,
                m.is_stock AS in_stock,
                m.is_mutable AS is_mutable
            FROM materials m
            WHERE m.is_stock = FALSE 
              AND (m.cosmetologist = ? OR m.is_mutable = TRUE)
            ORDER BY m.is_mutable DESC, m.material";
        
        return $this->db->fetchAll($sql, [$cosmetologistId]);
    }
    
    /**
     * Получить завтрашние записи косметолога
     */
    public function getTomorrowBookings($cosmetologistId) {
        $sql = "SELECT 
                b.id AS booking_id,
                DATE(b.schedule) AS booking_date,
                TIME(b.schedule) AS booking_time,
                b.status AS booking_status,
                b.client_id,
                cl.fullname AS client_name,
                cl.phone AS client_phone,
                cl.communication AS client_preferred_contact,
                b.cosmetologist_id,
                CONCAT(co.first_name, ' ', co.last_name) AS cosmetologist_fullname,
                b.service_id,
                s.service AS service,
                s.description AS service_description
            FROM books b
            LEFT JOIN clients cl ON b.client_id = cl.id
            LEFT JOIN cosmetologist co ON b.cosmetologist_id = co.id
            LEFT JOIN services s ON b.service_id = s.id
            WHERE b.cosmetologist_id = ?
              AND DATE(b.schedule) = DATE(CURDATE() + INTERVAL 1 DAY)
              AND b.status = 'pending'
            ORDER BY booking_time";
        
        return $this->db->fetchAll($sql, [$cosmetologistId]);
    }
    
    /**
     * Получить записи косметолога на сегодня
     */
    public function getTodayBookings($cosmetologistId) {
        $sql = "SELECT 
                b.id AS booking_id,
                DATE(b.schedule) AS booking_date,
                TIME(b.schedule) AS booking_time,
                b.status AS booking_status,
                b.client_id,
                cl.fullname AS client_name,
                cl.phone AS client_phone,
                cl.communication AS client_preferred_contact,
                b.cosmetologist_id,
                CONCAT(co.first_name, ' ', co.last_name) AS cosmetologist_fullname,
                b.service_id,
                s.service AS service,
                s.description AS service_description
            FROM books b
            LEFT JOIN clients cl ON b.client_id = cl.id
            LEFT JOIN cosmetologist co ON b.cosmetologist_id = co.id
            LEFT JOIN services s ON b.service_id = s.id
            WHERE b.cosmetologist_id = ?
              AND DATE(b.schedule) = CURDATE()
            ORDER BY booking_time";
        
        return $this->db->fetchAll($sql, [$cosmetologistId]);
    }
    
    /**
     * Получить доступные временные слоты косметолога
     */
    public function getAvailableSlots($cosmetologistId) {
        $sql = "SELECT 
                s.id AS schedule_id,
                s.cosmetologist_id,
                CONCAT(c.first_name, ' ', c.last_name) AS cosmetologist_name,
                s.begin_time,
                s.end_time,
                TIMESTAMPDIFF(MINUTE, s.begin_time, s.end_time) AS slot_duration_minutes
            FROM schedule s
            JOIN cosmetologist c ON s.cosmetologist_id = c.id
            WHERE s.cosmetologist_id = ?
              AND s.active = TRUE 
              AND s.end_time > NOW()
            ORDER BY s.begin_time";
        
        return $this->db->fetchAll($sql, [$cosmetologistId]);
    }
    
    /**
     * Получить имя косметолога по ID
     */
    public function getCosmetologistName($cosmetologistId) {
        $sql = "SELECT CONCAT(first_name, ' ', last_name) as name 
                FROM Cosmetologist 
                WHERE id = ?";
        $result = $this->db->fetchOne($sql, [$cosmetologistId]);
        return $result ? $result['name'] : 'Косметолог #' . $cosmetologistId;
    }
    
    /**
     * Получить записи косметолога за период
     */
    public function getBookingsByPeriod($cosmetologistId, $startDate, $endDate) {
        $sql = "SELECT 
                b.id AS booking_id,
                DATE(b.schedule) AS booking_date,
                TIME(b.schedule) AS booking_time,
                b.status AS booking_status,
                cl.fullname AS client_name,
                s.service AS service,
                s.price AS service_price
            FROM books b
            LEFT JOIN clients cl ON b.client_id = cl.id
            LEFT JOIN services s ON b.service_id = s.id
            WHERE b.cosmetologist_id = ?
              AND DATE(b.schedule) BETWEEN ? AND ?
            ORDER BY b.schedule DESC";
        
        return $this->db->fetchAll($sql, [$cosmetologistId, $startDate, $endDate]);
    }
    
    /**
     * Получить закупки материалов косметолога за период
     */
    public function getProcurementsByPeriod($cosmetologistId, $startDate, $endDate) {
        $sql = "SELECT 
                p.id AS procurement_id,
                m.material AS material_name,
                p.price,
                DATE(p.date) AS procurement_date
            FROM procurements p
            JOIN materials m ON p.material_id = m.id
            WHERE (m.cosmetologist = ? OR m.is_mutable = TRUE)
              AND DATE(p.date) BETWEEN ? AND ?
            ORDER BY p.date DESC";
        
        return $this->db->fetchAll($sql, [$cosmetologistId, $startDate, $endDate]);
    }
}
?>