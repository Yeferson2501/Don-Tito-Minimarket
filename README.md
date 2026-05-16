# 🛒 Minimarket Don Tito — PHP + MySQL para XAMPP

Sistema de gestión de minimarket convertido de Python/Dash/PostgreSQL
a **PHP 8 + MySQL + XAMPP**, con diseño mejorado.

---

## ⚡ Instalación en XAMPP (5 pasos)

### 1. Copiar el proyecto
Copia la carpeta `don-tito/` dentro de:
```
C:\xampp\htdocs\don-tito\          (Windows)
/opt/lampp/htdocs/don-tito/        (Linux)
/Applications/XAMPP/htdocs/don-tito/ (macOS)
```

### 2. Iniciar XAMPP
Abre el Panel de Control de XAMPP y pon en marcha:
- ✅ **Apache**
- ✅ **MySQL**

### 3. Crear la base de datos
Abre tu navegador y ve a:
```
http://localhost/phpmyadmin
```
- Haz clic en **"Nueva"** (o "New") en el panel izquierdo.
- En la pestaña **SQL**, copia y pega todo el contenido del archivo `database.sql`.
- Haz clic en **"Continuar"** / **"Go"**.

### 4. Verificar la conexión (opcional)
Si tu MySQL tiene contraseña, edita `includes/db.php`:
```php
define('DB_PASS', 'tu_contraseña');
```

### 5. Abrir la aplicación
```
http://localhost/don-tito/
```

---

## 📁 Estructura
```
don-tito/
├── index.php                  ← Dashboard principal
├── database.sql               ← Script MySQL (crear BD aquí)
├── includes/
│   ├── db.php                 ← Conexión MySQL + helpers
│   └── layout.php             ← Sidebar, topbar, head/foot
├── pages/
│   ├── inventario.php         ← Inventario con filtros
│   ├── ventas.php             ← Ventas + detección anomalías
│   ├── promociones.php        ← Promociones IA por vencimiento
│   └── reportes.php           ← Reportes y gráficos del mes
└── assets/
    └── css/
        └── style.css          ← Design system completo
```

---

## 🔌 Configuración BD (`includes/db.php`)
| Parámetro | Por defecto XAMPP |
|-----------|-------------------|
| `DB_HOST` | `localhost`       |
| `DB_USER` | `root`            |
| `DB_PASS` | *(vacío)*         |
| `DB_NAME` | `minimarket_don_tito` |
| `DB_PORT` | `3306`            |

---

## ✨ Cambios respecto al original
| Original (Python/Dash) | Nueva versión (PHP/MySQL) |
|------------------------|--------------------------|
| Python + Dash + Plotly | PHP 8 + Chart.js         |
| PostgreSQL             | MySQL (XAMPP)            |
| Modelo IA (sklearn)    | Detección estadística (μ + 2σ) |
| Dependencias pip       | Sin dependencias externas |
| Servidor propio        | Apache (XAMPP)           |

> **Nota:** La detección de anomalías usa umbral estadístico (media + 2 desviaciones estándar)
> ya que PHP no incluye scikit-learn. Para producción se puede añadir una llamada a una API de IA.
