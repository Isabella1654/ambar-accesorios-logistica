<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Ámbar Accesorios · Panel Administrativo</title>
  <link rel="stylesheet" href="assets/css/styles.css" />
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand">
        <span class="admin-pill">Panel Administrativo · Logística &amp; Carrito</span>
        <h1>Ámbar Accesorios</h1>
        <p>Control de Almacén, Alertas (&lt; 5), Precios y Ventas · Oro laminado, Rodio, Plata y Complementos</p>
      </div>
      <div>
        <button id="nuevoProductoBtn" class="btn-gold" type="button">+ Nuevo producto</button>
      </div>
    </div>
  </header>

  <section class="kpi-grid" aria-label="Indicadores de logística">
    <div class="kpi-card">
      <div class="kpi-label">Referencias consultadas</div>
      <div class="kpi-value" id="kpiTotal">0</div>
    </div>
    <div class="kpi-card rojo">
      <div class="kpi-label">Alerta roja (&lt; 5 unidades)</div>
      <div class="kpi-value" id="kpiRojo">0</div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">Agotados (0 und.)</div>
      <div class="kpi-value" id="kpiAgotados">0</div>
    </div>
    <div class="kpi-card">
      <div class="kpi-label">Faltante para objetivo</div>
      <div class="kpi-value" id="kpiFaltantes">0</div>
    </div>
  </section>

  <main class="layout">
    <section class="panel" aria-label="Inventario y logística">
      <div class="filters">
        <input id="buscarInput" type="search" placeholder="Buscar accesorio, SKU o proveedor..." />

        <select id="materialSelect" aria-label="Filtrar por material">
          <option value="todos">Material: Todos</option>
          <option value="oro laminado">Oro laminado</option>
          <option value="rodio">Rodio</option>
          <option value="plata">Plata</option>
          <option value="complementos/otros">Complementos / otros</option>
        </select>

        <select id="tipoSelect" aria-label="Filtrar por tipo de accesorio">
          <option value="todos">Accesorio: Todos</option>
          <option value="areticos">Areticos</option>
          <option value="manillas">Manillas</option>
          <option value="cadenas">Cadenas</option>
          <option value="escapulario">Escapulario</option>
          <option value="bolsos">Bolsos</option>
          <option value="gafas">Gafas</option>
          <option value="relojes">Relojes</option>
          <option value="otro">Otro</option>
        </select>

        <label class="toggle-rojo">
          <input id="soloRojoCheck" type="checkbox" />
          Solo alerta roja (&lt; 5)
        </label>
      </div>

      <div id="productosGrid" class="productos-grid"></div>
    </section>

    <aside class="panel cart-panel" aria-label="Carrito de compras">
      <h2>Carrito de compras</h2>
      <div id="cartItems"></div>

      <div class="promo-row">
        <input id="promoInput" type="text" placeholder="Código promo (ej. AMBAR10)" />
        <button id="aplicarPromoBtn" class="btn-secondary btn-sm" type="button">Aplicar</button>
      </div>
      <div id="promoEstado" style="font-size:0.78rem;margin-bottom:8px;"></div>

      <div class="totales-box">
        <div class="totales-linea">
          <span>Subtotal</span>
          <span id="cartSubtotal">$0</span>
        </div>
        <div class="totales-linea">
          <span>Rebajas producto</span>
          <span id="cartRebajas">-$0</span>
        </div>
        <div class="totales-linea">
          <span>Descuento promoción</span>
          <span id="cartPromoDesc">-$0</span>
        </div>
        <div class="totales-final">
          <span>Total a pagar</span>
          <span id="cartTotal">$0</span>
        </div>
      </div>

      <div class="checkout-form">
        <input id="clienteNombre" type="text" placeholder="Nombre del cliente" />
        <input id="clienteTelefono" type="text" placeholder="Teléfono (opcional)" />
        <button id="checkoutBtn" class="btn-gold" type="button">Confirmar pedido y descontar stock</button>
        <button id="clearCartBtn" class="btn-secondary btn-sm" type="button">Vaciar carrito</button>
      </div>
    </aside>
  </main>

  <div id="modalBackdrop" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal">
      <h3 id="modalTitle"></h3>
      <div id="modalBody"></div>
      <div class="modal-footer">
        <button id="modalCancel" class="btn-secondary btn-sm" type="button">Cancelar</button>
        <button id="modalConfirm" class="btn-gold btn-sm" type="button">Guardar</button>
      </div>
    </div>
  </div>

  <div id="toast" class="toast" role="status"></div>

  <script src="assets/js/app.js"></script>
</body>
</html>