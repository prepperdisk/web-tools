<?php
// MorseKnow — High Scores API
// GET  /api/scores.php        → top 10 scores (JSON array)
// POST /api/scores.php        → insert score, returns {ok, rank, message}

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// SQLite DB lives next to this file, outside web-accessible root is ideal
// but for simplicity it sits in api/ (add to .htaccess / nginx to deny direct access)
$dbPath = __DIR__ . '/scores.db';

$needsInit = !file_exists($dbPath);

if ($needsInit && !is_writable(__DIR__)) {
    http_response_code(500);
    echo json_encode(['error' => 'Database directory is not writable: ' . __DIR__]);
    exit;
}

try {
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database unavailable: ' . $e->getMessage()]);
    exit;
}

// Create table if needed
$db->exec("
    CREATE TABLE IF NOT EXISTS scores (
        id      INTEGER PRIMARY KEY AUTOINCREMENT,
        name    TEXT    NOT NULL,
        score   INTEGER NOT NULL,
        level   INTEGER NOT NULL DEFAULT 1,
        mode    TEXT    NOT NULL DEFAULT 'encode',
        created TEXT    NOT NULL DEFAULT (datetime('now'))
    )
");

// ── GET ──────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $db->query("
        SELECT name, score, level, mode, created
        FROM scores
        ORDER BY score DESC, created ASC
        LIMIT 10
    ");
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

// ── POST ─────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    $name  = trim($data['name']  ?? 'Anonymous');
    $score = intval($data['score']  ?? 0);
    $level = intval($data['level']  ?? 1);
    $mode  = $data['mode'] ?? 'encode';

    // Sanitise
    $name  = mb_substr($name, 0, 20);
    $name  = preg_replace('/[^\p{L}\p{N} _\-\.]/u', '', $name);
    if ($name === '') $name = 'Anonymous';
    $score = max(0, min($score, 9999));
    $level = max(1, min($level, 5));
    $mode  = in_array($mode, ['encode','decode']) ? $mode : 'encode';

    $stmt = $db->prepare("
        INSERT INTO scores (name, score, level, mode)
        VALUES (:name, :score, :level, :mode)
    ");
    $stmt->execute([':name' => $name, ':score' => $score, ':level' => $level, ':mode' => $mode]);

    // What rank did they land at?
    $rankStmt = $db->prepare("
        SELECT COUNT(*) + 1 AS rank
        FROM scores
        WHERE score > :score
    ");
    $rankStmt->execute([':score' => $score]);
    $rank = (int) $rankStmt->fetchColumn();

    echo json_encode(['ok' => true, 'rank' => $rank, 'message' => "Rank #$rank"]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
