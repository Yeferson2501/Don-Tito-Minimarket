<?php
session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/layout.php';

// ─── Datos ──────────────────────────────────────────────────────
$totalProductos = queryOne("SELECT COUNT(*) AS n FROM productos WHERE activo=1")['n'] ?? 0;
$porVencer      = queryOne("SELECT COUNT(*) AS n FROM v_proximos_vencer WHERE dias_restantes <= 7")['n'] ?? 0;
$ventasHoy      = queryOne("SELECT COALESCE(SUM(total),0) AS t FROM ventas WHERE DATE(fecha)=CURDATE()")['t'] ?? 0;
$promosActivas  = queryOne("SELECT COUNT(*) AS n FROM promociones WHERE activo=1")['n'] ?? 0;

// Próximos a vencer (top 8)
$proximos = query("SELECT nombre, categoria, stock, vencimiento, dias_restantes, estado
                   FROM v_proximos_vencer WHERE dias_restantes <= 7 LIMIT 8");

// Stock por categoría para donut
$catStock = query("SELECT c.nombre AS categoria, SUM(p.stock) AS total
                   FROM productos p JOIN categorias c ON c.id=p.id_categoria
                   WHERE p.activo=1 GROUP BY c.nombre ORDER BY total DESC");

// Ventas últimos 7 días para gráfico
$ventas7 = query("SELECT DATE(fecha) AS dia, SUM(total) AS total, COUNT(*) AS num
                  FROM ventas
                  WHERE fecha >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                  GROUP BY DATE(fecha) ORDER BY dia ASC");

renderHead('Dashboard');
?>
<div class="app-shell">
<?php renderSidebar(); ?>
<div class="main-wrapper">
<?php
$diasES  = ['Domingo','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'];
$mesesES = ['','Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
$fechaHoy = $diasES[date('w')] . ', ' . date('j') . ' de ' . $mesesES[(int)date('n')] . ' de ' . date('Y');
renderTopbar('Dashboard', '📅 ' . $fechaHoy);
?>
<div class="page-body fade-up">

  <!-- KPIs -->
  <div class="kpi-grid">
    <div class="metric-card" style="--card-accent:var(--primary)">
      <span class="metric-icon">📦</span>
      <div class="metric-label">Total productos</div>
      <div class="metric-value"><?= $totalProductos ?></div>
      <div class="metric-sub up">↑ activos en inventario</div>
    </div>
    <div class="metric-card" style="--card-accent:var(--danger)">
      <span class="metric-icon">⚠️</span>
      <div class="metric-label">Por vencer (7 días)</div>
      <div class="metric-value" style="color:var(--danger)"><?= $porVencer ?></div>
      <div class="metric-sub down">Requieren promoción</div>
    </div>
    <div class="metric-card" style="--card-accent:var(--accent)">
      <span class="metric-icon">💰</span>
      <div class="metric-label">Ventas del día</div>
      <div class="metric-value" style="color:var(--primary)"><?= fmtCOP((float)$ventasHoy) ?></div>
      <div class="metric-sub up">↑ Total acumulado hoy</div>
    </div>
    <div class="metric-card" style="--card-accent:var(--accent)">
      <span class="metric-icon">🏷️</span>
      <div class="metric-label">Promociones IA activas</div>
      <div class="metric-value" style="color:var(--accent)"><?= $promosActivas ?></div>
      <div class="metric-sub warn">Generadas automáticamente</div>
    </div>
  </div>

  <!-- Ventas 7 días -->
  <div class="surface" style="margin-bottom:20px">
    <div class="surface-header">
      <span>📈</span>
      <span class="surface-title">Ventas últimos 7 días</span>
      <span class="badge badge-success" style="margin-left:auto">Semana actual</span>
    </div>
    <div class="chart-wrap">
      <canvas id="chartVentas" height="90"></canvas>
    </div>
  </div>

  <!-- Tabla próximos + donut -->
  <div class="col-8-4">
    <div class="surface">
      <div class="surface-header">
        <span>⏰</span>
        <span class="surface-title">Próximos a vencer</span>
        <span class="badge badge-warning" style="margin-left:auto"><?= $porVencer ?> productos</span>
      </div>
      <div class="table-scroll">
        <table class="dt">
          <thead>
            <tr>
              <th>Producto</th><th>Categoría</th><th>Stock</th>
              <th>Vence</th><th>Estado</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($proximos as $r):
            $cls = in_array($r['estado'], ['Vencido','Urgente']) ? 'row-danger' : (($r['estado'] === 'Por vencer') ? 'row-warning' : '');
          ?>
            <tr class="<?= $cls ?>">
              <td><strong><?= htmlspecialchars($r['nombre']) ?></strong></td>
              <td><?= htmlspecialchars($r['categoria']) ?></td>
              <td><?= $r['stock'] ?></td>
              <td><?= date('d/m/Y', strtotime($r['vencimiento'])) ?></td>
              <td><span class="badge <?= estadoBadge($r['estado']) ?>"><?= $r['estado'] ?></span></td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($proximos)): ?>
            <tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:24px">✅ Sin productos próximos a vencer</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="surface">
      <div class="surface-header">
        <span>🍩</span>
        <span class="surface-title">Stock por categoría</span>
      </div>
      <div class="chart-wrap" style="padding:20px">
        <canvas id="chartDonut" height="200"></canvas>
      </div>
    </div>
  </div>

</div><!-- /page-body -->
</div><!-- /main-wrapper -->
</div><!-- /app-shell -->

<script>
const COLORS = ['#1D9E75','#F5A623','#E53535','#9FE1CB','#FAC775','#B5D4F4','#C8DDA0','#E8C4F0'];

// ── Bar chart ventas 7d
const v7data = <?= json_encode($ventas7) ?>;
const v7labels = v7data.map(r => {
  const d = new Date(r.dia);
  return d.toLocaleDateString('es-CO', {weekday:'short', day:'numeric'});
});
new Chart(document.getElementById('chartVentas'), {
  type: 'bar',
  data: {
    labels: v7labels,
    datasets: [{
      label: 'Ventas ($)',
      data: v7data.map(r => r.total),
      backgroundColor: 'rgba(29,158,117,.8)',
      borderRadius: 8,
      borderSkipped: false,
    }]
  },
  options: {
    responsive: true,
    plugins: {
      legend: { display: false },
      tooltip: { callbacks: {
        label: ctx => ' $' + Number(ctx.raw).toLocaleString('es-CO')
      }}
    },
    scales: {
      y: { grid: { color:'#E2DED6' }, ticks: { callback: v => '$' + Number(v).toLocaleString('es-CO') } },
      x: { grid: { display: false } }
    }
  }
});

// ── Donut categorías
const catData = <?= json_encode($catStock) ?>;
new Chart(document.getElementById('chartDonut'), {
  type: 'doughnut',
  data: {
    labels: catData.map(r => r.categoria),
    datasets: [{
      data: catData.map(r => r.total),
      backgroundColor: COLORS,
      borderWidth: 3,
      borderColor: '#fff',
    }]
  },
  options: {
    responsive: true,
    cutout: '65%',
    plugins: {
      legend: { position:'bottom', labels:{ boxWidth:10, font:{size:11} } }
    }
  }
});
</script>
<?php renderFoot(); ?>
