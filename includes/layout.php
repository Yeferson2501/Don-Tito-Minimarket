<?php
// includes/layout.php

// Detectar si estamos en la raíz o en pages/
$_BASE = (basename(dirname($_SERVER['PHP_SELF'])) === 'pages') ? '../' : '';
// Prefijo relativo para enlaces de navegación (sidebar)
$_ROOT = $_BASE;  // Usamos ruta relativa en vez de absoluta /don-tito/

function renderHead(string $title = 'Don Tito'): void {
    global $_BASE;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($title) ?> — Minimarket Don Tito</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $_BASE ?>assets/css/style.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
/* ── Estilos para modales ── */
.modal-overlay {
    display: none;
    position: fixed; inset: 0;
    background: rgba(0,0,0,.45);
    z-index: 1000;
    align-items: center;
    justify-content: center;
}
.modal-overlay.open { display: flex; }
.modal {
    background: var(--surface);
    border-radius: 16px;
    padding: 28px 32px;
    width: 100%;
    max-width: 540px;
    box-shadow: 0 24px 64px rgba(0,0,0,.18);
    animation: slideUp .2s ease;
    max-height: 90vh;
    overflow-y: auto;
}
@keyframes slideUp {
    from { transform: translateY(20px); opacity: 0; }
    to   { transform: translateY(0);    opacity: 1; }
}
.modal-header {
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 20px;
}
.modal-title { font-size: 18px; font-weight: 700; color: var(--text); }
.modal-close {
    background: none; border: none; cursor: pointer;
    font-size: 22px; color: var(--text-muted); line-height: 1;
}
.modal-close:hover { color: var(--danger); }
.modal-footer {
    display: flex; justify-content: flex-end; gap: 8px;
    margin-top: 24px;
}
/* Alertas flash */
.flash { padding: 12px 18px; border-radius: 10px; margin-bottom: 16px; font-weight: 500; font-size: 14px; }
.flash-success { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
.flash-error   { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
/* Estilos extra para tabla de items de venta */
.venta-items { margin-bottom: 12px; }
.venta-item-row { display: flex; gap: 8px; margin-bottom: 8px; align-items: center; }
.venta-item-row select { flex: 2; }
.venta-item-row input  { flex: 1; }
.venta-total-box { background: var(--bg); border-radius: 8px; padding: 12px 16px; font-size: 18px; font-weight: 700; color: var(--primary); text-align: right; margin-top: 8px; }
</style>
</head>
<body>
<?php }

function renderSidebar(string $current = ''): void {
    global $_ROOT;
    $nav = [
        ['file' => 'index.php',         'href' => $_ROOT . 'index.php',            'icon' => '🏠', 'label' => 'Dashboard'],
        ['file' => 'inventario.php',     'href' => $_ROOT . 'pages/inventario.php', 'icon' => '📦', 'label' => 'Inventario'],
        ['file' => 'ventas.php',         'href' => $_ROOT . 'pages/ventas.php',     'icon' => '🛒', 'label' => 'Ventas'],
        ['file' => 'promociones.php',    'href' => $_ROOT . 'pages/promociones.php','icon' => '🏷️', 'label' => 'Promociones IA'],
        ['file' => 'reportes.php',       'href' => $_ROOT . 'pages/reportes.php',   'icon' => '📊', 'label' => 'Reportes'],
    ];
    require_once __DIR__ . '/db.php';
    $urgRow   = queryOne("SELECT COUNT(*) AS n FROM v_proximos_vencer WHERE estado IN ('Vencido','Urgente')");
    $urgentes = (int)($urgRow['n'] ?? 0);
    $currentFile = basename($_SERVER['PHP_SELF']);
?>
<aside class="sidebar">
  <div class="sidebar-header">
    <div class="logo-circle">🛒</div>
    <div>
      <div class="logo-text">Don Tito</div>
      <div class="logo-sub">Minimarket</div>
    </div>
  </div>
  <nav class="nav-section">
    <div class="nav-group-label">Principal</div>
    <?php foreach ($nav as $item):
        $active = ($currentFile === $item['file']) ? 'active' : '';
    ?>
    <a href="<?= $item['href'] ?>" class="nav-item <?= $active ?>">
      <span class="nav-icon"><?= $item['icon'] ?></span>
      <?= $item['label'] ?>
      <?php if ($item['label'] === 'Inventario' && $urgentes > 0): ?>
        <span class="nav-badge"><?= $urgentes ?></span>
      <?php endif; ?>
    </a>
    <?php endforeach; ?>
    <div class="nav-group-label" style="margin-top:16px">Sistema</div>
    <a href="<?= $_ROOT ?>pages/configuracion.php" class="nav-item <?= $currentFile==='configuracion.php'?'active':'' ?>">
      <span class="nav-icon">⚙️</span> Configuración
    </a>
    <div class="nav-item" style="cursor:default;opacity:.7">
      <span class="nav-icon">👤</span> Admin · Don Tito
    </div>
  </nav>
  <div class="sidebar-footer">
    <span class="pulse-dot"></span> Sistema activo · v2.0
  </div>
</aside>
<?php }

function renderTopbar(string $title, string $subtitle = '', string $actionHtml = ''): void { ?>
<div class="topbar">
  <div class="topbar-left">
    <h1 class="topbar-title"><?= htmlspecialchars($title) ?></h1>
    <?php if ($subtitle): ?>
      <span class="topbar-sub"><?= $subtitle ?></span>
    <?php endif; ?>
  </div>
  <?php if ($actionHtml): ?>
  <div class="topbar-actions"><?= $actionHtml ?></div>
  <?php endif; ?>
</div>
<?php }

function renderFlash(): void {
    if (!empty($_SESSION['flash_ok'])) {
        echo '<div class="flash flash-success">✅ ' . htmlspecialchars($_SESSION['flash_ok']) . '</div>';
        unset($_SESSION['flash_ok']);
    }
    if (!empty($_SESSION['flash_err'])) {
        echo '<div class="flash flash-error">❌ ' . htmlspecialchars($_SESSION['flash_err']) . '</div>';
        unset($_SESSION['flash_err']);
    }
}

function renderFoot(): void { ?>
</body>
</html>
<?php }
