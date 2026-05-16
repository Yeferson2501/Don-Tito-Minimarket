<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

// ── Actualizar credenciales de DB (POST) ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'guardar_config') {
    $_SESSION['flash_ok'] = "Configuración guardada. Edita includes/db.php para aplicar cambios de conexión.";
    header('Location: configuracion.php');
    exit;
}

// Categorías
$cats = query("SELECT id, nombre, descripcion, activo FROM categorias ORDER BY nombre");

// ── Crear categoría ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'nueva_cat') {
    $nombre = trim($_POST['nombre'] ?? '');
    $desc   = trim($_POST['descripcion'] ?? '');
    if ($nombre) {
        $ok = execute("INSERT INTO categorias (nombre, descripcion) VALUES (?, ?)", [$nombre, $desc]);
        $_SESSION['flash_ok'] = $ok ? "Categoría '$nombre' creada." : "Error (puede existir con ese nombre).";
    } else {
        $_SESSION['flash_err'] = "El nombre es obligatorio.";
    }
    header('Location: configuracion.php');
    exit;
}

// ── Togglear categoría activa ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'toggle_cat') {
    $id  = (int)($_POST['id']    ?? 0);
    $val = (int)($_POST['activo'] ?? 0);
    if ($id) execute("UPDATE categorias SET activo=? WHERE id=?", [$val, $id]);
    header('Location: configuracion.php');
    exit;
}

$totalProd  = queryOne("SELECT COUNT(*) AS n FROM productos WHERE activo=1")['n'] ?? 0;
$totalVent  = queryOne("SELECT COUNT(*) AS n FROM ventas")['n'] ?? 0;
$totalPromo = queryOne("SELECT COUNT(*) AS n FROM promociones WHERE activo=1")['n'] ?? 0;

renderHead('Configuración');
?>
<div class="app-shell">
<?php renderSidebar(); ?>
<div class="main-wrapper">
<?php renderTopbar('Configuración', 'Ajustes del sistema'); ?>
<div class="page-body fade-up">

<?php renderFlash(); ?>

  <div class="kpi-grid">
    <div class="metric-card" style="--card-accent:var(--primary)">
      <span class="metric-icon">📦</span>
      <div class="metric-label">Productos activos</div>
      <div class="metric-value"><?= $totalProd ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--text)">
      <span class="metric-icon">🧾</span>
      <div class="metric-label">Ventas totales</div>
      <div class="metric-value"><?= $totalVent ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--accent)">
      <span class="metric-icon">🏷️</span>
      <div class="metric-label">Promociones activas</div>
      <div class="metric-value"><?= $totalPromo ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--success,#1D9E75)">
      <span class="metric-icon">🗂️</span>
      <div class="metric-label">Categorías</div>
      <div class="metric-value"><?= count($cats) ?></div>
    </div>
  </div>

  <!-- Info de conexión -->
  <div class="surface" style="margin-bottom:20px">
    <div class="surface-header">
      <span>🔌</span>
      <span class="surface-title">Conexión a base de datos</span>
      <span class="badge badge-success" style="margin-left:auto">✅ Conectado</span>
    </div>
    <div class="surface-body">
      <table class="dt">
        <tbody>
          <tr><td style="color:var(--text-muted)">Host</td><td><?= DB_HOST ?>:<?= DB_PORT ?></td></tr>
          <tr><td style="color:var(--text-muted)">Base de datos</td><td><?= DB_NAME ?></td></tr>
          <tr><td style="color:var(--text-muted)">Usuario</td><td><?= DB_USER ?></td></tr>
          <tr><td style="color:var(--text-muted)">Charset</td><td>utf8mb4</td></tr>
        </tbody>
      </table>
      <p style="color:var(--text-muted);font-size:13px;margin-top:12px">
        ℹ️ Para cambiar la conexión, edita <code>includes/db.php</code> directamente.
      </p>
    </div>
  </div>

  <!-- Gestión de categorías -->
  <div class="surface">
    <div class="surface-header">
      <span>🗂️</span>
      <span class="surface-title">Categorías de productos</span>
      <button class="btn-primary" onclick="abrirModalCat()" style="margin-left:auto">+ Nueva categoría</button>
    </div>
    <div class="table-scroll">
      <table class="dt">
        <thead><tr><th>Nombre</th><th>Descripción</th><th>Estado</th><th>Acción</th></tr></thead>
        <tbody>
        <?php foreach($cats as $c): ?>
          <tr>
            <td><strong><?= htmlspecialchars($c['nombre']) ?></strong></td>
            <td style="color:var(--text-muted)"><?= htmlspecialchars($c['descripcion'] ?? '—') ?></td>
            <td>
              <span class="badge <?= $c['activo'] ? 'badge-success' : 'badge-neutral' ?>">
                <?= $c['activo'] ? 'Activa' : 'Inactiva' ?>
              </span>
            </td>
            <td>
              <form method="POST" style="display:inline">
                <input type="hidden" name="_action" value="toggle_cat">
                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                <input type="hidden" name="activo" value="<?= $c['activo'] ? 0 : 1 ?>">
                <button type="submit" class="btn-secondary" style="font-size:12px;padding:4px 10px">
                  <?= $c['activo'] ? '🔴 Desactivar' : '🟢 Activar' ?>
                </button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>
</div>
</div>

<!-- Modal: Nueva Categoría -->
<div class="modal-overlay" id="modalCat">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">🗂️ Nueva categoría</span>
      <button class="modal-close" onclick="cerrarModal('modalCat')">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="_action" value="nueva_cat">
      <div class="form-group" style="margin-bottom:14px">
        <label class="form-label">Nombre *</label>
        <input type="text" name="nombre" class="form-control" required placeholder="Ej: Lácteos">
      </div>
      <div class="form-group" style="margin-bottom:14px">
        <label class="form-label">Descripción</label>
        <input type="text" name="descripcion" class="form-control" placeholder="Ej: Leche, yogur, queso…">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-secondary" onclick="cerrarModal('modalCat')">Cancelar</button>
        <button type="submit" class="btn-primary">💾 Crear categoría</button>
      </div>
    </form>
  </div>
</div>

<script>
function abrirModalCat() { document.getElementById('modalCat').classList.add('open'); }
function cerrarModal(id)  { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(el => {
  el.addEventListener('click', e => { if (e.target === el) el.classList.remove('open'); });
});
</script>
<?php renderFoot(); ?>
