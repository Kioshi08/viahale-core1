<?php
// api_drivers.php
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin1');

function json_out($data, $code=200){
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

$action = $_GET['action'] ?? 'list';

try {
    // ===========================
    // LIST drivers (full details)
    // ===========================
    if ($action === 'list') {
        $sql = "
            SELECT
              d.id,
              COALESCE(CONCAT(dp.first_name,' ',dp.last_name), d.name) AS name,
              COALESCE(dp.contact_number, d.phone) AS phone,
              d.status AS ops_status,
              dp.hr_employee_id,
              dp.email,
              dp.license_number,
              dp.license_expiry,
              dp.status AS employment_status,
              dp.date_hired,
              COALESCE(dp.rating, d.rating_average, 0) AS rating,
              (SELECT COUNT(*) FROM trips t WHERE t.driver_id = d.id) AS trips
            FROM drivers d
            LEFT JOIN driver_profiles dp ON dp.driver_id = d.id
            ORDER BY d.id ASC
            LIMIT 1000;
        ";
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        json_out(['drivers'=>$rows]);
    }

    // ===========================
    // MINIMAL list (dropdowns)
    // ===========================
    if ($action === 'min') {
        $rows = $pdo->query("
            SELECT driver_id AS id, CONCAT(first_name,' ',last_name) AS name
            FROM driver_profiles 
            ORDER BY first_name ASC 
            LIMIT 500
        ")->fetchAll(PDO::FETCH_ASSOC);
        json_out(['drivers'=>$rows]);
    }

    // ===========================
    // GET single driver
    // ===========================
    if ($action === 'get' && isset($_GET['id'])) {
        $id = (int)$_GET['id'];
        $st = $pdo->prepare("
            SELECT dp.*, dc.nbi_clearance_expiry, dc.medical_clearance_expiry, dc.training_cert_expiry
            FROM driver_profiles dp
            LEFT JOIN driver_compliance dc ON dc.driver_id=dp.driver_id
            WHERE dp.driver_id=:id
            LIMIT 1
        ");
        $st->execute(['id'=>$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) json_out(['error'=>'not found'],404);
        json_out(['driver'=>$r]);
    }

    // ===========================
    // CREATE driver
    // ===========================
    if ($action === 'create' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $fn = trim($b['first_name'] ?? '');
        $ln = trim($b['last_name'] ?? '');
        $ph = $b['contact_number'] ?? null;
        $em = $b['email'] ?? null;
        if ($fn==='' && $ln==='') json_out(['error'=>'first_name or last_name required'],400);

        $st = $pdo->prepare("
            INSERT INTO driver_profiles (first_name,last_name,contact_number,email,status,created_at)
            VALUES (:fn,:ln,:ph,:em,'active',NOW())
        ");
        $st->execute(['fn'=>$fn,'ln'=>$ln,'ph'=>$ph,'em'=>$em]);
        $newId = $pdo->lastInsertId();

        // Create compliance row as placeholder
        $pdo->prepare("INSERT INTO driver_compliance (driver_id) VALUES (:id)")->execute(['id'=>$newId]);

        json_out(['success'=>true,'id'=>$newId]);
    }

    // ===========================
    // UPDATE driver
    // ===========================
    if ($action === 'update' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_out(['error'=>'id required'],400);

        $st = $pdo->prepare("
            UPDATE driver_profiles 
            SET first_name=:fn,last_name=:ln,email=:em,contact_number=:ph,
                license_number=:lnum,license_expiry=:lexp,
                status=:st,date_hired=:hired,rating=:rating,updated_at=NOW()
            WHERE driver_id=:id
        ");
        $st->execute([
            'fn'=>$b['first_name'] ?? null,
            'ln'=>$b['last_name'] ?? null,
            'em'=>$b['email'] ?? null,
            'ph'=>$b['contact_number'] ?? null,
            'lnum'=>$b['license_number'] ?? null,
            'lexp'=>$b['license_expiry'] ?? null,
            'st'=>$b['status'] ?? 'active',
            'hired'=>$b['date_hired'] ?? null,
            'rating'=>$b['rating'] ?? null,
            'id'=>$id
        ]);

        // Update compliance too if provided
        $pdo->prepare("
            INSERT INTO driver_compliance (driver_id,nbi_clearance_expiry,medical_clearance_expiry,training_cert_expiry)
            VALUES (:id,:nbi,:med,:train)
            ON DUPLICATE KEY UPDATE 
              nbi_clearance_expiry=:nbi, medical_clearance_expiry=:med, training_cert_expiry=:train, updated_at=NOW()
        ")->execute([
            'id'=>$id,
            'nbi'=>$b['nbi_clearance_expiry'] ?? null,
            'med'=>$b['medical_clearance_expiry'] ?? null,
            'train'=>$b['training_cert_expiry'] ?? null
        ]);

        json_out(['success'=>true]);
    }

    // ===========================
    // FLAG driver
    // ===========================
    if ($action === 'flag' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($b['id'] ?? 0);
        $reason = trim($b['reason'] ?? '');
        if (!$id) json_out(['error'=>'id required'],400);

        $pdo->prepare("UPDATE driver_profiles SET conflict_count=conflict_count+1,updated_at=NOW() WHERE driver_id=:id")
            ->execute(['id'=>$id]);

        $pdo->prepare("
            INSERT INTO driver_incidents (driver_id,incident_type,description,severity,status,reported_by)
            VALUES (:id,'complaint',:desc,'medium','open',:by)
        ")->execute([
            'id'=>$id,
            'desc'=>$reason,
            'by'=>$_SESSION['username'] ?? 'system'
        ]);

        json_out(['success'=>true]);
    }

    // ===========================
    // APPROVE driver
    // ===========================
    if ($action === 'approve' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_out(['error'=>'id required'],400);

        $pdo->prepare("UPDATE driver_profiles SET status='active',updated_at=NOW() WHERE driver_id=:id")
            ->execute(['id'=>$id]);

        json_out(['success'=>true]);
    }

    // ===========================
    // DELETE (soft)
    // ===========================
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_out(['error'=>'id required'],400);

        $pdo->prepare("UPDATE driver_profiles SET status='terminated',updated_at=NOW() WHERE driver_id=:id")
            ->execute(['id'=>$id]);

        json_out(['success'=>true]);
    }

    json_out(['error'=>'Unknown action'],404);

} catch (Exception $e) {
    json_out(['error'=>$e->getMessage()],500);
}
?>