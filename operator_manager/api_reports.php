<?php
// api_reports.php
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin1');

function json_out($data, $code=200){
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

$range = $_GET['range'] ?? 'daily';

try {
    // drivers count
    $drivers = 0;
    try { $drivers = (int)$pdo->query("SELECT COUNT(*) FROM drivers")->fetchColumn(); } catch (Exception $e){ $drivers = 0; }

    // trips count based on range
    $trips = 0;
    $supplies = 0;
    $fleetUtilPct = 0;

    // date window
    $start = new DateTimeImmutable('today');
    if ($range === 'weekly') $start = new DateTimeImmutable('today -7 days');
    if ($range === 'monthly') $start = new DateTimeImmutable('first day of this month');
    $startStr = $start->format('Y-m-d 00:00:00');

    try {
        $trips = (int)$pdo->prepare("SELECT COUNT(*) FROM trips WHERE created_at >= :s")->execute(['s'=>$startStr]) ? 0 : 0;
        // above prepare executed incorrectly for simple count -> handle properly:
        $st = $pdo->prepare("SELECT COUNT(*) FROM trips WHERE created_at >= :s");
        $st->execute(['s'=>$startStr]);
        $trips = (int)$st->fetchColumn();
    } catch (Exception $e){ $trips = 0; }

    try {
        $supplies = (int)$pdo->query("SELECT COUNT(*) FROM item_usage WHERE created_at >= ".$pdo->quote($startStr))->fetchColumn();
    } catch (Exception $e) { $supplies = 0; }

    // fleet utilization: percentage of vehicles in use
    try {
        $tot = (int)$pdo->query("SELECT COUNT(*) FROM vehicles")->fetchColumn();
        $inuse = (int)$pdo->query("SELECT COUNT(*) FROM vehicles WHERE status='in_use'")->fetchColumn();
        $fleetUtilPct = $tot>0 ? round(($inuse / $tot) * 100, 1) : 0;
    } catch (Exception $e) { $fleetUtilPct = 0; }

    json_out(['drivers'=>$drivers,'trips'=>$trips,'supplies'=>$supplies,'fleet'=>$fleetUtilPct]);

} catch (Exception $e) {
    json_out(['error'=>$e->getMessage()],500);
}
?>