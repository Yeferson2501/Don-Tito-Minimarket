<?php
// includes/db.php — Conexión a MySQL para XAMPP
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'minimarket_don_tito');
define('DB_PORT', 3306);

function getDB(): mysqli {
    static $conn = null;
    if ($conn !== null) return $conn;
    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if ($conn->connect_error) {
        http_response_code(500);
        die('<div style="font-family:sans-serif;padding:40px;color:#E53535">
            <h2>⚠️ Error de conexión a la base de datos</h2>
            <p>' . htmlspecialchars($conn->connect_error) . '</p>
            <p style="color:#666;font-size:14px">Verifica que MySQL esté corriendo y que hayas importado <code>database.sql</code> en phpMyAdmin.</p>
        </div>');
    }
    $conn->set_charset('utf8mb4');
    return $conn;
}

function buildTypes(array $params): string {
    $types = '';
    foreach ($params as $p) {
        if (is_int($p))        $types .= 'i';
        elseif (is_float($p))  $types .= 'd';
        else                   $types .= 's';
    }
    return $types;
}

function query(string $sql, array $params = []): array {
    $db   = getDB();
    $stmt = $db->prepare($sql);
    if (!$stmt) return [];
    if ($params) {
        $types = buildTypes($params);
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $rows   = [];
    while ($row = $result->fetch_assoc()) $rows[] = $row;
    $stmt->close();
    return $rows;
}

function queryOne(string $sql, array $params = []): ?array {
    $rows = query($sql, $params);
    return $rows[0] ?? null;
}

function execute(string $sql, array $params = [], int &$lastId = 0): bool {
    $db   = getDB();
    $stmt = $db->prepare($sql);
    if (!$stmt) return false;
    if ($params) {
        $types = buildTypes($params);
        $stmt->bind_param($types, ...$params);
    }
    $ok     = $stmt->execute();
    $lastId = (int)$db->insert_id;
    $stmt->close();
    return $ok;
}

// ─── Helpers de formato ─────────────────────────────────────────
function fmtCOP(float $v): string {
    return '$' . number_format($v, 0, ',', '.');
}

function diasAEstado(int $dias): string {
    if ($dias <= 0)  return 'Vencido';
    if ($dias <= 2)  return 'Urgente';
    if ($dias <= 7)  return 'Por vencer';
    if ($dias <= 30) return 'Próximo';
    return 'Normal';
}

function estadoBadge(string $estado): string {
    $map = [
        'Vencido'    => 'badge-danger',
        'Urgente'    => 'badge-danger',
        'Por vencer' => 'badge-warning',
        'Próximo'    => 'badge-accent',
        'Normal'     => 'badge-success',
    ];
    return $map[$estado] ?? 'badge-neutral';
}

function descuentoPorDias(int $dias): int {
    if ($dias <= 0)  return 50;
    if ($dias <= 1)  return 30;
    if ($dias <= 3)  return 25;
    if ($dias <= 7)  return 20;
    if ($dias <= 14) return 10;
    return 0;
}

function generarCodigoVenta(): string {
    $last = queryOne("SELECT MAX(CAST(SUBSTRING(codigo,3) AS UNSIGNED)) AS n FROM ventas");
    $n    = (int)($last['n'] ?? 0) + 1;
    return 'V-' . str_pad($n, 5, '0', STR_PAD_LEFT);
}

function generarCodigoProducto(): string {
    $last = queryOne("SELECT MAX(CAST(SUBSTRING(codigo,3) AS UNSIGNED)) AS n FROM productos");
    $n    = (int)($last['n'] ?? 0) + 1;
    return 'P-' . str_pad($n, 4, '0', STR_PAD_LEFT);
}
