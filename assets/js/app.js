const state = {
  q: '',
  material: 'todos',
  tipo: 'todos',
  soloRojo: false,
  codigoPromo: '',
  productos: [],
  carrito: null
};

const el = {
  kpiTotal: document.getElementById('kpiTotal'),
  kpiRojo: document.getElementById('kpiRojo'),
  kpiAgotados: document.getElementById('kpiAgotados'),
  kpiFaltantes: document.getElementById('kpiFaltantes'),
  buscarInput: document.getElementById('buscarInput'),
  materialSelect: document.getElementById('materialSelect'),
  tipoSelect: document.getElementById('tipoSelect'),
  soloRojoCheck: document.getElementById('soloRojoCheck'),
  productosGrid: document.getElementById('productosGrid'),
  cartItems: document.getElementById('cartItems'),
  promoInput: document.getElementById('promoInput'),
  aplicarPromoBtn: document.getElementById('aplicarPromoBtn'),
  promoEstado: document.getElementById('promoEstado'),
  cartSubtotal: document.getElementById('cartSubtotal'),
  cartRebajas: document.getElementById('cartRebajas'),
  cartPromoDesc: document.getElementById('cartPromoDesc'),
  cartTotal: document.getElementById('cartTotal'),
  clienteNombre: document.getElementById('clienteNombre'),
  clienteTelefono: document.getElementById('clienteTelefono'),
  checkoutBtn: document.getElementById('checkoutBtn'),
  clearCartBtn: document.getElementById('clearCartBtn'),
  toast: document.getElementById('toast'),
  modalBackdrop: document.getElementById('modalBackdrop'),
  modalTitle: document.getElementById('modalTitle'),
  modalBody: document.getElementById('modalBody'),
  modalConfirm: document.getElementById('modalConfirm'),
  modalCancel: document.getElementById('modalCancel')
};

let modalCallback = null;

function fmtMoney(val) {
  return new Intl.NumberFormat('es-CO', {
    style: 'currency',
    currency: 'COP',
    maximumFractionDigits: 0
  }).format(Number(val || 0));
}

function showToast(msg, isError = false) {
  el.toast.textContent = msg;
  el.toast.className = 'toast show' + (isError ? ' error' : '');
  clearTimeout(showToast._t);
  showToast._t = setTimeout(() => {
    el.toast.className = 'toast';
  }, 3200);
}

function openModal(title, htmlContent, onConfirm) {
  el.modalTitle.textContent = title;
  el.modalBody.innerHTML = htmlContent;
  modalCallback = onConfirm;
  el.modalBackdrop.classList.add('open');
}

function closeModal() {
  el.modalBackdrop.classList.remove('open');
  modalCallback = null;
}

el.modalCancel.addEventListener('click', closeModal);
el.modalBackdrop.addEventListener('click', (e) => {
  if (e.target === el.modalBackdrop) closeModal();
});
el.modalConfirm.addEventListener('click', async () => {
  if (typeof modalCallback === 'function') {
    await modalCallback();
  }
});

async function cargarInventario() {
  const params = new URLSearchParams({
    q: state.q,
    material: state.material,
    tipo: state.tipo,
    solo_rojo: state.soloRojo ? '1' : '0'
  });

  const res = await fetch(`api/productos.php?${params.toString()}`);
  const data = await res.json();
  if (!data.ok) {
    showToast(data.error || 'Error al cargar inventario', true);
    return;
  }

  state.productos = data.data || [];
  el.kpiTotal.textContent = data.resumen.total_referencias;
  el.kpiRojo.textContent = data.resumen.en_alerta_roja_menor_5;
  el.kpiAgotados.textContent = data.resumen.agotados;
  el.kpiFaltantes.textContent = data.resumen.unidades_faltantes_objetivo;

  renderProductos();
}

function renderProductos() {
  if (!state.productos.length) {
    el.productosGrid.innerHTML = '<p>No hay productos que coincidan con el filtro.</p>';
    return;
  }

  el.productosGrid.innerHTML = state.productos.map((p) => {
    const rojoClass = p.alerta_roja ? 'alerta-roja' : '';
    const badgeHtml = p.alerta_roja
      ? `<span class="badge badge-rojo">${p.estado_texto}</span>`
      : `<span class="badge badge-ok">Disponible</span>`;

    const promoBadge = p.descuento_porcentaje > 0
      ? `<span class="badge badge-promo">-${p.descuento_porcentaje}% rebaja</span>`
      : '';

    const disminucionText = p.ultima_disminucion
      ? '<div style="color:#a61b1b;font-weight:600;font-size:0.78rem;margin-top:4px;">Alarma: última operación disminuyó el stock</div>'
      : '';

    const precioHtml = p.descuento_porcentaje > 0
      ? `<span class="precio-final">${fmtMoney(p.precio_final)}</span><span class="precio-tachado">${fmtMoney(p.precio_venta)}</span>`
      : `<span class="precio-final">${fmtMoney(p.precio_venta)}</span>`;

    return `
      <article class="prod-card ${rojoClass}">
        <div>
          <div class="prod-top">
            <div>
              <div class="sku">${p.sku}</div>
              <h3 class="prod-title">${p.nombre}</h3>
            </div>
            ${badgeHtml}
          </div>

          <div class="meta-tags" style="margin-top:8px;">
            <span>${p.tipo_producto}</span>
            <span>${p.material}</span>
            ${promoBadge}
          </div>

          <div class="stock-box" style="margin-top:10px;">
            <div><strong>Hay:</strong> ${p.stock_actual} und.</div>
            <div><strong>Faltan (obj):</strong> ${p.faltante_objetivo} und.</div>
            <div><strong>Mínimo alerta:</strong> &lt; ${p.stock_minimo}</div>
            <div><strong>Objetivo:</strong> ${p.stock_objetivo} und.</div>
          </div>
          ${disminucionText}

          <div class="precios-box" style="margin-top:10px;">
            <span>Venta:</span>
            <div>${precioHtml}</div>
          </div>

          <div class="proveedor-info">
            <strong>Proveedor:</strong> ${p.proveedor.nombre}
            ${p.proveedor.telefono ? ` · Tel: ${p.proveedor.telefono}` : ''}
          </div>
        </div>

        <div class="card-actions">
          <button class="btn-primary btn-sm" onclick="accionCarrito('add', ${p.id})" ${p.stock_actual <= 0 ? 'disabled' : ''}>
            + Carrito
          </button>
          <button class="btn-secondary btn-sm" onclick="abrirModalMovimiento(${p.id})">
            Stock / Alarma
          </button>
          <button class="btn-secondary btn-sm" onclick="abrirModalPrecio(${p.id})">
            Precio
          </button>
        </div>
      </article>
    `;
  }).join('');
}

async function cargarCarrito() {
  const params = new URLSearchParams();
  if (state.codigoPromo) params.set('codigo_promo', state.codigoPromo);

  const res = await fetch(`api/carrito.php?${params.toString()}`);
  const data = await res.json();
  if (!data.ok) {
    showToast(data.error || 'Error al cargar carrito', true);
    return;
  }
  renderCarrito(data.carrito);
}

function renderCarrito(cart) {
  state.carrito = cart;
  const items = cart.items || [];

  if (!items.length) {
    el.cartItems.innerHTML = '<p style="color:var(--muted);font-size:0.88rem;">El carrito está vacío. Agrega accesorios desde el almacén.</p>';
  } else {
    el.cartItems.innerHTML = items.map((it) => `
      <div class="cart-item">
        <div class="cart-item-top">
          <span>${it.nombre}</span>
          <span>${fmtMoney(it.subtotal_final)}</span>
        </div>
        <div style="font-size:0.78rem;color:var(--muted);margin-top:2px;">
          ${fmtMoney(it.precio_unitario)} c/u
          ${it.descuento_porcentaje > 0 ? ` · Rebaja ${it.descuento_porcentaje}\%` : ''} ${it.descuento_promo > 0 ? ` · Promo -${fmtMoney(it.descuento_promo)}` : ''}
        </div>
        <div class="qty-controls">
          <button class="btn-secondary btn-sm" onclick="accionCarrito('decrement', ${it.producto_id})">-</button>
          <span class="qty-num">${it.cantidad}</span>
          <button class="btn-secondary btn-sm" onclick="accionCarrito('increment', ${it.producto_id})">+</button>
          <button class="btn-danger btn-sm" style="margin-left:auto;" onclick="accionCarrito('remove', ${it.producto_id})">Quitar</button>
        </div>
      </div>
    `).join('');
  }

  el.cartSubtotal.textContent = fmtMoney(cart.subtotal);
  el.cartRebajas.textContent = `-${fmtMoney(cart.descuento_rebajas)}`;
  el.cartPromoDesc.textContent = `-${fmtMoney(cart.descuento_promocion)}`;
  el.cartTotal.textContent = fmtMoney(cart.total);

  if (cart.promocion && cart.promocion.codigo_ingresado) {
    if (cart.promocion.aplicada) {
      el.promoEstado.style.color = '#186a3b';
      el.promoEstado.textContent = `Promoción activa: ${cart.promocion.nombre}`;
    } else if (cart.promocion.valida) {
      el.promoEstado.style.color = '#754e16';
      el.promoEstado.textContent = `Código válido (${cart.promocion.nombre}), pero no aplica a las cantidades actuales.`;
    } else {
      el.promoEstado.style.color = '#a61b1b';
      el.promoEstado.textContent = 'Código promocional no válido o vencido.';
    }
  } else {
    el.promoEstado.textContent = 'Prueba el código AMBAR10 (10% extra).';
  }
}

async function accionCarrito(accion, productoId = null) {
  const payload = { accion };
  if (productoId) payload.producto_id = productoId;
  if (state.codigoPromo) payload.codigo_promo = state.codigoPromo;

  const res = await fetch('api/carrito.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  });
  const data = await res.json();
  if (!data.ok) {
    showToast(data.error || 'No se pudo actualizar el carrito', true);
    return;
  }
  renderCarrito(data.carrito);
}

function abrirModalMovimiento(productoId) {
  const p = state.productos.find((x) => x.id === productoId);
  if (!p) return;

  openModal(
    `Movimiento de stock · ${p.nombre}`,
    `
      <div class="modal-grid">
        <div style="font-size:0.85rem;color:var(--muted);">Stock actual: <strong>${p.stock_actual}</strong> (Alerta roja &lt; 5)</div>
        <select id="movTipo">
          <option value="ENTRADA">ENTRADA (Llegada de pedido / compra)</option>
          <option value="SALIDA">SALIDA (Disminución / despacho)</option>
          <option value="AJUSTE">AJUSTE (Establecer stock exacto)</option>
        </select>
        <input id="movCantidad" type="number" min="0" value="1" placeholder="Cantidad" />
        <input id="movMotivo" type="text" placeholder="Motivo (ej. Pedido proveedor, venta, conteo)" />
      </div>
    `,
    async () => {
      const tipo = document.getElementById('movTipo').value;
      const cantidad = parseInt(document.getElementById('movCantidad').value, 10);
      const motivo = document.getElementById('movMotivo').value.trim();

      const res = await fetch('api/movimiento.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ producto_id: p.id, tipo_movimiento: tipo, cantidad, motivo })
      });
      const data = await res.json();
      if (!data.ok) {
        showToast(data.error || 'Error al registrar movimiento', true);
        return;
      }
      closeModal();
      showToast(data.mensaje);
      await cargarInventario();
      await cargarCarrito();
    }
  );
}

function abrirModalPrecio(productoId) {
  const p = state.productos.find((x) => x.id === productoId);
  if (!p) return;

  openModal(
    `Actualizar precio · ${p.nombre}`,
    `
      <div class="modal-grid">
        <label style="font-size:0.82rem;">Precio costo (actual: ${fmtMoney(p.precio_costo)})</label>
        <input id="precioCostoInput" type="number" step="100" value="${p.precio_costo}" />
        <label style="font-size:0.82rem;">Precio venta (actual: ${fmtMoney(p.precio_venta)})</label>
        <input id="precioVentaInput" type="number" step="100" value="${p.precio_venta}" />
        <label style="font-size:0.82rem;">Rebaja directa (%)</label>
        <input id="descuentoInput" type="number" step="0.5" min="0" max="100" value="${p.descuento_porcentaje}" />
        <input id="motivoPrecioInput" type="text" placeholder="Motivo del cambio (ej. Ajuste proveedor)" />
      </div>
    `,
    async () => {
      const precio_costo = parseFloat(document.getElementById('precioCostoInput').value);
      const precio_venta = parseFloat(document.getElementById('precioVentaInput').value);
      const descuento_porcentaje = parseFloat(document.getElementById('descuentoInput').value);
      const motivo_precio = document.getElementById('motivoPrecioInput').value.trim();

      const res = await fetch('api/movimiento.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          producto_id: p.id,
          precio_costo,
          precio_venta,
          descuento_porcentaje,
          motivo_precio
        })
      });
      const data = await res.json();
      if (!data.ok) {
        showToast(data.error || 'Error al actualizar precio', true);
        return;
      }
      closeModal();
      showToast('Precio actualizado e historial guardado.');
      await cargarInventario();
      await cargarCarrito();
    }
  );
}

el.buscarInput.addEventListener('input', (e) => {
  state.q = e.target.value.trim();
  cargarInventario();
});
el.materialSelect.addEventListener('change', (e) => {
  state.material = e.target.value;
  cargarInventario();
});
el.tipoSelect.addEventListener('change', (e) => {
  state.tipo = e.target.value;
  cargarInventario();
});
el.soloRojoCheck.addEventListener('change', (e) => {
  state.soloRojo = e.target.checked;
  cargarInventario();
});

el.aplicarPromoBtn.addEventListener('click', () => {
  state.codigoPromo = el.promoInput.value.trim();
  cargarCarrito();
});

el.clearCartBtn.addEventListener('click', () => accionCarrito('clear'));

el.checkoutBtn.addEventListener('click', async () => {
  const cliente_nombre = el.clienteNombre.value.trim() || 'Cliente Mostrador';
  const cliente_telefono = el.clienteTelefono.value.trim();

  const res = await fetch('api/carrito.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      accion: 'checkout',
      cliente_nombre,
      cliente_telefono,
      codigo_promo: state.codigoPromo
    })
  });
  const data = await res.json();
  if (!data.ok) {
    showToast(data.error || 'No se pudo confirmar el pedido', true);
    return;
  }

  el.clienteNombre.value = '';
  el.clienteTelefono.value = '';
  showToast(data.mensaje);
  await cargarInventario();
  renderCarrito(data.carrito);
});

(async function init() {
  await Promise.all([cargarInventario(), cargarCarrito()]);
})();