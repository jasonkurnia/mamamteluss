<?php
session_start();
include 'database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['id_user']) || $_SESSION['id_role'] != 1) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$id  = intval($_POST['id'] ?? 0);
$dir = $_POST['dir'] ?? '';

if ($id <= 0 || !in_array($dir, ['up','down'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit;
}

// Ambil data batch saat ini
$q = $conn->query("
    SELECT 
        priority_order,
        COALESCE(DATE(tanggal_dijadwalkan), DATE(tanggal_mulai)) AS tgl_group
    FROM batch_production
    WHERE id_batch_production = $id
");

if (!$q || $q->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Batch not found']);
    exit;
}

$cur = $q->fetch_assoc();
$curPrio = (int)$cur['priority_order'];
$tgl = $cur['tgl_group'];

$success = false;

if ($dir === 'up') {
    $next = $conn->query("
        SELECT id_batch_production, priority_order
        FROM batch_production
        WHERE COALESCE(DATE(tanggal_dijadwalkan), DATE(tanggal_mulai)) = '$tgl'
          AND priority_order > $curPrio
        ORDER BY priority_order ASC
        LIMIT 1
    ");
    
    if ($next && $next->num_rows > 0) {
        $nextRow = $next->fetch_assoc();
        $nextId = $nextRow['id_batch_production'];
        $nextPrio = $nextRow['priority_order'];
        
        $conn->query("UPDATE batch_production SET priority_order = $nextPrio WHERE id_batch_production = $id");
        $conn->query("UPDATE batch_production SET priority_order = $curPrio WHERE id_batch_production = $nextId");
        $success = true;
    }
}

if ($dir === 'down') {
    $prev = $conn->query("
        SELECT id_batch_production, priority_order
        FROM batch_production
        WHERE COALESCE(DATE(tanggal_dijadwalkan), DATE(tanggal_mulai)) = '$tgl'
          AND priority_order < $curPrio
        ORDER BY priority_order DESC
        LIMIT 1
    ");
    
    if ($prev && $prev->num_rows > 0) {
        $prevRow = $prev->fetch_assoc();
        $prevId = $prevRow['id_batch_production'];
        $prevPrio = $prevRow['priority_order'];
        
        $conn->query("UPDATE batch_production SET priority_order = $prevPrio WHERE id_batch_production = $id");
        $conn->query("UPDATE batch_production SET priority_order = $curPrio WHERE id_batch_production = $prevId");
        $success = true;
    }
}

echo json_encode(['success' => $success]);
exit;