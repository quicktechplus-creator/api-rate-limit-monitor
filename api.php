<?php
declare(strict_types=1);

/** Small JSON API used by the dashboard (dashboard itself stays server-rendered). */

require_once __DIR__ . '/lib.php';
mon_require_login();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$op = (string)($_GET['op'] ?? '');

try {
    switch ($op) {
        case 'status':
            $rows = mon_pdo()->query("
                SELECT e.id, e.name, e.url, e.last_status, e.last_ping_at,
                       e.last_latency_ms, e.last_http_code,
                       (SELECT rate_remaining FROM monitor_pings p
                        WHERE p.endpoint_id = e.id ORDER BY p.id DESC LIMIT 1) AS remaining
                FROM monitor_endpoints e
                ORDER BY e.id
            ")->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'endpoints' => $rows]);
            break;

        case 'history':
            $endpointId = (int)($_GET['endpoint_id'] ?? 0);
            $limit = max(1, min(500, (int)($_GET['limit'] ?? 60)));
            if ($endpointId > 0) {
                $stmt = mon_pdo()->prepare("
                    SELECT p.*, e.name AS endpoint_name
                    FROM monitor_pings p JOIN monitor_endpoints e ON e.id = p.endpoint_id
                    WHERE p.endpoint_id = ? ORDER BY p.id DESC LIMIT {$limit}
                ");
                $stmt->execute([$endpointId]);
            } else {
                $stmt = mon_pdo()->query("
                    SELECT p.*, e.name AS endpoint_name
                    FROM monitor_pings p JOIN monitor_endpoints e ON e.id = p.endpoint_id
                    ORDER BY p.id DESC LIMIT {$limit}
                ");
            }
            echo json_encode(['success' => true, 'pings' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'ping':
            $id = (int)($_GET['id'] ?? 0);
            $last = (int)($_SESSION['mon_last_manual_ping'] ?? 0);
            if ($last > time() - 3) {
                echo json_encode(['success' => false, 'message' => 'Please wait a few seconds before pinging again']);
                break;
            }
            $_SESSION['mon_last_manual_ping'] = time();
            echo json_encode(['success' => true] + mon_ping_endpoint($id));
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unknown operation']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
