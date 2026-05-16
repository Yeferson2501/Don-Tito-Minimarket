<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

// ── Procesar nueva venta (POST) ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['_action'] ?? '') === 'nueva_venta') {
    $metodo   = $_POST['metodo_pago'] ?? 'efectivo';
    $items    = $_POST['items']       ?? [];   // array de [id_producto, cantidad]
    $conPromo = 0;
    $total    = 0.0;
    $lineas   = [];

    foreach ($items as $item) {
        $idProd   = (int)($item['id_producto'] ?? 0);
        $cantidad = (int)($item['cantidad']     ?? 0);
        if (!$idProd || $cantidad < 1) continue;

        $prod = queryOne("SELECT id, precio, stock FROM productos WHERE id=? AND activo=1", [$idProd]);
        if (!$prod || $prod['stock'] < $cantidad) continue;

        // ¿Hay promo activa?
        $promo = queryOne(
            "SELECT descuento_pct, precio_promo FROM promociones
             WHERE id_producto=? AND activo=1 ORDER BY descuento_pct DESC LIMIT 1",
            [$idProd]
        );
        $desc     = $promo ? (float)$promo['descuento_pct'] : 0.0;
        $precUnit = $promo ? (float)$promo['precio_promo']  : (float)$prod['precio'];
        if ($desc > 0) $conPromo = 1;

        $subtotal = $cantidad * $precUnit;
        $total   += $subtotal;
        $lineas[] = ['id_producto' => $idProd, 'cantidad' => $cantidad, 'precio_unit' => (float)$prod['precio'], 'descuento_pct' => $desc];
    }

    if (!empty($lineas) && $total > 0) {
        $codigo = generarCodigoVenta();
        $lastId = 0;
        $ok = execute(
            "INSERT INTO ventas (codigo, id_usuario, total, metodo_pago, con_promo) VALUES (?,1,?,?,?)",
            [$codigo, $total, $metodo, $conPromo],
            $lastId
        );
        if ($ok && $lastId) {
            foreach ($lineas as $l) {
                execute(
                    "INSERT INTO detalle_ventas (id_venta, id_producto, cantidad, precio_unit, descuento_pct)
                     VALUES (?,?,?,?,?)",
                    [$lastId, $l['id_producto'], $l['cantidad'], $l['precio_unit'], $l['descuento_pct']]
                );
                // Reducir stock
                execute("UPDATE productos SET stock = stock - ? WHERE id=?", [$l['cantidad'], $l['id_producto']]);
            }
            $_SESSION['flash_ok'] = "Venta $codigo registrada por " . fmtCOP($total) . ".";
        } else {
            $_SESSION['flash_err'] = "Error al registrar la venta.";
        }
    } else {
        $_SESSION['flash_err'] = "Agrega al menos un producto válido con stock disponible.";
    }
    header('Location: ventas.php');
    exit;
}

// KPIs
$totalDia  = queryOne("SELECT COALESCE(SUM(total),0) AS t FROM ventas WHERE DATE(fecha)=CURDATE()")['t'] ?? 0;
$numVentas = queryOne("SELECT COUNT(*) AS n FROM ventas WHERE DATE(fecha)=CURDATE()")['n'] ?? 0;
$conPromo  = queryOne("SELECT COUNT(*) AS n FROM ventas WHERE con_promo=1 AND DATE(fecha)=CURDATE()")['n'] ?? 0;

// Ventas con detalle
$ventas = query("
    SELECT v.id, v.codigo, TIME_FORMAT(v.fecha,'%H:%i') AS hora, v.fecha,
           COUNT(dv.id) AS num_productos,
           v.total, v.con_promo, v.metodo_pago,
           COALESCE(u.nombre,'—') AS cajero
    FROM ventas v
    LEFT JOIN detalle_ventas dv ON dv.id_venta=v.id
    LEFT JOIN usuarios u ON u.id=v.id_usuario
    WHERE DATE(v.fecha) >= DATE_SUB(CURDATE(), INTERVAL 1 DAY)
    GROUP BY v.id, u.nombre
    ORDER BY v.fecha DESC
    LIMIT 50");

// Simple anomaly detection
$stats  = queryOne("SELECT AVG(total) AS media, STDDEV(total) AS std FROM ventas WHERE DATE(fecha)=CURDATE()");
$media  = (float)($stats['media'] ?? 0);
$std    = (float)($stats['std']   ?? 0);
$umbral = $media + 2 * $std;

$chartData = [];
foreach ($ventas as $v) {
    $chartData[] = [
        'codigo' => $v['codigo'],
        'total'  => (float)$v['total'],
        'anomal' => ($std > 0 && (float)$v['total'] > $umbral),
    ];
}

// Métodos de pago
$metodos = query("SELECT metodo_pago, COUNT(*) AS n, SUM(total) AS total
                  FROM ventas WHERE DATE(fecha)=CURDATE()
                  GROUP BY metodo_pago ORDER BY n DESC");

// Productos disponibles para el modal
$productosList = query("
    SELECT p.id, p.nombre, p.precio, p.stock,
           COALESCE(pr.precio_promo, p.precio) AS precio_promo,
           COALESCE(pr.descuento_pct, 0) AS descuento_pct
    FROM productos p
    LEFT JOIN promociones pr ON pr.id_producto=p.id AND pr.activo=1
    WHERE p.activo=1 AND p.stock > 0
    ORDER BY p.nombre
");

renderHead('Ventas');
?>
<div class="app-shell">
<?php renderSidebar(); ?>
<div class="main-wrapper">
<?php renderTopbar('Ventas del día', 'Transacciones y detección de anomalías',
  '<button class="btn-primary" onclick="abrirModalVenta()">+ Nueva venta</button>'); ?>
<div class="page-body fade-up">

<?php renderFlash(); ?>

  <!-- KPIs -->
  <div class="kpi-grid">
    <div class="metric-card" style="--card-accent:var(--primary)">
      <span class="metric-icon">💰</span>
      <div class="metric-label">Total del día</div>
      <div class="metric-value" style="color:var(--primary)"><?= fmtCOP((float)$totalDia) ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--text)">
      <span class="metric-icon">🧾</span>
      <div class="metric-label">Transacciones</div>
      <div class="metric-value"><?= $numVentas ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--accent)">
      <span class="metric-icon">🏷️</span>
      <div class="metric-label">Con descuento IA</div>
      <div class="metric-value" style="color:var(--accent)"><?= $conPromo ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--danger)">
      <span class="metric-icon">🤖</span>
      <div class="metric-label">Transacc. inusuales</div>
      <div class="metric-value" style="color:var(--danger)">
        <?= count(array_filter($chartData, fn($d)=>$d['anomal'])) ?>
      </div>
      <div class="metric-sub">Umbral: <?= fmtCOP($umbral) ?></div>
    </div>
  </div>

  <!-- Gráfico barras -->
  <div class="surface">
    <div class="surface-header">
      <span>📈</span>
      <span class="surface-title">Mapa de transacciones</span>
      <span class="badge badge-danger" style="margin-left:auto">🔴 Rojo = anomalía</span>
    </div>
    <div class="chart-wrap">
      <canvas id="chartVentas" height="90"></canvas>
    </div>
  </div>

  <div class="warn-strip">
    🤖 Las barras rojas indican transacciones cuyo total supera la media + 2 desviaciones estándar del día.
    Umbral actual: <strong><?= fmtCOP($umbral) ?></strong> · Media: <strong><?= fmtCOP($media) ?></strong>
  </div>

  <!-- Grid: tabla + métodos pago -->
  <div class="col-8-4" style="align-items:start">
    <div class="surface">
      <div class="surface-header">
        <span>📋</span>
        <span class="surface-title">Detalle de ventas</span>
      </div>
      <div class="table-scroll">
        <table class="dt">
          <thead>
            <tr>
              <th>ID</th><th>Hora</th><th>Cajero</th>
              <th># Prod.</th><th>Total</th><th>Método</th>
              <th>Promo</th><th>IA</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($ventas as $v):
            $anomal = $std > 0 && (float)$v['total'] > $umbral;
            $cls = $anomal ? 'row-danger' : '';
          ?>
            <tr class="<?= $cls ?>">
              <td><code style="font-size:12px"><?= htmlspecialchars($v['codigo']) ?></code></td>
              <td><?= $v['hora'] ?></td>
              <td style="color:var(--text-muted)"><?= htmlspecialchars($v['cajero']) ?></td>
              <td><?= $v['num_productos'] ?></td>
              <td><strong><?= fmtCOP((float)$v['total']) ?></strong></td>
              <td><span class="badge badge-neutral"><?= htmlspecialchars($v['metodo_pago']) ?></span></td>
              <td><?= $v['con_promo'] ? '✅ Sí' : '—' ?></td>
              <td>
                <?php if ($anomal): ?>
                  <span class="badge badge-danger">⚠ Inusual</span>
                <?php else: ?>
                  <span style="color:var(--text-muted)">Normal</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($ventas)): ?>
            <tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:32px">Sin ventas registradas hoy</td></tr>
          <?php endif; ?>
          </tbody>
          <?php if (!empty($ventas)): ?>
          <tfoot>
            <tr>
              <td colspan="4"><strong>TOTAL</strong></td>
              <td colspan="4"><strong><?= fmtCOP((float)$totalDia) ?></strong></td>
            </tr>
          </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </div>

    <div class="surface">
      <div class="surface-header">
        <span>💳</span>
        <span class="surface-title">Métodos de pago</span>
      </div>
      <div class="surface-body">
        <canvas id="chartMetodos" height="200"></canvas>
        <table class="dt" style="margin-top:16px">
          <thead><tr><th>Método</th><th>Trans.</th><th>Total</th></tr></thead>
          <tbody>
          <?php foreach ($metodos as $m): ?>
            <tr>
              <td><?= htmlspecialchars($m['metodo_pago']) ?></td>
              <td><?= $m['n'] ?></td>
              <td><?= fmtCOP((float)$m['total']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>
</div>
</div>

<!-- ── Modal: Nueva Venta ── -->
<div class="modal-overlay" id="modalVenta">
  <div class="modal" style="max-width:600px">
    <div class="modal-header">
      <span class="modal-title">🛒 Registrar nueva venta</span>
      <button class="modal-close" onclick="cerrarModal('modalVenta')">✕</button>
    </div>
    <form method="POST" id="formVenta">
      <input type="hidden" name="_action" value="nueva_venta">

      <div class="form-group" style="margin-bottom:14px">
        <label class="form-label">Método de pago</label>
        <select name="metodo_pago" class="form-control">
          <option value="efectivo">💵 Efectivo</option>
          <option value="nequi">📱 Nequi</option>
          <option value="daviplata">📱 Daviplata</option>
          <option value="tarjeta">💳 Tarjeta</option>
          <option value="otro">Otro</option>
        </select>
      </div>

      <label class="form-label">Productos</label>
      <div class="venta-items" id="ventaItems">
        <!-- Filas de producto se agregan con JS -->
      </div>
      <button type="button" class="btn-secondary" onclick="agregarItem()" style="margin-bottom:12px;width:100%">+ Agregar producto</button>

      <div class="venta-total-box">Total: <span id="ventaTotal">$0</span></div>

      <div class="modal-footer">
        <button type="button" class="btn-secondary" onclick="cerrarModal('modalVenta')">Cancelar</button>
        <button type="submit" class="btn-primary">✅ Confirmar venta</button>
      </div>
    </form>
  </div>
</div>

<script>
const cd = <?= json_encode(array_values($chartData)) ?>;
new Chart(document.getElementById('chartVentas'), {
  type: 'bar',
  data: {
    labels: cd.map(d => d.codigo),
    datasets: [{
      label: 'Total ($)',
      data: cd.map(d => d.total),
      backgroundColor: cd.map(d => d.anomal ? '#E53535' : '#1D9E75'),
      borderRadius: 7,
      borderSkipped: false,
    }]
  },
  options: {
    responsive: true,
    plugins: {
      legend: { display:false },
      tooltip: { callbacks: { label: ctx => ' $' + Number(ctx.raw).toLocaleString('es-CO') } }
    },
    scales: {
      y: { grid:{color:'#E2DED6'}, ticks:{ callback: v => '$'+Number(v).toLocaleString('es-CO') } },
      x: { grid:{display:false} }
    }
  }
});

const md = <?= json_encode(array_values($metodos)) ?>;
if (md.length) new Chart(document.getElementById('chartMetodos'), {
  type: 'doughnut',
  data: {
    labels: md.map(m => m.metodo_pago),
    datasets: [{
      data: md.map(m => m.n),
      backgroundColor: ['#1D9E75','#F5A623','#E53535','#B5D4F4','#C8DDA0'],
      borderWidth: 3, borderColor: '#fff',
    }]
  },
  options: {
    responsive: true,
    cutout: '60%',
    plugins: { legend: { position:'bottom', labels:{boxWidth:10,font:{size:11}} } }
  }
});

// ── Lógica del modal de ventas ──
const PRODUCTOS = <?= json_encode($productosList) ?>;
let itemCount = 0;

function abrirModalVenta() {
  document.getElementById('ventaItems').innerHTML = '';
  itemCount = 0;
  actualizarTotal();
  document.getElementById('modalVenta').classList.add('open');
  agregarItem();
}

function agregarItem() {
  const idx = itemCount++;
  const div = document.createElement('div');
  div.className = 'venta-item-row';
  div.id = 'item_' + idx;

  const sel = document.createElement('select');
  sel.name = `items[${idx}][id_producto]`;
  sel.className = 'form-control';
  sel.innerHTML = '<option value="">— Selecciona producto —</option>' +
    PRODUCTOS.map(p => {
      const label = p.descuento_pct > 0
        ? `${p.nombre} — ${fmtCOP(p.precio_promo)} (-${p.descuento_pct}%)`
        : `${p.nombre} — ${fmtCOP(p.precio)} [stock: ${p.stock}]`;
      return `<option value="${p.id}" data-precio="${p.precio_promo}" data-stock="${p.stock}">${label}</option>`;
    }).join('');
  sel.addEventListener('change', actualizarTotal);

  const cant = document.createElement('input');
  cant.type = 'number'; cant.min = '1'; cant.value = '1';
  cant.name = `items[${idx}][cantidad]`;
  cant.className = 'form-control';
  cant.placeholder = 'Cant.';
  cant.addEventListener('input', actualizarTotal);

  const btn = document.createElement('button');
  btn.type = 'button'; btn.textContent = '✕';
  btn.className = 'btn-secondary';
  btn.style = 'padding:6px 10px;color:var(--danger)';
  btn.onclick = () => { div.remove(); actualizarTotal(); };

  div.append(sel, cant, btn);
  document.getElementById('ventaItems').appendChild(div);
}

function actualizarTotal() {
  let total = 0;
  document.querySelectorAll('.venta-item-row').forEach(row => {
    const sel  = row.querySelector('select');
    const cant = parseInt(row.querySelector('input[type=number]').value) || 0;
    if (sel.value) {
      const opt   = sel.selectedOptions[0];
      const precio = parseFloat(opt.dataset.precio) || 0;
      total += precio * cant;
    }
  });
  document.getElementById('ventaTotal').textContent = '$' + total.toLocaleString('es-CO');
}

function fmtCOP(v) {
  return '$' + Number(v).toLocaleString('es-CO');
}

function cerrarModal(id) {
  document.getElementById(id).classList.remove('open');
}

document.querySelectorAll('.modal-overlay').forEach(el => {
  el.addEventListener('click', e => { if (e.target === el) el.classList.remove('open'); });
});
</script>
<?php renderFoot(); ?>
