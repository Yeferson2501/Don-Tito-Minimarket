<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

// ── Procesar formulario de nuevo producto (POST) ──────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'nuevo_producto') {
    $nombre      = trim($_POST['nombre']      ?? '');
    $id_cat      = (int)($_POST['id_categoria'] ?? 0);
    $precio      = (float)str_replace(',', '.', $_POST['precio'] ?? '0');
    $stock       = (int)($_POST['stock']      ?? 0);
    $stock_min   = (int)($_POST['stock_minimo'] ?? 5);
    $vencimiento = trim($_POST['vencimiento'] ?? '');
    $codigo      = generarCodigoProducto();

    if ($nombre && $id_cat && $precio > 0) {
        $venc_val = $vencimiento ?: null;
        $ok = execute(
            "INSERT INTO productos (codigo, nombre, id_categoria, precio, stock, stock_minimo, vencimiento)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$codigo, $nombre, $id_cat, $precio, $stock, $stock_min, $venc_val]
        );
        // Si hay descuento automático por vencimiento, crear promo
        if ($ok && $venc_val) {
            $dias = (int)(strtotime($venc_val) - strtotime('today')) / 86400;
            $desc = descuentoPorDias($dias);
            if ($desc > 0) {
                $idProd = queryOne("SELECT id FROM productos WHERE codigo=?", [$codigo])['id'] ?? 0;
                if ($idProd) {
                    $promo = round($precio * (1 - $desc/100), -1);
                    execute(
                        "INSERT INTO promociones (id_producto, descuento_pct, precio_promo, motivo, vigencia_hasta)
                         VALUES (?, ?, ?, 'vencimiento', ?)",
                        [$idProd, (float)$desc, $promo, $venc_val]
                    );
                }
            }
        }
        $_SESSION['flash_ok'] = $ok ? "Producto $codigo registrado correctamente." : "Error al guardar el producto.";
    } else {
        $_SESSION['flash_err'] = "Completa todos los campos obligatorios.";
    }
    header('Location: inventario.php');
    exit;
}

// ── Procesar eliminación lógica ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'desactivar') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        execute("UPDATE productos SET activo=0 WHERE id=?", [$id]);
        $_SESSION['flash_ok'] = "Producto desactivado.";
    }
    header('Location: inventario.php');
    exit;
}

// ── Procesar edición ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'editar_producto') {
    $id          = (int)($_POST['id'] ?? 0);
    $nombre      = trim($_POST['nombre']        ?? '');
    $id_cat      = (int)($_POST['id_categoria'] ?? 0);
    $precio      = (float)str_replace(',', '.', $_POST['precio'] ?? '0');
    $stock       = (int)($_POST['stock']        ?? 0);
    $stock_min   = (int)($_POST['stock_minimo'] ?? 5);
    $vencimiento = trim($_POST['vencimiento']   ?? '');

    if ($id && $nombre && $id_cat && $precio > 0) {
        $venc_val = $vencimiento ?: null;
        $ok = execute(
            "UPDATE productos SET nombre=?, id_categoria=?, precio=?, stock=?, stock_minimo=?, vencimiento=? WHERE id=?",
            [$nombre, $id_cat, $precio, $stock, $stock_min, $venc_val, $id]
        );
        $_SESSION['flash_ok'] = $ok ? "Producto actualizado." : "Error al actualizar.";
    } else {
        $_SESSION['flash_err'] = "Completa todos los campos obligatorios.";
    }
    header('Location: inventario.php');
    exit;
}

// Filtros
$filtroEstado = $_GET['estado'] ?? '';
$filtroCat    = $_GET['cat']    ?? '';
$buscar       = $_GET['q']      ?? '';
$pagina       = max(1, (int)($_GET['p'] ?? 1));
$porPagina    = 12;

// KPIs
$kTotal    = queryOne("SELECT COUNT(*) AS n FROM productos WHERE activo=1")['n'] ?? 0;
$kVencUr   = queryOne("SELECT COUNT(*) AS n FROM v_proximos_vencer WHERE estado IN ('Vencido','Urgente')")['n'] ?? 0;
$kPorVencer= queryOne("SELECT COUNT(*) AS n FROM v_proximos_vencer WHERE dias_restantes <= 7")['n'] ?? 0;
$kCritico  = queryOne("SELECT COUNT(*) AS n FROM productos WHERE stock < stock_minimo AND activo=1")['n'] ?? 0;

// Categorías para filtro y modal
$cats = query("SELECT id, nombre FROM categorias WHERE activo=1 ORDER BY nombre");

// ── Subquery con estado calculado ────────────────────────────────
$baseSql = "
    SELECT p.id, p.codigo, p.nombre, c.nombre AS categoria, c.id AS id_categoria,
           p.precio, p.stock, p.stock_minimo,
           p.vencimiento,
           DATEDIFF(p.vencimiento, CURDATE()) AS dias_venc,
           CASE
               WHEN p.vencimiento IS NULL                                   THEN 'Normal'
               WHEN p.vencimiento < CURDATE()                               THEN 'Vencido'
               WHEN p.vencimiento <= DATE_ADD(CURDATE(), INTERVAL 2  DAY)  THEN 'Urgente'
               WHEN p.vencimiento <= DATE_ADD(CURDATE(), INTERVAL 7  DAY)  THEN 'Por vencer'
               WHEN p.vencimiento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)  THEN 'Próximo'
               ELSE 'Normal'
           END AS estado
    FROM productos p
    JOIN categorias c ON c.id = p.id_categoria
    WHERE p.activo = 1";

$filterWhere = [];
$params      = [];

if ($filtroCat) {
    $filterWhere[] = "categoria = ?";
    $params[]      = $filtroCat;
}
if ($filtroEstado) {
    $filterWhere[] = "estado = ?";
    $params[]      = $filtroEstado;
}
if ($buscar) {
    $filterWhere[] = "(nombre LIKE ? OR codigo LIKE ?)";
    $params[]      = "%$buscar%";
    $params[]      = "%$buscar%";
}

$filterSQL = $filterWhere ? 'WHERE ' . implode(' AND ', $filterWhere) : '';

$countRow  = queryOne("SELECT COUNT(*) AS n FROM ($baseSql) sub $filterSQL", $params);
$total     = (int)($countRow['n'] ?? 0);
$totalPags = max(1, (int)ceil($total / $porPagina));
$offset    = ($pagina - 1) * $porPagina;

$limitParams = array_merge($params, [$porPagina, $offset]);
$productos   = query(
    "SELECT * FROM ($baseSql) sub $filterSQL ORDER BY dias_venc ASC LIMIT ? OFFSET ?",
    $limitParams
);

// Gráfico stock por estado
$stockEstado = query(
    "SELECT estado, SUM(stock) AS total FROM v_proximos_vencer GROUP BY estado");

renderHead('Inventario');
?>
<div class="app-shell">
<?php renderSidebar(); ?>
<div class="main-wrapper">
<?php renderTopbar('Inventario', 'Gestión de productos y vencimientos',
  '<button class="btn-primary" onclick="abrirModalNuevo()">+ Registrar producto</button>'); ?>
<div class="page-body fade-up">

<?php renderFlash(); ?>

  <!-- KPIs -->
  <div class="kpi-grid">
    <div class="metric-card" style="--card-accent:var(--primary)">
      <span class="metric-icon">📦</span>
      <div class="metric-label">Total activos</div>
      <div class="metric-value"><?= $kTotal ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--danger)">
      <span class="metric-icon">🔴</span>
      <div class="metric-label">Vencidos / Urgentes</div>
      <div class="metric-value" style="color:var(--danger)"><?= $kVencUr ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--warning)">
      <span class="metric-icon">⏰</span>
      <div class="metric-label">Por vencer (7d)</div>
      <div class="metric-value" style="color:var(--warning)"><?= $kPorVencer ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--accent)">
      <span class="metric-icon">📉</span>
      <div class="metric-label">Stock crítico</div>
      <div class="metric-value" style="color:var(--accent)"><?= $kCritico ?></div>
    </div>
  </div>

  <!-- Gráfico -->
  <div class="surface">
    <div class="surface-header">
      <span>📊</span>
      <span class="surface-title">Stock por estado de vencimiento</span>
    </div>
    <div class="chart-wrap">
      <canvas id="chartStock" height="80"></canvas>
    </div>
  </div>

  <!-- Filtros -->
  <div class="surface">
    <div class="surface-header">
      <span>🔎</span>
      <span class="surface-title">Filtrar productos</span>
    </div>
    <div class="surface-body">
      <form method="GET" class="form-row">
        <div class="form-group">
          <label class="form-label">Buscar</label>
          <input type="text" name="q" class="form-control" placeholder="Nombre o código…" value="<?= htmlspecialchars($buscar) ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Estado</label>
          <select name="estado" class="form-control">
            <option value="">Todos</option>
            <?php foreach(['Vencido','Urgente','Por vencer','Próximo','Normal'] as $e): ?>
            <option value="<?= $e ?>" <?= $filtroEstado===$e?'selected':'' ?>><?= $e ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Categoría</label>
          <select name="cat" class="form-control">
            <option value="">Todas</option>
            <?php foreach($cats as $c): ?>
            <option value="<?= htmlspecialchars($c['nombre']) ?>" <?= $filtroCat===$c['nombre']?'selected':'' ?>><?= htmlspecialchars($c['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="justify-content:flex-end">
          <button type="submit" class="btn-primary">Filtrar</button>
          <a href="inventario.php" class="btn-secondary" style="margin-left:6px">Limpiar</a>
        </div>
      </form>
    </div>
  </div>

  <!-- Tabla -->
  <div class="surface">
    <div class="surface-header">
      <span>📋</span>
      <span class="surface-title">Listado de productos</span>
      <span class="badge badge-neutral" style="margin-left:auto"><?= $total ?> resultados</span>
    </div>
    <div class="table-scroll">
      <table class="dt">
        <thead>
          <tr>
            <th>Código</th><th>Producto</th><th>Categoría</th>
            <th>Precio</th><th>Stock</th><th>Stock mín.</th>
            <th>Vencimiento</th><th>Estado</th><th>Desc. IA</th><th>Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($productos as $r):
          $dias = (int)$r['dias_venc'];
          $desc = descuentoPorDias($dias);
          $cls  = in_array($r['estado'], ['Vencido','Urgente']) ? 'row-danger' : (($r['estado']==='Por vencer')?'row-warning':'');
          $rJson = htmlspecialchars(json_encode($r), ENT_QUOTES);
        ?>
          <tr class="<?= $cls ?>">
            <td><code style="font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($r['codigo']) ?></code></td>
            <td><strong><?= htmlspecialchars($r['nombre']) ?></strong></td>
            <td><?= htmlspecialchars($r['categoria']) ?></td>
            <td><?= fmtCOP((float)$r['precio']) ?></td>
            <td>
              <?php if ($r['stock'] < $r['stock_minimo']): ?>
                <span style="color:var(--danger);font-weight:700"><?= $r['stock'] ?> ⚠</span>
              <?php else: ?>
                <?= $r['stock'] ?>
              <?php endif; ?>
            </td>
            <td style="color:var(--text-muted)"><?= $r['stock_minimo'] ?></td>
            <td><?= $r['vencimiento'] ? date('d/m/Y', strtotime($r['vencimiento'])) : '—' ?></td>
            <td><span class="badge <?= estadoBadge($r['estado']) ?>"><?= $r['estado'] ?></span></td>
            <td>
              <?php if ($desc > 0): ?>
                <span style="color:var(--danger);font-weight:800">-<?= $desc ?>%</span>
              <?php else: ?>
                <span style="color:var(--text-muted)">—</span>
              <?php endif; ?>
            </td>
            <td style="white-space:nowrap">
              <button class="btn-secondary" style="padding:4px 10px;font-size:12px"
                onclick='abrirModalEditar(<?= $rJson ?>)'>✏️ Editar</button>
              <form method="POST" style="display:inline" onsubmit="return confirm('¿Desactivar este producto?')">
                <input type="hidden" name="_action" value="desactivar">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <button type="submit" class="btn-secondary" style="padding:4px 10px;font-size:12px;color:var(--danger)">🗑️</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($productos)): ?>
          <tr><td colspan="10" style="text-align:center;color:var(--text-muted);padding:32px">Sin resultados</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <!-- Paginación -->
    <?php if ($totalPags > 1): ?>
    <div class="pagination">
      <?php for ($i = 1; $i <= $totalPags; $i++):
        $qs = http_build_query(array_merge($_GET, ['p' => $i]));
      ?>
        <a href="?<?= $qs ?>" class="page-btn <?= $i===$pagina?'active':'' ?>"><?= $i ?></a>
      <?php endfor; ?>
      <span class="page-info">Página <?= $pagina ?> de <?= $totalPags ?></span>
    </div>
    <?php endif; ?>
  </div>

</div>
</div>
</div>

<!-- ── Modal: Nuevo Producto ── -->
<div class="modal-overlay" id="modalNuevo">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">📦 Registrar nuevo producto</span>
      <button class="modal-close" onclick="cerrarModal('modalNuevo')">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="_action" value="nuevo_producto">
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label">Nombre del producto *</label>
        <input type="text" name="nombre" class="form-control" required placeholder="Ej: Leche entera 1L">
      </div>
      <div class="form-row" style="gap:12px">
        <div class="form-group" style="flex:1;margin-bottom:12px">
          <label class="form-label">Categoría *</label>
          <select name="id_categoria" class="form-control" required>
            <option value="">Selecciona…</option>
            <?php foreach($cats as $c): ?>
            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="flex:1;margin-bottom:12px">
          <label class="form-label">Precio (COP) *</label>
          <input type="number" name="precio" class="form-control" required min="1" step="0.01" placeholder="3200">
        </div>
      </div>
      <div class="form-row" style="gap:12px">
        <div class="form-group" style="flex:1;margin-bottom:12px">
          <label class="form-label">Stock inicial</label>
          <input type="number" name="stock" class="form-control" min="0" value="0">
        </div>
        <div class="form-group" style="flex:1;margin-bottom:12px">
          <label class="form-label">Stock mínimo</label>
          <input type="number" name="stock_minimo" class="form-control" min="0" value="5">
        </div>
      </div>
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label">Fecha de vencimiento</label>
        <input type="date" name="vencimiento" class="form-control">
        <small style="color:var(--text-muted)">Si el producto vence pronto, se generará promoción automática.</small>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-secondary" onclick="cerrarModal('modalNuevo')">Cancelar</button>
        <button type="submit" class="btn-primary">💾 Guardar producto</button>
      </div>
    </form>
  </div>
</div>

<!-- ── Modal: Editar Producto ── -->
<div class="modal-overlay" id="modalEditar">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">✏️ Editar producto</span>
      <button class="modal-close" onclick="cerrarModal('modalEditar')">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="_action" value="editar_producto">
      <input type="hidden" name="id" id="edit_id">
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label">Código</label>
        <input type="text" id="edit_codigo" class="form-control" disabled style="opacity:.6">
      </div>
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label">Nombre del producto *</label>
        <input type="text" name="nombre" id="edit_nombre" class="form-control" required>
      </div>
      <div class="form-row" style="gap:12px">
        <div class="form-group" style="flex:1;margin-bottom:12px">
          <label class="form-label">Categoría *</label>
          <select name="id_categoria" id="edit_cat" class="form-control" required>
            <?php foreach($cats as $c): ?>
            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="flex:1;margin-bottom:12px">
          <label class="form-label">Precio (COP) *</label>
          <input type="number" name="precio" id="edit_precio" class="form-control" required min="1" step="0.01">
        </div>
      </div>
      <div class="form-row" style="gap:12px">
        <div class="form-group" style="flex:1;margin-bottom:12px">
          <label class="form-label">Stock</label>
          <input type="number" name="stock" id="edit_stock" class="form-control" min="0">
        </div>
        <div class="form-group" style="flex:1;margin-bottom:12px">
          <label class="form-label">Stock mínimo</label>
          <input type="number" name="stock_minimo" id="edit_stock_min" class="form-control" min="0">
        </div>
      </div>
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label">Fecha de vencimiento</label>
        <input type="date" name="vencimiento" id="edit_vencimiento" class="form-control">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-secondary" onclick="cerrarModal('modalEditar')">Cancelar</button>
        <button type="submit" class="btn-primary">💾 Actualizar producto</button>
      </div>
    </form>
  </div>
</div>

<script>
const se = <?= json_encode($stockEstado) ?>;
const COLMAP = { Vencido:'#E53535', Urgente:'#E53535', 'Por vencer':'#C17D10', 'Próximo':'#F5A623', Normal:'#1D9E75' };
new Chart(document.getElementById('chartStock'), {
  type: 'bar',
  data: {
    labels: se.map(r => r.estado),
    datasets: [{
      label: 'Unidades en stock',
      data: se.map(r => r.total),
      backgroundColor: se.map(r => COLMAP[r.estado] || '#1D9E75'),
      borderRadius: 8,
      borderSkipped: false,
    }]
  },
  options: {
    responsive: true,
    plugins: { legend:{ display:false } },
    scales: {
      y: { grid:{ color:'#E2DED6' }, title:{ display:true, text:'Unidades' } },
      x: { grid:{ display:false } }
    }
  }
});

function abrirModalNuevo() {
  document.getElementById('modalNuevo').classList.add('open');
}
function abrirModalEditar(prod) {
  document.getElementById('edit_id').value          = prod.id;
  document.getElementById('edit_codigo').value      = prod.codigo;
  document.getElementById('edit_nombre').value      = prod.nombre;
  document.getElementById('edit_cat').value         = prod.id_categoria;
  document.getElementById('edit_precio').value      = prod.precio;
  document.getElementById('edit_stock').value       = prod.stock;
  document.getElementById('edit_stock_min').value   = prod.stock_minimo;
  document.getElementById('edit_vencimiento').value = prod.vencimiento || '';
  document.getElementById('modalEditar').classList.add('open');
}
function cerrarModal(id) {
  document.getElementById(id).classList.remove('open');
}
// Cerrar al hacer clic fuera del modal
document.querySelectorAll('.modal-overlay').forEach(el => {
  el.addEventListener('click', e => { if (e.target === el) el.classList.remove('open'); });
});
</script>
<?php renderFoot(); ?>
