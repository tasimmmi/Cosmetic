<?php
require_once '../../config/constants.php';
require_once '../../autoload.php';
require_once '../../vendor/autoload.php';

use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$session = new Session();
if (!$session->isLoggedIn() || $session->getUserRole() !== 'cosmetologist') {
    header('Location: /login.php');
    exit;
}

$profileId = $session->getProfileId();
$db = Database::getInstance();

/**
 * Экспорт в PDF
 */
function exportToPDF($reportType, $financialReport, $lastMonthProfit, $inventoryStats, 
                    $outOfStock, $tomorrowBookings, $todayBookings, $servicesProfit,
                    $startDate, $endDate, $cosmetologistId, $cosmetologistName) {
    $dompdf = new Dompdf();
    $dompdf->set_option('isHtml5ParserEnabled', true);
    $dompdf->set_option('isRemoteEnabled', true);
    
    $html = generatePDFHtml($reportType, $financialReport, $lastMonthProfit, $inventoryStats, 
                           $outOfStock, $tomorrowBookings, $todayBookings, $servicesProfit,
                           $startDate, $endDate, $cosmetologistId, $cosmetologistName);
    
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    
    $filename = getExportFilename($reportType, 'pdf', $cosmetologistId);
    $dompdf->stream($filename, ['Attachment' => true]);
}

/**
 * Экспорт в Excel
 */
function exportToExcel($reportType, $financialReport, $lastMonthProfit, $inventoryStats, 
                      $outOfStock, $tomorrowBookings, $todayBookings, $servicesProfit,
                      $startDate, $endDate, $cosmetologistId, $cosmetologistName) {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    
    switch ($reportType) {
        case 'financial':
            generateFinancialExcel($sheet, $financialReport, $startDate, $endDate, $cosmetologistId, $cosmetologistName);
            break;
        case 'services':
            generateServicesExcel($sheet, $servicesProfit, $cosmetologistId, $cosmetologistName);
            break;
        case 'inventory':
            generateInventoryExcel($sheet, $inventoryStats, $outOfStock, $cosmetologistId, $cosmetologistName);
            break;
        case 'bookings':
            generateBookingsExcel($sheet, $tomorrowBookings, $todayBookings, $cosmetologistId, $cosmetologistName);
            break;
        case 'full':
            generateFullReportExcel($spreadsheet, $financialReport, $lastMonthProfit, $inventoryStats, 
                                   $outOfStock, $tomorrowBookings, $todayBookings, $servicesProfit,
                                   $startDate, $endDate, $cosmetologistId, $cosmetologistName);
            break;
    }
    
    $writer = new Xlsx($spreadsheet);
    
    $filename = getExportFilename($reportType, 'xlsx', $cosmetologistId);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    
    $writer->save('php://output');
}

/**
 * Генерация HTML для PDF
 */
function generatePDFHtml($reportType, $financialReport, $lastMonthProfit, $inventoryStats, 
                        $outOfStock, $tomorrowBookings, $todayBookings, $servicesProfit,
                        $startDate, $endDate, $cosmetologistId, $cosmetologistName) {
    
    $html = '<!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Отчет - ' . SITE_NAME . '</title>
        <style>
            body { font-family: DejaVu Sans, sans-serif; font-size: 12px; }
            h1 { color: #333; font-size: 20px; }
            h2 { color: #666; font-size: 16px; margin-top: 20px; }
            .header { text-align: center; margin-bottom: 30px; }
            .period { color: #888; font-size: 14px; }
            .cosmetologist-info { 
                background-color: #f8f9fa; 
                padding: 15px; 
                border-radius: 5px;
                margin-bottom: 20px;
                border-left: 4px solid #007bff;
            }
            table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
            th { background-color: #f5f5f5; padding: 8px; text-align: left; border: 1px solid #ddd; }
            td { padding: 8px; border: 1px solid #ddd; }
            .summary { background-color: #f8f9fa; padding: 15px; margin-bottom: 20px; border-left: 4px solid #007bff; }
            .profit { color: #28a745; }
            .loss { color: #dc3545; }
            .page-break { page-break-after: always; }
        </style>
    </head>
    <body>';
    
    $html .= '<div class="header">
        <h1>' . SITE_NAME . '</h1>
        <h2>Отчет косметолога</h2>
        <div class="cosmetologist-info">
            <p><strong>Косметолог:</strong> ' . htmlspecialchars($cosmetologistName) . '</p>
        </div>
        <p class="period">Период: ' . $startDate . ' - ' . $endDate . '</p>
        <p>Дата формирования: ' . date('d.m.Y H:i') . '</p>
    </div>';
    
    switch ($reportType) {
        case 'financial':
            $html .= generateFinancialPDF($financialReport, $startDate, $endDate, $cosmetologistName);
            break;
        case 'services':
            $html .= generateServicesPDF($servicesProfit, $cosmetologistName);
            break;
        case 'inventory':
            $html .= generateInventoryPDF($inventoryStats, $outOfStock, $cosmetologistName);
            break;
        case 'bookings':
            $html .= generateBookingsPDF($tomorrowBookings, $todayBookings, $cosmetologistName);
            break;
        case 'full':
            $html .= generateFullReportPDF($financialReport, $lastMonthProfit, $inventoryStats, 
                                          $outOfStock, $tomorrowBookings, $todayBookings, 
                                          $servicesProfit, $startDate, $endDate, $cosmetologistName);
            break;
    }
    
    $html .= '</body></html>';
    return $html;
}

/**
 * Генерация финансового отчета для PDF
 */
function generateFinancialPDF($financialReport, $startDate, $endDate, $cosmetologistName) {
    if (empty($financialReport)) {
        return '<p>Нет финансовых данных за выбранный период</p>';
    }
    
    $report = $financialReport[0];
    
    $html = '<h2>Финансовый отчет</h2>';
    $html .= '<div class="summary">
        <p><strong>Косметолог:</strong> ' . htmlspecialchars($cosmetologistName) . '</p>
        <p><strong>Период:</strong> ' . $startDate . ' - ' . $endDate . '</p>
        <p><strong>Выручка:</strong> ' . number_format($report['total_revenue'] ?? 0, 2) . ' BYN</p>
        <p><strong>Затраты:</strong> ' . number_format($report['total_procurements_cost'] ?? 0, 2) . ' BYN</p>
        <p><strong>Прибыль:</strong> <span>' . number_format($report['net_profit'] ?? 0, 2) . ' BYN</span></p>
        <p><strong>Рентабельность:</strong> ' . ($report['profitability_percent'] ?? 0) . '%</p>
    </div>';
    
    return $html;
}

/**
 * Генерация отчета по услугам для PDF
 */
function generateServicesPDF($servicesProfit, $cosmetologistName) {
    if (empty($servicesProfit)) {
        return '<p>Нет данных по услугам</p>';
    }
    
    $html = '<h2>Отчет по услугам</h2>';
    $html .= '<div class="summary">
        <p><strong>Косметолог:</strong> ' . htmlspecialchars($cosmetologistName) . '</p>
    </div>';
    
    $html .= '<table>
        <thead>
            <tr>
                <th>Услуга</th>
                <th>Выполнено</th>
                <th>Отменено</th>
                <th>Выручка</th>
                <th>Доля в выручке</th>
            </tr>
        </thead>
        <tbody>';
    
    $totalRevenue = 0;
    foreach ($servicesProfit as $service) {
        $revenue = floatval(str_replace([' BYN', ' '], '', $service['total_revenue']));
        $totalRevenue += $revenue;
    }
    
    foreach ($servicesProfit as $service) {
        $revenue = floatval(str_replace([' BYN', ' '], '', $service['total_revenue']));
        $percentage = $totalRevenue > 0 ? round(($revenue * 100) / $totalRevenue, 2) : 0;
        
        $html .= '<tr>
            <td>' . htmlspecialchars($service['service']) . '</td>
            <td>' . ($service['completed_count'] ?? 0) . '</td>
            <td>' . ($service['cancelled_count'] ?? 0) . '</td>
            <td>' . $service['total_revenue'] . '</td>
            <td>' . $percentage . '%</td>
        </tr>';
    }
    
    $html .= '</tbody></table>';
    
    $html .= '<div class="summary">
        <p><strong>Общая выручка:</strong> ' . number_format($totalRevenue, 2) . ' BYN</p>
        <p><strong>Всего услуг:</strong> ' . count($servicesProfit) . '</p>
    </div>';
    
    return $html;
}

/**
 * Генерация отчета по материалам для PDF
 */
function generateInventoryPDF($inventoryStats, $outOfStock, $cosmetologistName) {
    $html = '<h2>Статистика материалов</h2>';
    $html .= '<div class="summary">
        <p><strong>Косметолог:</strong> ' . htmlspecialchars($cosmetologistName) . '</p>
    </div>';
    
    if (!empty($inventoryStats)) {
        $html .= '<h3>Все материалы</h3>';
        $html .= '<table>
            <thead>
                <tr>
                    <th>Материал</th>
                    <th>Наличие</th>
                    <th>Последняя закупка</th>
                    <th>Средняя цена</th>
                    <th>Кол-во закупок</th>
                </tr>
            </thead>
            <tbody>';
        
        foreach ($inventoryStats as $material) {
            $html .= '<tr>
                <td>' . htmlspecialchars($material['material']) . '</td>
                <td><span class="' . ($material['is_stock'] === 'В наличии' ? 'profit' : 'loss') . '">
                    ' . $material['is_stock'] . '
                </span></td>
                <td>' . ($material['last_procurement'] ?: '—') . '</td>
                <td>' . ($material['average_price'] ?: '—') . '</td>
                <td>' . ($material['procurements_count'] ?: 0) . '</td>
            </tr>';
        }
        
        $html .= '</tbody></table>';
    } else {
        $html .= '<p>Нет данных о материалах</p>';
    }
    
    $html .= '<h3>Отсутствующие материалы</h3>';
    
    if (!empty($outOfStock)) {
        $html .= '<table>
            <thead>
                <tr>
                    <th>Материал</th>
                    <th>Тип</th>
                </tr>
            </thead>
            <tbody>';
        
        foreach ($outOfStock as $material) {
            $html .= '<tr>
                <td>' . htmlspecialchars($material['material_name']) . '</td>
                <td>' . ($material['is_mutable'] ? 'Общий' : 'Личный') . '</td>
            </tr>';
        }
        
        $html .= '</tbody></table>';
    } else {
        $html .= '<p>Все материалы в наличии</p>';
    }
    
    return $html;
}

/**
 * Генерация отчета по записям для PDF
 */
function generateBookingsPDF($tomorrowBookings, $todayBookings, $cosmetologistName) {
    $html = '<h2>Записи</h2>';
    $html .= '<div class="summary">
        <p><strong>Косметолог:</strong> ' . htmlspecialchars($cosmetologistName) . '</p>
    </div>';
    
    $html .= '<h3>Сегодняшние записи</h3>';
    
    if (!empty($todayBookings)) {
        $html .= '<table>
            <thead>
                <tr>
                    <th>Время</th>
                    <th>Клиент</th>
                    <th>Услуга</th>
                    <th>Статус</th>
                </tr>
            </thead>
            <tbody>';
        
        foreach ($todayBookings as $booking) {
            $html .= '<tr>
                <td>' . ($booking['booking_time'] ?? '—') . '</td>
                <td>' . htmlspecialchars($booking['client_name'] ?? '—') . '</td>
                <td>' . htmlspecialchars($booking['service'] ?? '—') . '</td>
                <td>' . ($booking['booking_status'] ?? '—') . '</td>
            </tr>';
        }
        
        $html .= '</tbody></table>';
        $html .= '<p><strong>Всего записей сегодня:</strong> ' . count($todayBookings) . '</p>';
    } else {
        $html .= '<p>На сегодня нет записей</p>';
    }
    
    $html .= '<h3>Завтрашние записи (требующие подтверждения)</h3>';
    
    if (!empty($tomorrowBookings)) {
        $html .= '<table>
            <thead>
                <tr>
                    <th>Время</th>
                    <th>Клиент</th>
                    <th>Услуга</th>
                    <th>Контакты</th>
                </tr>
            </thead>
            <tbody>';
        
        foreach ($tomorrowBookings as $booking) {
            $html .= '<tr>
                <td>' . ($booking['booking_time'] ?? '—') . '</td>
                <td>' . htmlspecialchars($booking['client_name'] ?? '—') . '</td>
                <td>' . htmlspecialchars($booking['service'] ?? '—') . '</td>
                <td>' . ($booking['client_phone'] ?? '—') . '</td>
            </tr>';
        }
        
        $html .= '</tbody></table>';
        $html .= '<p><strong>Всего записей на завтра:</strong> ' . count($tomorrowBookings) . '</p>';
    } else {
        $html .= '<p>На завтра нет записей, ожидающих подтверждения</p>';
    }
    
    return $html;
}

/**
 * Генерация полного отчета для PDF
 */
function generateFullReportPDF($financialReport, $lastMonthProfit, $inventoryStats, $outOfStock, 
                             $tomorrowBookings, $todayBookings, $servicesProfit,
                             $startDate, $endDate, $cosmetologistName) {
    $html = generateFinancialPDF($financialReport, $startDate, $endDate, $cosmetologistName);
    $html .= '<div class="page-break"></div>';
    $html .= generateServicesPDF($servicesProfit, $cosmetologistName);
    $html .= '<div class="page-break"></div>';
    $html .= generateInventoryPDF($inventoryStats, $outOfStock, $cosmetologistName);
    $html .= '<div class="page-break"></div>';
    $html .= generateBookingsPDF($tomorrowBookings, $todayBookings, $cosmetologistName);
    
    return $html;
}

/**
 * Генерация Excel для финансового отчета
 */
function generateFinancialExcel($sheet, $financialReport, $startDate, $endDate, $cosmetologistId, $cosmetologistName) {
    $sheet->setTitle('Финансовый отчет');
    
    // Заголовок
    $sheet->setCellValue('A1', SITE_NAME);
    $sheet->setCellValue('A2', 'Финансовый отчет косметолога');
    $sheet->setCellValue('A3', 'Косметолог: ' . $cosmetologistName);
    $sheet->setCellValue('A4', 'ID: ' . $cosmetologistId);
    $sheet->setCellValue('A5', 'Период: ' . $startDate . ' - ' . $endDate);
    $sheet->setCellValue('A6', 'Дата формирования: ' . date('d.m.Y H:i'));
    
    if (!empty($financialReport)) {
        $report = $financialReport[0];
        
        // Данные
        $sheet->setCellValue('A8', 'Показатель');
        $sheet->setCellValue('B8', 'Значение');
        
        $data = [
            ['Выручка', number_format($report['total_revenue'] ?? 0, 2) . ' BYN'],
            ['Количество услуг', $report['completed_services_count'] ?? 0],
            ['Затраты на материалы', number_format($report['total_procurements_cost'] ?? 0, 2) . ' BYN'],
            ['Чистая прибыль', number_format($report['net_profit'] ?? 0, 2) . ' BYN'],
            ['Рентабельность', ($report['profitability_percent'] ?? 0) . '%'],
            ['Статус', $report['profit_status'] ?? 'N/A'],
        ];
        
        $row = 9;
        foreach ($data as $item) {
            $sheet->setCellValue('A' . $row, $item[0]);
            $sheet->setCellValue('B' . $row, $item[1]);
            $row++;
        }
        
        // Стили
        $sheet->getStyle('A1:B1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A8:B8')->getFont()->setBold(true);
        $sheet->getStyle('A8:B' . ($row-1))->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
    }
    
    // Автоширина столбцов
    foreach (range('A', 'B') as $column) {
        $sheet->getColumnDimension($column)->setAutoSize(true);
    }
}

/**
 * Генерация Excel для отчета по услугам
 */
function generateServicesExcel($sheet, $servicesProfit, $cosmetologistId, $cosmetologistName) {
    $sheet->setTitle('Отчет по услугам');
    
    // Заголовок
    $sheet->setCellValue('A1', SITE_NAME);
    $sheet->setCellValue('A2', 'Отчет по услугам косметолога');
    $sheet->setCellValue('A3', 'Косметолог: ' . $cosmetologistName);
    $sheet->setCellValue('A4', 'ID: ' . $cosmetologistId);
    $sheet->setCellValue('A5', 'Дата формирования: ' . date('d.m.Y H:i'));
    
    if (!empty($servicesProfit)) {
        // Заголовки таблицы
        $sheet->setCellValue('A7', 'Услуга');
        $sheet->setCellValue('B7', 'Выполнено');
        $sheet->setCellValue('C7', 'Отменено');
        $sheet->setCellValue('D7', 'Выручка');
        $sheet->setCellValue('E7', 'Средняя цена');
        $sheet->setCellValue('F7', 'Доля в выручке');
        
        $row = 8;
        
        foreach ($servicesProfit as $service) {
            $sheet->setCellValue('A' . $row, htmlspecialchars($service['service']));
            $sheet->setCellValue('B' . $row, $service['completed_count'] ?? 0);
            $sheet->setCellValue('C' . $row, $service['cancelled_count'] ?? 0);
            $sheet->setCellValue('D' . $row, $service['total_revenue']);
            $sheet->setCellValue('E' . $row, $service['avg_service_price'] ?? '—');
            $sheet->setCellValue('F' . $row, ($service['revenue_percentage'] ?? 0) . '%');
            $row++;
        }
        
        // Стили
        $sheet->getStyle('A1:F1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A7:F7')->getFont()->setBold(true);
        $sheet->getStyle('A7:F' . $row)->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
    }
    
    // Автоширина столбцов
    foreach (range('A', 'F') as $column) {
        $sheet->getColumnDimension($column)->setAutoSize(true);
    }
}

/**
 * Генерация Excel для отчета по материалам
 */
function generateInventoryExcel($sheet, $inventoryStats, $outOfStock, $cosmetologistId, $cosmetologistName) {
    $sheet->setTitle('Отчет по материалам');
    
    // Заголовок
    $sheet->setCellValue('A1', SITE_NAME);
    $sheet->setCellValue('A2', 'Отчет по материалам косметолога');
    $sheet->setCellValue('A3', 'Косметолог: ' . $cosmetologistName);
    $sheet->setCellValue('A4', 'ID: ' . $cosmetologistId);
    $sheet->setCellValue('A5', 'Дата формирования: ' . date('d.m.Y H:i'));
    
    $row = 7;
    
    // Статистика материалов
    if (!empty($inventoryStats)) {
        $sheet->setCellValue('A' . $row, 'Статистика материалов');
        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(12);
        $row++;
        
        $sheet->setCellValue('A' . $row, 'Материал');
        $sheet->setCellValue('B' . $row, 'Наличие');
        $sheet->setCellValue('C' . $row, 'Последняя закупка');
        $sheet->setCellValue('D' . $row, 'Средняя цена');
        $sheet->setCellValue('E' . $row, 'Кол-во закупок');
        
        $row++;
        $startRow = $row;
        
        foreach ($inventoryStats as $material) {
            $sheet->setCellValue('A' . $row, htmlspecialchars($material['material']));
            $sheet->setCellValue('B' . $row, $material['is_stock']);
            $sheet->setCellValue('C' . $row, $material['last_procurement'] ?: '—');
            $sheet->setCellValue('D' . $row, $material['average_price'] ?: '—');
            $sheet->setCellValue('E' . $row, $material['procurements_count'] ?: 0);
            $row++;
        }
        
        $sheet->getStyle('A' . ($startRow-1) . ':E' . ($startRow-1))->getFont()->setBold(true);
        $sheet->getStyle('A' . ($startRow-1) . ':E' . ($row-1))->getBorders()->getAllBorders()
              ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
    }
    
    $row += 2;
    
    // Отсутствующие материалы
    if (!empty($outOfStock)) {
        $sheet->setCellValue('A' . $row, 'Отсутствующие материалы');
        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(12);
        $row++;
        
        $sheet->setCellValue('A' . $row, 'Материал');
        $sheet->setCellValue('B' . $row, 'Тип');
        
        $row++;
        $startRow = $row;
        
        foreach ($outOfStock as $material) {
            $sheet->setCellValue('A' . $row, htmlspecialchars($material['material_name']));
            $sheet->setCellValue('B' . $row, $material['is_mutable'] ? 'Общий' : 'Личный');
            $row++;
        }
        
        $sheet->getStyle('A' . ($startRow-1) . ':B' . ($startRow-1))->getFont()->setBold(true);
        $sheet->getStyle('A' . ($startRow-1) . ':B' . ($row-1))->getBorders()->getAllBorders()
              ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
    }
    
    // Автоширина столбцов
    foreach (range('A', 'E') as $column) {
        $sheet->getColumnDimension($column)->setAutoSize(true);
    }
}

/**
 * Генерация Excel для записей
 */
function generateBookingsExcel($sheet, $tomorrowBookings, $todayBookings, $cosmetologistId, $cosmetologistName) {
    $sheet->setTitle('Записи косметолога');
    
    // Заголовок
    $sheet->setCellValue('A1', SITE_NAME);
    $sheet->setCellValue('A2', 'Записи косметолога');
    $sheet->setCellValue('A3', 'Косметолог: ' . $cosmetologistName);
    $sheet->setCellValue('A4', 'ID: ' . $cosmetologistId);
    $sheet->setCellValue('A5', 'Дата формирования: ' . date('d.m.Y H:i'));
    
    $row = 7;
    
    // Сегодняшние записи
    if (!empty($todayBookings)) {
        $sheet->setCellValue('A' . $row, 'Сегодняшние записи (' . date('d.m.Y') . ')');
        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(12);
        $row++;
        
        $sheet->setCellValue('A' . $row, 'Время');
        $sheet->setCellValue('B' . $row, 'Клиент');
        $sheet->setCellValue('C' . $row, 'Услуга');
        $sheet->setCellValue('D' . $row, 'Статус');
        
        $row++;
        $startTodayRow = $row;
        
        foreach ($todayBookings as $booking) {
            $sheet->setCellValue('A' . $row, $booking['booking_time'] ?? '—');
            $sheet->setCellValue('B' . $row, htmlspecialchars($booking['client_name'] ?? '—'));
            $sheet->setCellValue('C' . $row, htmlspecialchars($booking['service'] ?? '—'));
            $sheet->setCellValue('D' . $row, $booking['booking_status'] ?? '—');
            $row++;
        }
        
        $sheet->getStyle('A' . ($startTodayRow-1) . ':D' . ($startTodayRow-1))->getFont()->setBold(true);
        $sheet->getStyle('A' . ($startTodayRow-1) . ':D' . ($row-1))->getBorders()->getAllBorders()
              ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
    }
    
    $row += 2;
    
    // Завтрашние записи
    if (!empty($tomorrowBookings)) {
        $tomorrowDate = date('d.m.Y', strtotime('+1 day'));
        $sheet->setCellValue('A' . $row, 'Завтрашние записи (' . $tomorrowDate . ')');
        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(12);
        $row++;
        
        $sheet->setCellValue('A' . $row, 'Время');
        $sheet->setCellValue('B' . $row, 'Клиент');
        $sheet->setCellValue('C' . $row, 'Услуга');
        $sheet->setCellValue('D' . $row, 'Телефон');
        
        $row++;
        $startTomorrowRow = $row;
        
        foreach ($tomorrowBookings as $booking) {
            $sheet->setCellValue('A' . $row, $booking['booking_time'] ?? '—');
            $sheet->setCellValue('B' . $row, htmlspecialchars($booking['client_name'] ?? '—'));
            $sheet->setCellValue('C' . $row, htmlspecialchars($booking['service'] ?? '—'));
            $sheet->setCellValue('D' . $row, htmlspecialchars($booking['client_phone'] ?? '—'));
            $row++;
        }
        
        $sheet->getStyle('A' . ($startTomorrowRow-1) . ':D' . ($startTomorrowRow-1))->getFont()->setBold(true);
        $sheet->getStyle('A' . ($startTomorrowRow-1) . ':D' . ($row-1))->getBorders()->getAllBorders()
              ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
    }
    
    // Автоширина столбцов
    foreach (range('A', 'D') as $column) {
        $sheet->getColumnDimension($column)->setAutoSize(true);
    }
}

/**
 * Генерация полного отчета в Excel
 */
function generateFullReportExcel($spreadsheet, $financialReport, $lastMonthProfit, $inventoryStats, 
                                $outOfStock, $tomorrowBookings, $todayBookings, $servicesProfit,
                                $startDate, $endDate, $cosmetologistId, $cosmetologistName) {
    // Финансовый отчет
    $financialSheet = $spreadsheet->getActiveSheet();
    generateFinancialExcel($financialSheet, $financialReport, $startDate, $endDate, $cosmetologistId, $cosmetologistName);
    
    // Отчет по услугам
    $servicesSheet = $spreadsheet->createSheet();
    $servicesSheet->setTitle('Услуги');
    generateServicesExcel($servicesSheet, $servicesProfit, $cosmetologistId, $cosmetologistName);
    
    // Отчет по материалам
    $inventorySheet = $spreadsheet->createSheet();
    $inventorySheet->setTitle('Материалы');
    generateInventoryExcel($inventorySheet, $inventoryStats, $outOfStock, $cosmetologistId, $cosmetologistName);
    
    // Записи
    $bookingsSheet = $spreadsheet->createSheet();
    $bookingsSheet->setTitle('Записи');
    generateBookingsExcel($bookingsSheet, $tomorrowBookings, $todayBookings, $cosmetologistId, $cosmetologistName);
    
    // Возвращаем к первому листу
    $spreadsheet->setActiveSheetIndex(0);
}

/**
 * Получение имени файла для экспорта
 */
function getExportFilename($reportType, $extension, $cosmetologistId) {
    $reportNames = [
        'financial' => 'Финансовый отчет',
        'services' => 'Отчет по услугам',
        'inventory' => 'Отчет по материалам',
        'bookings' => 'Записи косметолога',
        'full' => 'Полный отчет',
    ];
    
    $name = $reportNames[$reportType] ?? 'Отчет';
    return $name . '_косметолог_' . $cosmetologistId . '_' . date('Y-m-d_H-i') . '.' . $extension;
}

// ==================== ОСНОВНОЙ КОД СТРАНИЦЫ ====================

// Получаем имя косметолога
$cosmetologist = $db->fetchOne(
    "SELECT CONCAT(first_name, ' ', last_name) as name FROM Cosmetologist WHERE id = ?",
    [$profileId]
);
$cosmetologistName = $cosmetologist ? $cosmetologist['name'] : 'Косметолог #' . $profileId;

// Период для отчетов
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-t');

// 1. Финансовый отчет через обновленную процедуру с фильтром по косметологу
$financialReport = $db->fetchAll(
    "CALL sp_get_financial_report(?, ?, ?)",
    [$profileId, $startDate, $endDate]
);

// 2. Прибыль по услугам за период через обновленную процедуру
$servicesProfit = $db->fetchAll(
    "CALL sp_get_profit(?, ?, ?)",
    [$startDate, $endDate, $profileId]
    );

// 3. Прибыль за последний месяц через представление (фильтрация в PHP)
$lastMonthProfitRaw = $db->fetchAll("SELECT * FROM v_last_month_profit");
$lastMonthProfit = [];

if (!empty($lastMonthProfitRaw)) {
    // Получаем ID услуг косметолога
    $cosmetologistServices = $db->fetchAll(
        "SELECT id FROM Services WHERE cosmetologist_id = ?",
        [$profileId]
    );
    
    $serviceIds = array_column($cosmetologistServices, 'id');
    
    foreach ($lastMonthProfitRaw as $service) {
        if (in_array($service['service_id'], $serviceIds)) {
            $lastMonthProfit[] = $service;
        }
    }
}

// 4. Статистика материалов через представление
$inventoryStats = $db->fetchAll("SELECT * FROM v_inventory_statictic WHERE cosmetologist_id = ?", [$profileId]);

// 5. Отсутствующие материалы через представление
$outOfStock = $db->fetchAll("SELECT * FROM v_material_out_of_stock WHERE cosmetologist_id = ?", [$profileId]);

// 6. Завтрашние записи косметолога
$tomorrowBookings = $db->fetchAll(
    "SELECT * FROM v_pending_tommorow_booking WHERE cosmetologist_id = ?",
    [$profileId]
);

// 7. Сегодняшние записи косметолога
$todayBookings = $db->fetchAll(
    "SELECT * FROM v_today_booking_details WHERE cosmetologist_id = ?",
    [$profileId]
);

// 8. Доступные временные слоты косметолога
$availableSlots = $db->fetchAll(
    "SELECT * FROM v_available_time WHERE cosmetologist_id = ?",
    [$profileId]
);

// Обработка экспорта (теперь функции определены выше)
if (isset($_GET['export'])) {
    $exportType = $_GET['export'];
    $reportType = $_GET['report'] ?? 'financial';
    
    switch ($exportType) {
        case 'pdf':
            exportToPDF($reportType, $financialReport, $lastMonthProfit, $inventoryStats, 
                       $outOfStock, $tomorrowBookings, $todayBookings, $servicesProfit,
                       $startDate, $endDate, $profileId, $cosmetologistName);
            break;
        case 'excel':
            exportToExcel($reportType, $financialReport, $lastMonthProfit, $inventoryStats, 
                         $outOfStock, $tomorrowBookings, $todayBookings, $servicesProfit,
                         $startDate, $endDate, $profileId, $cosmetologistName);
            break;
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Мои отчеты - <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .stat-card { transition: transform 0.2s; }
        .stat-card:hover { transform: translateY(-5px); }
        .cosmetologist-badge {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: bold;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .card-header-custom {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            border-bottom: 1px solid #dee2e6;
        }
        .procedure-badge {
            background-color: #6f42c1;
            color: white;
            font-size: 0.7em;
            padding: 2px 6px;
            border-radius: 3px;
            margin-left: 5px;
        }
    </style>
</head>
<body>
    <?php include '../layouts/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../layouts/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h1 class="h2 mb-2">Мои отчеты и аналитика</h1>
                        <div class="cosmetologist-badge d-inline-block">
                            <i class="fas fa-user-md"></i> <?= htmlspecialchars($cosmetologistName) ?>
                        </div>
                    </div>
                    
                    <!-- Кнопки экспорта -->
                    <div class="dropdown">
                        <button class="btn btn-success dropdown-toggle" type="button" id="exportDropdown" data-bs-toggle="dropdown">
                            <i class="fas fa-download"></i> Экспорт отчета
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="exportDropdown">
                            <li><h6 class="dropdown-header">Финансовый отчет</h6></li>
                            <li>
                                <a class="dropdown-item" href="?<?= http_build_query(array_merge($_GET, ['export' => 'pdf', 'report' => 'financial'])) ?>">
                                    <i class="fas fa-file-pdf text-danger"></i> PDF
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel', 'report' => 'financial'])) ?>">
                                    <i class="fas fa-file-excel text-success"></i> Excel
                                </a>
                            </li>
                            
                            <li><hr class="dropdown-divider"></li>
                            <li><h6 class="dropdown-header">Отчет по услугам</h6></li>
                            <li>
                                <a class="dropdown-item" href="?<?= http_build_query(array_merge($_GET, ['export' => 'pdf', 'report' => 'services'])) ?>">
                                    <i class="fas fa-file-pdf text-danger"></i> PDF
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel', 'report' => 'services'])) ?>">
                                    <i class="fas fa-file-excel text-success"></i> Excel
                                </a>
                            </li>
                            
                            <li><hr class="dropdown-divider"></li>
                            <li><h6 class="dropdown-header">Полный отчет</h6></li>
                            <li>
                                <a class="dropdown-item" href="?<?= http_build_query(array_merge($_GET, ['export' => 'pdf', 'report' => 'full'])) ?>">
                                    <i class="fas fa-file-pdf text-danger"></i> PDF (полный)
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel', 'report' => 'full'])) ?>">
                                    <i class="fas fa-file-excel text-success"></i> Excel (полный)
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
                
                
                <!-- Фильтр по датам -->
                <div class="card mb-4">
                    <div class="card-header card-header-custom">
                        <h5 class="mb-0">Выбор периода отчетов</h5>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <label for="start_date" class="form-label">Дата начала</label>
                                <input type="date" class="form-control" id="start_date" name="start_date" 
                                       value="<?= $startDate ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="end_date" class="form-label">Дата окончания</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" 
                                       value="<?= $endDate ?>">
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary me-2">
                                    <i class="fas fa-filter"></i> Применить
                                </button>
                                <a href="?" class="btn btn-outline-secondary">
                                    <i class="fas fa-sync"></i> Сброс
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Быстрая статистика -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card stat-card">
                            <div class="card-body text-center">
                                <h5 class="card-title text-muted">Сегодня записей</h5>
                                <h2 class="display-6"><?= count($todayBookings) ?></h2>
                                <small class="text-muted"><?= date('d.m.Y') ?></small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stat-card">
                            <div class="card-body text-center">
                                <h5 class="card-title text-muted">Завтра записей</h5>
                                <h2 class="display-6"><?= count($tomorrowBookings) ?></h2>
                                <small class="text-muted"><?= date('d.m.Y', strtotime('+1 day')) ?></small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stat-card">
                            <div class="card-body text-center">
                                <h5 class="card-title text-muted">Свободных окон</h5>
                                <h2 class="display-6"><?= count($availableSlots) ?></h2>
                                <small class="text-muted">На сегодня</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card stat-card">
                            <div class="card-body text-center">
                                <h5 class="card-title text-muted">Материалы в наличии</h5>
                                <?php 
                                $inStockCount = 0;
                                foreach ($inventoryStats as $material) {
                                    if ($material['is_stock'] === 'В наличии') $inStockCount++;
                                }
                                ?>
                                <h2 class="display-6"><?= $inStockCount ?>/<?= count($inventoryStats) ?></h2>
                                <small class="text-muted">доступно/всего</small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Финансовый отчет -->
                <div class="card mb-4">
                    <div class="card-header card-header-custom d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-chart-line"></i> Мой финансовый отчет
                            <span class="procedure-badge">sp_get_financial_summary</span>
                        </h5>
                        <div>
                            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'pdf', 'report' => 'financial'])) ?>" 
                            class="btn btn-sm btn-outline-danger" title="Экспорт в PDF">
                                <i class="fas fa-file-pdf"></i>
                            </a>
                            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel', 'report' => 'financial'])) ?>" 
                            class="btn btn-sm btn-outline-success" title="Экспорт в Excel">
                                <i class="fas fa-file-excel"></i>
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($financialReport)): 
                            $report = $financialReport[0];
                            
                            // Безопасное извлечение данных
                            $totalRevenue = isset($report['total_revenue']) ? (float)$report['total_revenue'] : 0;
                            $serviceCount = isset($report['completed_services_count']) ? (int)$report['completed_services_count'] : 0;
                            $totalProcurements = isset($report['total_procurements_cost']) ? (float)$report['total_procurements_cost'] : 0;
                            $netProfit = isset($report['net_profit']) ? (float)$report['net_profit'] : 0;
                            $profitability = isset($report['profitability_percent']) ? (float)$report['profitability_percent'] : 0;
                            $profitStatus = $report['profit_status'] ?? 'N/A';
                            ?>
                            <div class="alert alert-primary">
                                <i class="fas fa-user-md"></i> 
                                Отчет для: <strong><?= htmlspecialchars($report['cosmetologist_name'] ?? $cosmetologistName) ?></strong>
                                Период: <?= $report['start_date'] ?? $startDate ?> - <?= $report['end_date'] ?? $endDate ?>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="card bg-primary text-white mb-3">
                                        <div class="card-body text-center">
                                            <h5>Выручка</h5>
                                            <h3><?= number_format($totalRevenue, 2) ?> BYN</h3>
                                            <small><?= $serviceCount ?> услуг</small>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-3">
                                    <div class="card bg-warning text-white mb-3">
                                        <div class="card-body text-center">
                                            <h5>Затраты</h5>
                                            <h3><?= number_format($totalProcurements, 2) ?> BYN</h3>
                                            <small>На материалы</small>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-3">
                                    <div class="card bg-success text-white mb-3">
                                        <div class="card-body text-center">
                                            <h5>Прибыль</h5>
                                            <h3><?= number_format($netProfit, 2) ?> BYN</h3>
                                            <small><?= number_format($profitability, 2) ?>% рентабельность</small>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-md-3">
                                    <div class="card bg-<?= 
                                        $profitStatus === 'Profit' ? 'success' : 
                                        ($profitStatus === 'Loss' ? 'danger' : 'secondary')
                                    ?> text-white mb-3">
                                        <div class="card-body text-center">
                                            <h5>Статус</h5>
                                            <h3><?= htmlspecialchars($profitStatus) ?></h3>
                                            <small><?= $profitStatus === 'Прибыль' ? 'Вы в плюсе' : 
                                                ($profitStatus === 'Убыток' ? 'Вы в минусе' : '') ?></small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">Нет финансовых данных за выбранный период</div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Прибыль по услугам за период -->
                <div class="card mb-4">
                    <div class="card-header card-header-custom d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-spa"></i> Прибыль по моим услугам за период
                            <span class="procedure-badge">p_get_profit</span>
                        </h5>
                        <div>
                            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'pdf', 'report' => 'services'])) ?>" 
                               class="btn btn-sm btn-outline-danger" title="Экспорт в PDF">
                                <i class="fas fa-file-pdf"></i>
                            </a>
                            <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel', 'report' => 'services'])) ?>" 
                               class="btn btn-sm btn-outline-success" title="Экспорт в Excel">
                                <i class="fas fa-file-excel"></i>
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($servicesProfit)): ?>
                            <div class="alert alert-secondary">
                                <i class="fas fa-calendar-alt"></i> 
                                Период: <?= $startDate ?> - <?= $endDate ?> | 
                                Всего услуг: <?= count($servicesProfit) ?>
                            </div>
                            
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Услуга</th>
                                            <th>Выполнено</th>
                                            <th>Отменено</th>
                                            <th>Выручка</th>
                                            <th>Цена</th>
                                            <th>Доля в выручке</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($servicesProfit as $service): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($service['service']) ?></td>
                                                <td><?= $service['completed_count'] ?></td>
                                                <td><?= $service['cancelled_count'] ?></td>
                                                <td><?= $service['total_revenue'] ?></td>
                                                <td><?= $service['avg_service_price'] ?></td>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <div class="progress flex-grow-1 me-2">
                                                            <div class="progress-bar" role="progressbar" 
                                                                 style="width: <?= $service['revenue_percentage'] ?? 0 ?>%">
                                                            </div>
                                                        </div>
                                                        <span><?= $service['revenue_percentage'] ?? 0 ?>%</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">Нет данных по услугам за выбранный период</div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Статистика материалов -->
                <div class="row mb-4">
                    <div class="col-md-8">
                        <div class="card h-100">
                            <div class="card-header card-header-custom d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">
                                    <i class="fas fa-boxes"></i> Статистика материалов
                                    <span class="procedure-badge">v_inventory_statictic</span>
                                </h5>
                                <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel', 'report' => 'inventory'])) ?>" 
                                   class="btn btn-sm btn-outline-success" title="Экспорт в Excel">
                                    <i class="fas fa-file-excel"></i>
                                </a>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($inventoryStats)): ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Материал</th>
                                                    <th>Наличие</th>
                                                    <th>Последняя закупка</th>
                                                    <th>Средняя цена</th>
                                                    <th>Кол-во закупок</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($inventoryStats as $material): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($material['material']) ?></td>
                                                        <td>
                                                            <span class="badge bg-<?= 
                                                                $material['is_stock'] === 'В наличии' ? 'success' : 'danger'
                                                            ?>">
                                                                <?= $material['is_stock'] ?>
                                                            </span>
                                                        </td>
                                                        <td><?= $material['last_procurement'] ?: '—' ?></td>
                                                        <td><?= $material['average_price'] ?></td>
                                                        <td><?= $material['procurements_count'] ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-info">Нет данных о материалах</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-header card-header-custom">
                                <h5 class="mb-0">
                                    <i class="fas fa-exclamation-circle"></i> Отсутствующие материалы
                                    <span class="procedure-badge">v_material_out_of_stock</span>
                                </h5>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($outOfStock)): ?>
                                    <div class="alert alert-warning">
                                        <i class="fas fa-exclamation-triangle"></i> 
                                        Найдено <?= count($outOfStock) ?> отсутствующих материалов
                                    </div>
                                    <ul class="list-group">
                                        <?php foreach ($outOfStock as $material): ?>
                                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                                <?= htmlspecialchars($material['material_name']) ?>
                                                <span class="badge bg-<?= 
                                                    $material['is_mutable'] ? 'warning' : 'secondary'
                                                ?>">
                                                    <?= $material['is_mutable'] ? 'Общий' : 'Личный' ?>
                                                </span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle"></i> Все материалы в наличии!
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Записи на завтра -->
                <div class="card">
                    <div class="card-header card-header-custom d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-calendar-check"></i> Требуют подтевждения на завтра
                            <span class="procedure-badge">v_pending_tommorow_booking</span>
                        </h5>
                        <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel', 'report' => 'bookings'])) ?>" 
                           class="btn btn-sm btn-outline-success" title="Экспорт в Excel">
                            <i class="fas fa-file-excel"></i>
                        </a>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($tomorrowBookings)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> 
                                Завтрашние записи, ожидающие подтверждения: <?= count($tomorrowBookings) ?>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Время</th>
                                            <th>Клиент</th>
                                            <th>Услуга</th>
                                            <th>Контакты</th>
                                            <th>Действия</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($tomorrowBookings as $booking): ?>
                                            <tr>
                                                <td><?= $booking['booking_time'] ?? '—' ?></td>
                                                <td><?= htmlspecialchars($booking['client_name'] ?? '—') ?></td>
                                                <td><?= htmlspecialchars($booking['service'] ?? '—') ?></td>
                                                <td>
                                                    <?= htmlspecialchars($booking['client_phone'] ?? '—') ?><br>
                                                    <small><?= $booking['client_preferred_contact'] ?? '—' ?></small>
                                                </td>
                                                <td>
                                                    <form method="POST" action="bookings.php" style="display:inline;">
                                                        <input type="hidden" name="confirm_booking" value="1">
                                                        <input type="hidden" name="booking_id" value="<?= $booking['booking_id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-success">
                                                            <i class="fas fa-check"></i> Подтвердить
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                На завтра нет записей, ожидающих подтверждения
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>