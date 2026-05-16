<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/layout.php';

// KPIs del mes (consolidado en una sola query eficiente)
$kpiMes = queryOne("
    SELECT
        COALESCE(SUM(total),0)                          AS ventas_mes,
        COUNT(*)                                        AS total_v,
        SUM(CASE WHEN con_promo=1 THEN 1 ELSE 0 END)   AS con_promo_mes
    FROM ventas
    WHERE MONTH(fecha)=MONTH(NOW()) AND YEAR(fecha)=YEAR(NOW())");
$ventasMes   = (float)($kpiMes['ventas_mes'] ?? 0);
$ventasMesN  = (int)($kpiMes['total_v']    ?? 0);
$conPromoMes = (int)($kpiMes['con_promo_mes'] ?? 0);
$ticketProm  = $ventasMesN > 0 ? $ventasMes / $ventasMesN : 0;

// Ventas por día del mes
$ventasDia = query("
    SELECT DATE(fecha) AS dia, SUM(total) AS total, COUNT(*) AS num
    FROM ventas
    WHERE MONTH(fecha)=MONTH(NOW()) AND YEAR(fecha)=YEAR(NOW())
    GROUP BY DATE(fecha) ORDER BY dia ASC");

// Top 5 productos más vendidos (por detalle)
$topProd = query("
    SELECT p.nombre, SUM(dv.cantidad) AS unidades, SUM(dv.subtotal) AS total_venta
    FROM detalle_ventas dv
    JOIN productos p ON p.id = dv.id_producto
    GROUP BY p.id, p.nombre ORDER BY unidades DESC LIMIT 5");

// Ventas por método de pago (mes)
$metodos = query("
    SELECT metodo_pago, COUNT(*) AS n, SUM(total) AS total
    FROM ventas WHERE MONTH(fecha)=MONTH(NOW()) AND YEAR(fecha)=YEAR(NOW())
    GROUP BY metodo_pago ORDER BY total DESC");

// Categorías más vendidas
$cats = query("
    SELECT c.nombre AS categoria, SUM(dv.subtotal) AS total
    FROM detalle_ventas dv
    JOIN productos p ON p.id=dv.id_producto
    JOIN categorias c ON c.id=p.id_categoria
    GROUP BY c.nombre ORDER BY total DESC");

renderHead('Reportes');
?>
<div class="app-shell">
<?php renderSidebar(); ?>
<div class="main-wrapper">
<?php renderTopbar('Reportes', 'Análisis del mes · ' . date('F Y')); ?>
<div class="page-body fade-up">

  <!-- KPIs mes -->
  <div class="kpi-grid">
    <div class="metric-card" style="--card-accent:var(--primary)">
      <span class="metric-icon">📅</span>
      <div class="metric-label">Ventas del mes</div>
      <div class="metric-value" style="color:var(--primary);font-size:22px"><?= fmtCOP((float)$ventasMes) ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--text)">
      <span class="metric-icon">🧾</span>
      <div class="metric-label">Transacciones</div>
      <div class="metric-value"><?= $ventasMesN ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--accent)">
      <span class="metric-icon">🎫</span>
      <div class="metric-label">Ticket promedio</div>
      <div class="metric-value" style="font-size:22px"><?= fmtCOP($ticketProm) ?></div>
    </div>
    <div class="metric-card" style="--card-accent:var(--accent)">
      <span class="metric-icon">🏷️</span>
      <div class="metric-label">Ventas con promo</div>
      <div class="metric-value" style="color:var(--accent)"><?= $conPromoMes ?></div>
    </div>
  </div>

  <!-- Línea de ventas por día -->
  <div class="surface">
    <div class="surface-header">
      <span>📈</span>
      <span class="surface-title">Evolución de ventas — <?= date('F Y') ?></span>
    </div>
    <div class="chart-wrap">
      <canvas id="chartLinea" height="80"></canvas>
    </div>
  </div>

  <div class="grid-2">
    <!-- Top productos -->
    <div class="surface">
      <div class="surface-header">
        <span>🏆</span>
        <span class="surface-title">Top 5 productos más vendidos</span>
      </div>
      <?php if ($topProd): ?>
      <div class="surface-body">
        <canvas id="chartTop" height="200"></canvas>
      </div>
      <div class="table-scroll">
        <table class="dt">
          <thead><tr><th>#</th><th>Producto</th><th>Unidades</th><th>Total</th></tr></thead>
          <tbody>
          <?php foreach ($topProd as $i => $r): ?>
            <tr>
              <td style="font-weight:800;color:var(--primary)"><?= $i+1 ?></td>
              <td><?= htmlspecialchars($r['nombre']) ?></td>
              <td><?= $r['unidades'] ?></td>
              <td><?= fmtCOP((float)$r['total_venta']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
        <div class="surface-body" style="color:var(--text-muted);text-align:center;padding:32px">Sin datos de detalle de ventas</div>
      <?php endif; ?>
    </div>

    <!-- Métodos de pago + categorías -->
    <div>
      <div class="surface">
        <div class="surface-header">
          <span>💳</span>
          <span class="surface-title">Métodos de pago</span>
        </div>
        <div class="surface-body">
          <canvas id="chartMetodos" height="160"></canvas>
        </div>
        <div class="table-scroll">
          <table class="dt">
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

      <div class="surface">
        <div class="surface-header">
          <span>🗂️</span>
          <span class="surface-title">Ventas por categoría</span>
        </div>
        <div class="surface-body">
          <canvas id="chartCats" height="160"></canvas>
        </div>
      </div>
    </div>
  </div>

</div>
</div>
</div>

<script>
const COLORS = ['#1D9E75','#F5A623','#E53535','#9FE1CB','#FAC775','#B5D4F4','#C8DDA0'];

// Línea ventas por día
const vd = <?= json_encode($ventasDia) ?>;
new Chart(document.getElementById('chartLinea'), {
  type: 'line',
  data: {
    labels: vd.map(r => new Date(r.dia).toLocaleDateString('es-CO',{day:'numeric',month:'short'})),
    datasets: [{
      label: 'Ventas ($)',
      data: vd.map(r => r.total),
      borderColor: '#1D9E75',
      backgroundColor: 'rgba(29,158,117,.1)',
      borderWidth: 2.5,
      pointRadius: 4,
      pointBackgroundColor: '#1D9E75',
      fill: true,
      tension: .3,
    }]
  },
  options: {
    responsive: true,
    plugins: { legend:{display:false}, tooltip:{ callbacks:{ label: ctx => ' $'+Number(ctx.raw).toLocaleString('es-CO') } } },
    scales: {
      y: { grid:{color:'#E2DED6'}, ticks:{ callback: v => '$'+Number(v).toLocaleString('es-CO') } },
      x: { grid:{display:false} }
    }
  }
});

// Top productos
const tp = <?= json_encode($topProd) ?>;
if (tp.length) new Chart(document.getElementById('chartTop'), {
  type: 'bar',
  data: {
    labels: tp.map(r => r.nombre.substring(0,20)),
    datasets: [{ label:'Unidades', data: tp.map(r=>r.unidades), backgroundColor:'#1D9E75', borderRadius:6, borderSkipped:false }]
  },
  options: { responsive:true, plugins:{legend:{display:false}}, scales:{y:{grid:{color:'#E2DED6'}},x:{grid:{display:false}}} }
});

// Métodos
const md = <?= json_encode($metodos) ?>;
new Chart(document.getElementById('chartMetodos'), {
  type: 'doughnut',
  data: {
    labels: md.map(m=>m.metodo_pago),
    datasets: [{ data:md.map(m=>m.n), backgroundColor:COLORS, borderWidth:3, borderColor:'#fff' }]
  },
  options: { responsive:true, cutout:'60%', plugins:{ legend:{ position:'right', labels:{boxWidth:10,font:{size:11}} } } }
});

// Categorías
const ca = <?= json_encode($cats) ?>;
new Chart(document.getElementById('chartCats'), {
  type: 'bar',
  data: {
    labels: ca.map(c=>c.categoria),
    datasets: [{ label:'Total ($)', data:ca.map(c=>c.total), backgroundColor:COLORS, borderRadius:6, borderSkipped:false }]
  },
  options: {
    indexAxis:'y',
    responsive:true,
    plugins:{ legend:{display:false}, tooltip:{ callbacks:{ label: ctx => ' $'+Number(ctx.raw).toLocaleString('es-CO') } } },
    scales:{ x:{ grid:{color:'#E2DED6'}, ticks:{ callback:v=>'$'+Number(v).toLocaleString('es-CO') } }, y:{grid:{display:false}} }
  }
});
</script>
<?php renderFoot(); ?>
