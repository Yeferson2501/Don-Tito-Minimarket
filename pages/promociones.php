<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

// ── Crear promoción manual (POST) ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'crear_promo') {
    $idProd  = (int)($_POST['id_producto']  ?? 0);
    $desc    = (float)($_POST['descuento']  ?? 0);
    $vigHasta = trim($_POST['vigencia_hasta'] ?? '');

    if ($idProd && $desc > 0 && $desc <= 100) {
        $prod = queryOne("SELECT precio FROM productos WHERE id=? AND activo=1", [$idProd]);
        if ($prod) {
            $precioPromo = round((float)$prod['precio'] * (1 - $desc / 100), -1);
            // Desactivar promo previa si existe
            execute("UPDATE promociones SET activo=0 WHERE id_producto=? AND activo=1", [$idProd]);
            $ok = execute(
                "INSERT INTO promociones (id_producto, descuento_pct, precio_promo, motivo, generada_ia, vigencia_hasta)
                 VALUES (?, ?, ?, 'manual', 0, ?)",
                [$idProd, $desc, $precioPromo, $vigHasta ?: null]
            );
            $_SESSION['flash_ok'] = $ok ? "Promoción creada con -$desc% de descuento." : "Error al crear la promoción.";
        } else {
            $_SESSION['flash_err'] = "Producto no encontrado.";
        }
    } else {
        $_SESSION['flash_err'] = "Completa todos los campos correctamente.";
    }
    header('Location: promociones.php');
    exit;
}

// ── Desactivar promoción (POST) ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'desactivar_promo') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        execute("UPDATE promociones SET activo=0 WHERE id=?", [$id]);
        $_SESSION['flash_ok'] = "Promoción desactivada.";
    }
    header('Location: promociones.php');
    exit;
}

// Promociones activas con datos del producto
$promos = query("
    SELECT pr.id, p.codigo, p.nombre AS producto, c.nombre AS categoria,
           p.precio, p.stock, p.vencimiento,
           pr.descuento_pct AS descuento,
           pr.precio_promo, pr.generada_ia,
           DATEDIFF(p.vencimiento, CURDATE()) AS dias_venc
    FROM promociones pr
    JOIN productos p  ON p.id = pr.id_producto
    JOIN categorias c ON c.id = p.id_categoria
    WHERE pr.activo = 1 AND p.activo = 1
    ORDER BY dias_venc ASC");

// Productos SIN promo activa (para el modal)
$sinPromo = query("
    SELECT p.id, p.nombre, p.precio,
           DATEDIFF(p.vencimiento, CURDATE()) AS dias_venc
    FROM productos p
    WHERE p.activo=1
      AND p.id NOT IN (SELECT id_producto FROM promociones WHERE activo=1)
    ORDER BY p.nombre");

// KPIs
$totalPromos  = count($promos);
$urgentes     = count(array_filter($promos, fn($r) => (int)$r['dias_venc'] <= 2));
$proximas     = count(array_filter($promos, fn($r) => (int)$r['dias_venc'] > 2 && (int)$r['dias_venc'] <= 7));
$ahorroTotal  = array_sum(array_map(fn($r) => ((float)$r['precio'] - (float)$r['precio_promo']) * $r['stock'], $promos));

renderHead('Promociones IA');
?>
<div class="app-shell">
<?php renderSidebar(); ?>
<div class="main-wrapper">
<?php renderTopbar('Promociones IA', 'Descuentos automáticos por vencimiento',
  '<button class="btn-primary" onclick="abrirModalPromo()">+ Crear promoción</button>'); ?>
<div class="page-body fade-up">

<?php renderFlash(); ?>

  <!-- KPIs -->
  <div class="kpi-grid">
    <div class="metric-card" style="--card-accent:var(--accent)">
      <span class="metric-icon">🏷️</span>
      <div class="metric-label">Promociones activas</div>
      <div class="metric-value" style="color:var(--accent)"><?= $totalPromos ?></div>
      <div class="metric-sub warn">Generadas por IA</div>
    </div>
    <div class="metric-card" style="--card-accent:var(--primary)">
      <span class="metric-icon">💰</span>
      <div class="metric-label">Ahorro estimado total</div>
      <div class="metric-value" style="color:var(--primary);font-size:22px"><?= fmtCOP($ahorroTotal) ?></div>
      <div class="metric-sub">Si se vende todo el stock</div>
    </div>
    <div class="metric-card" style="--card-accent:var(--danger)">
      <span class="metric-icon">🔴</span>
      <div class="metric-label">Urgentes (≤2 días)</div>
      <div class="metric-value" style="color:var(--danger)"><?= $urgentes ?></div>
      <div class="metric-sub down">Acción inmediata</div>
    </div>
    <div class="metric-card" style="--card-accent:var(--warning)">
      <span class="metric-icon">🟡</span>
      <div class="metric-label">Próximos (≤7 días)</div>
      <div class="metric-value" style="color:var(--warning)"><?= $proximas ?></div>
      <div class="metric-sub warn">Monitorear</div>
    </div>
  </div>

  <div class="info-strip">
    🤖 El sistema aplica descuentos progresivos según días hasta vencimiento:
    <strong>≤1d → 30%</strong> · <strong>≤3d → 25%</strong> · <strong>≤7d → 20%</strong> · <strong>≤14d → 10%</strong> · <strong>vencido → 50%</strong>
  </div>

  <!-- Cards de promociones -->
  <?php if (empty($promos)): ?>
    <div class="surface">
      <div class="surface-body" style="text-align:center;padding:48px;color:var(--text-muted)">
        ✅ No hay promociones activas en este momento.
      </div>
    </div>
  <?php else: ?>
  <div class="promo-grid">
    <?php foreach ($promos as $r):
      $dias   = (int)$r['dias_venc'];
      $ahorro = (float)$r['precio'] - (float)$r['precio_promo'];
      if ($dias <= 2)       { $cls = 'urgente'; $badge = '<span class="badge badge-danger">🔴 Urgente</span>'; }
      elseif ($dias <= 7)   { $cls = 'pronto';  $badge = '<span class="badge badge-warning">🟡 Próximo</span>'; }
      else                  { $cls = 'activa';  $badge = '<span class="badge badge-success">🟢 Activa</span>'; }
    ?>
    <div class="promo-card <?= $cls ?>">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8px">
        <div class="promo-nombre"><?= htmlspecialchars($r['producto']) ?></div>
        <?= $badge ?>
      </div>
      <div class="promo-meta">
        📦 <?= $r['stock'] ?> unidades ·
        Vence <?= $r['vencimiento'] ? date('d/m/Y', strtotime($r['vencimiento'])) : '—' ?>
        · <?= htmlspecialchars($r['categoria']) ?>
      </div>
      <div class="promo-precios">
        <span class="promo-nuevo"><?= fmtCOP((float)$r['precio_promo']) ?></span>
        <span class="promo-orig"><?= fmtCOP((float)$r['precio']) ?></span>
        <span class="promo-pct">-<?= (int)$r['descuento'] ?>%</span>
      </div>
      <div class="promo-ahorro">
        💡 Ahorro estimado en stock:
        <strong><?= fmtCOP($ahorro * $r['stock']) ?></strong>
      </div>
      <div class="promo-ia-tag">
        🤖 <?= $r['generada_ia'] ? 'Generada automáticamente por IA' : 'Creada manualmente' ?>
        · <?= abs($dias) ?> días <?= $dias < 0 ? 'vencido' : 'restantes' ?>
      </div>
      <div style="margin-top:12px;text-align:right">
        <form method="POST" style="display:inline"
              onsubmit="return confirm('¿Desactivar esta promoción?')">
          <input type="hidden" name="_action" value="desactivar_promo">
          <input type="hidden" name="id" value="<?= $r['id'] ?>">
          <button type="submit" class="btn-secondary"
                  style="font-size:12px;padding:4px 10px;color:var(--danger)">
            🗑️ Desactivar
          </button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

</div>
</div>
</div>

<!-- ── Modal: Crear Promoción ── -->
<div class="modal-overlay" id="modalPromo">
  <div class="modal">
    <div class="modal-header">
      <span class="modal-title">🏷️ Crear promoción manual</span>
      <button class="modal-close" onclick="cerrarModal('modalPromo')">✕</button>
    </div>
    <?php if (empty($sinPromo)): ?>
      <p style="color:var(--text-muted);text-align:center;padding:24px">
        Todos los productos ya tienen una promoción activa.
      </p>
    <?php else: ?>
    <form method="POST">
      <input type="hidden" name="_action" value="crear_promo">
      <div class="form-group" style="margin-bottom:14px">
        <label class="form-label">Producto *</label>
        <select name="id_producto" class="form-control" required id="promoProductoSel"
                onchange="actualizarPrecioPromo()">
          <option value="">Selecciona un producto…</option>
          <?php foreach($sinPromo as $p): ?>
          <option value="<?= $p['id'] ?>"
                  data-precio="<?= $p['precio'] ?>"
                  data-venc="<?= htmlspecialchars($p['dias_venc'] ?? '') ?>">
            <?= htmlspecialchars($p['nombre']) ?> — <?= fmtCOP((float)$p['precio']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-row" style="gap:12px">
        <div class="form-group" style="flex:1;margin-bottom:14px">
          <label class="form-label">Descuento (%) *</label>
          <input type="number" name="descuento" id="promoDesc" class="form-control"
                 min="1" max="100" step="0.5" required placeholder="20"
                 oninput="actualizarPrecioPromo()">
        </div>
        <div class="form-group" style="flex:1;margin-bottom:14px">
          <label class="form-label">Precio con descuento</label>
          <div class="form-control" id="promoPrecioResult"
               style="background:var(--bg);font-weight:700;color:var(--primary)">—</div>
        </div>
      </div>
      <div class="form-group" style="margin-bottom:14px">
        <label class="form-label">Vigente hasta</label>
        <input type="date" name="vigencia_hasta" class="form-control">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-secondary" onclick="cerrarModal('modalPromo')">Cancelar</button>
        <button type="submit" class="btn-primary">💾 Crear promoción</button>
      </div>
    </form>
    <?php endif; ?>
  </div>
</div>

<script>
function abrirModalPromo() {
  document.getElementById('modalPromo').classList.add('open');
}
function cerrarModal(id) {
  document.getElementById(id).classList.remove('open');
}
function actualizarPrecioPromo() {
  const sel   = document.getElementById('promoProductoSel');
  const desc  = parseFloat(document.getElementById('promoDesc').value) || 0;
  const opt   = sel.selectedOptions[0];
  const res   = document.getElementById('promoPrecioResult');
  if (opt && opt.value && desc > 0) {
    const precio = parseFloat(opt.dataset.precio) || 0;
    const final  = precio * (1 - desc/100);
    res.textContent = '$' + Math.round(final).toLocaleString('es-CO');
  } else {
    res.textContent = '—';
  }
}
document.querySelectorAll('.modal-overlay').forEach(el => {
  el.addEventListener('click', e => { if (e.target === el) el.classList.remove('open'); });
});
</script>
<?php renderFoot(); ?>
