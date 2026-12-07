<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');
$action = $_POST['action'] ?? $_GET['action'] ?? '';
if (in_array($action, ['call_next', 'recall_current', 'complete_service', 'set_queue_status', 'add_window', 'remove_window'], true)) {
    require_once __DIR__ . '/../config/auth.php';
    auth_require_api();
} else {
    header('Access-Control-Allow-Origin: *');
}

function respond(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function require_post(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        respond(['status' => 'error', 'message' => 'Use POST for this action.'], 405);
    }
}

function window_id(): int {
    $value = $_POST['counter_id'] ?? $_GET['counter_id'] ?? '1';
    if (!is_string($value) || !ctype_digit($value) || (int) $value < 1 || (float) $value > 2147483647) {
        respond(['status' => 'error', 'message' => 'Select a valid service window.'], 400);
    }
    return (int) $value;
}

// All queue changes share this lock, including ticket creation and window creation.
function lock_queue(mysqli $conn): array {
    $conn->begin_transaction();
    $counter = $conn->query('SELECT * FROM counter_status WHERE counter_id = 1 FOR UPDATE')->fetch_assoc();
    if (!$counter) throw new RuntimeException('Counter setup is missing. Import database/service-windows.sql.');
    return $counter;
}

try {
    $conn = new mysqli('localhost', 'root', '', 'smart_queue_db');
    $conn->set_charset('utf8mb4');
    if ($action === 'add_window') {
        require_post();
        $global = lock_queue($conn);
        $last = $conn->query('SELECT MAX(counter_id) AS last_id FROM counter_status')->fetch_assoc();
        $window = (int) $last['last_id'] + 1;
        $active = (int) $global['is_active'];
        $stmt = $conn->prepare('INSERT INTO counter_status (counter_id, current_queue_number, is_active) VALUES (?, 0, ?)');
        $stmt->bind_param('ii', $window, $active);
        $stmt->execute();
        $conn->commit();
        respond(['status' => 'success', 'counter_id' => $window], 201);
    }

    if ($action === 'remove_window') {
        require_post();
        $window = window_id();
        if ($window === 1) {
            respond(['status' => 'error', 'message' => 'Window 1 is required for the shared queue and cannot be removed.'], 409);
        }
        lock_queue($conn);
        $stmt = $conn->prepare('SELECT current_queue_number FROM counter_status WHERE counter_id = ? FOR UPDATE');
        $stmt->bind_param('i', $window);
        $stmt->execute();
        $counter = $stmt->get_result()->fetch_assoc();
        if (!$counter) {
            $conn->rollback();
            respond(['status' => 'error', 'message' => 'This window has already been removed.'], 404);
        }
        $stmt = $conn->prepare("SELECT id FROM queues WHERE status = 'Serving' AND counter_number = ? LIMIT 1 FOR UPDATE");
        $stmt->bind_param('i', $window);
        $stmt->execute();
        $serving = $stmt->get_result()->fetch_assoc();
        if ((int) $counter['current_queue_number'] !== 0 || $serving) {
            $conn->rollback();
            respond(['status' => 'error', 'message' => 'Complete the current service before removing this window.'], 409);
        }
        $stmt = $conn->prepare('DELETE FROM counter_status WHERE counter_id = ?');
        $stmt->bind_param('i', $window);
        $stmt->execute();
        $conn->commit();
        respond(['status' => 'success', 'counter_id' => $window]);
    }

    if ($action === 'new_ticket') {
        require_post();
        $global = lock_queue($conn);
        if (!(bool) $global['is_active']) {
            $conn->rollback();
            respond(['status' => 'paused', 'message' => 'Queue paused. Please wait until service resumes.'], 409);
        }
        $last = $conn->query('SELECT MAX(queue_number) AS last_num FROM queues')->fetch_assoc();
        $number = (int) ($last['last_num'] ?? 0) + 1;
        $stmt = $conn->prepare("INSERT INTO queues (queue_number, status) VALUES (?, 'Waiting')");
        $stmt->bind_param('i', $number);
        $stmt->execute();
        $conn->commit();
        respond(['status' => 'success', 'queue_number' => $number]);
    }

    if ($action === 'set_queue_status') {
        require_post();
        $active = $_POST['is_active'] ?? '';
        if (!in_array($active, ['0', '1'], true)) {
            respond(['status' => 'error', 'message' => 'is_active must be 0 or 1.'], 400);
        }
        lock_queue($conn);
        $active = (int) $active;
        // This is the shared ticket intake switch for all service windows.
        $stmt = $conn->prepare('UPDATE counter_status SET is_active = ?');
        $stmt->bind_param('i', $active);
        $stmt->execute();
        $conn->commit();
        respond(['status' => 'success', 'is_active' => (bool) $active]);
    }

    if (in_array($action, ['call_next', 'recall_current', 'complete_service'], true)) {
        require_post();
        $window = window_id();
        lock_queue($conn);
        $stmt = $conn->prepare('SELECT counter_id FROM counter_status WHERE counter_id = ? FOR UPDATE');
        $stmt->bind_param('i', $window);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_assoc()) {
            $conn->rollback();
            respond(['status' => 'error', 'message' => 'Window is unavailable. Refresh and select an existing window.'], 404);
        }
        $stmt = $conn->prepare("SELECT id, queue_number FROM queues WHERE status = 'Serving' AND counter_number = ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $stmt->bind_param('i', $window);
        $stmt->execute();
        $current = $stmt->get_result()->fetch_assoc();

        if ($action === 'call_next') {
            $next = $conn->query("SELECT id, queue_number FROM queues WHERE status = 'Waiting' ORDER BY id ASC LIMIT 1 FOR UPDATE")->fetch_assoc();
            if (!$next) {
                $conn->rollback();
                respond(['status' => 'empty', 'message' => 'No waiting customers.']);
            }
            // Preserve the existing behavior: calling next completes this window's prior service.
            $stmt = $conn->prepare("UPDATE queues SET status = 'Completed', completed_at = NOW() WHERE status = 'Serving' AND counter_number = ?");
            $stmt->bind_param('i', $window);
            $stmt->execute();
            $stmt = $conn->prepare("UPDATE queues SET status = 'Serving', served_at = NOW(), counter_number = ? WHERE id = ?");
            $stmt->bind_param('ii', $window, $next['id']);
            $stmt->execute();
            $number = (int) $next['queue_number'];
        } else {
            if (!$current) {
                $conn->rollback();
                respond(['status' => 'empty', 'message' => 'This window has no customer to ' . ($action === 'recall_current' ? 'recall.' : 'complete.')]);
            }
            $number = (int) $current['queue_number'];
            if ($action === 'complete_service') {
                $stmt = $conn->prepare("UPDATE queues SET status = 'Completed', completed_at = NOW() WHERE status = 'Serving' AND counter_number = ?");
                $stmt->bind_param('i', $window);
                $stmt->execute();
                $number = 0;
            }
        }
        if ($action === 'complete_service') {
            $stmt = $conn->prepare('UPDATE counter_status SET current_queue_number = ? WHERE counter_id = ?');
        } else {
            $stmt = $conn->prepare('UPDATE counter_status SET current_queue_number = ?, call_event_id = call_event_id + 1 WHERE counter_id = ?');
        }
        $stmt->bind_param('ii', $number, $window);
        $stmt->execute();
        $conn->commit();
        respond(['status' => 'success', 'serving_number' => $number, 'counter_id' => $window]);
    }

    if ($action === 'ir_sensor') {
        $value = $_POST['value'] ?? 'Clear';
        $stmt = $conn->prepare("INSERT INTO sensor_logs (sensor_type, status_value) VALUES ('IR_Sensor', ?)");
        $stmt->bind_param('s', $value);
        $stmt->execute();
        respond(['status' => 'success']);
    }

    if ($action === 'get_dashboard_data') {
        // One consistent snapshot prevents contradictory window and queue statuses.
        $conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
        $counters = $conn->query('SELECT counter_id FROM counter_status ORDER BY counter_id');
        $windows = [];
        while ($counter = $counters->fetch_assoc()) {
            $windows[(int) $counter['counter_id']] = ['counter_id' => (int) $counter['counter_id'], 'now_serving' => null];
        }
        $serving = $conn->query("SELECT queue_number, counter_number FROM queues WHERE status = 'Serving' ORDER BY id DESC");
        $latest = null;
        while ($row = $serving->fetch_assoc()) {
            $latest = $latest ?? $row['queue_number'];
            $id = (int) $row['counter_number'];
            if (isset($windows[$id]) && $windows[$id]['now_serving'] === null) {
                $windows[$id]['now_serving'] = (int) $row['queue_number'];
            }
        }
        $waiting = $conn->query("SELECT queue_number FROM queues WHERE status = 'Waiting' ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
        $stats = $conn->query("SELECT SUM(status = 'Completed' AND completed_at >= CURRENT_DATE()) AS total_served_today, AVG(CASE WHEN served_at >= CURRENT_DATE() THEN TIMESTAMPDIFF(SECOND, created_at, served_at) END) AS average_wait_seconds FROM queues")->fetch_assoc();
        $global = $conn->query('SELECT is_active FROM counter_status WHERE counter_id = 1')->fetch_assoc();
        $ir = $conn->query("SELECT status_value FROM sensor_logs WHERE sensor_type = 'IR_Sensor' ORDER BY id DESC LIMIT 1")->fetch_assoc();
        $conn->commit();
        respond([
            'is_active' => $global ? (bool) $global['is_active'] : false,
            'now_serving' => $latest ?? 'None',
            'next_in_line' => array_column($waiting, 'queue_number'),
            'ir_status' => $ir['status_value'] ?? 'Clear',
            'windows' => array_values($windows),
            'total_served_today' => (int) ($stats['total_served_today'] ?? 0),
            'average_wait_seconds' => $stats['average_wait_seconds'] === null ? null : max(0, (int) round($stats['average_wait_seconds'])),
        ]);
    }

    if ($action === 'get_device_states') {
        $result = $conn->query('SELECT counter_id, current_queue_number, call_event_id FROM counter_status ORDER BY counter_id');
        $windows = [];
        while ($counter = $result->fetch_assoc()) {
            $windows[] = [
                'counter_id' => (int) $counter['counter_id'],
                'now_serving' => (int) $counter['current_queue_number'],
                'call_event_id' => (int) $counter['call_event_id'],
            ];
        }
        respond(['status' => 'success', 'windows' => $windows]);
    }

    if ($action === 'get_device_states') {
        $result = $conn->query('SELECT counter_id, current_queue_number, call_event_id FROM counter_status ORDER BY counter_id');
        $windows = [];
        while ($counter = $result->fetch_assoc()) {
            $windows[] = [
                'counter_id' => (int) $counter['counter_id'],
                'now_serving' => (int) $counter['current_queue_number'],
                'call_event_id' => (int) $counter['call_event_id'],
            ];
        }
        respond(['status' => 'success', 'windows' => $windows]);
    }

    if ($action === 'get_device_state') {
        $window = window_id();
        $stmt = $conn->prepare('SELECT current_queue_number, call_event_id, (SELECT is_active FROM counter_status WHERE counter_id = 1) AS is_active FROM counter_status WHERE counter_id = ?');
        $stmt->bind_param('i', $window);
        $stmt->execute();
        $counter = $stmt->get_result()->fetch_assoc();
        if (!$counter) respond(['status' => 'error', 'message' => 'Window is unavailable.'], 503);
        respond(['status' => 'success', 'is_active' => (bool) $counter['is_active'], 'now_serving' => (int) $counter['current_queue_number'], 'call_event_id' => (int) $counter['call_event_id']]);
    }
    respond(['status' => 'error', 'message' => 'Unknown or missing action.'], 400);
} catch (Throwable $error) {
    if (isset($conn)) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            // A lost connection cannot roll back; still return the JSON error below.
            error_log('Smart Queue rollback: ' . $rollbackError->getMessage());
        }
    }
    error_log('Smart Queue API: ' . $error->getMessage());
    respond(['status' => 'error', 'message' => 'Queue service unavailable. Check the database connection and import database/service-windows.sql.'], 503);
}
