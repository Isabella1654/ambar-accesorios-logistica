const state = {
  q: '',
  material: 'todos',
  tipo: 'todos',
  soloRojo: false,
  codigoPromo: '',
  autenticado: false,
  usuario: null,
  productos: [],
  carrito: null
};

const el = {
  estadoSesionBadge: document.getElementById('estadoSesionBadge'),
  loginBtn: document.getElementById('loginBtn'),
  logoutBtn: document.getElementById('logoutBtn'),
  nuevoProductoBtn: document.getElementById('nuevoProductoBtn'),
  kpiTotal: document.getElementById('kpiTotal'),
  kpiUnidades: document.getElementById('kpiUnidades'),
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
  }, 3400);
}

function openModal(title, htmlContent, onConfirm, confirmText = 'Guardar') {
  el.modalTitle.textContent = title;
  el.modalBody.innerHTML = htmlContent;
  el.modalConfirm.textContent = confirmText;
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

function actualizarUIAuth() {
  if (state.autenticado) {
    el.estadoSesionBadge.textContent = `Propietaria: ${state.usuario || 'Andrea'} (Admin activo)`;
    el.loginBtn.style.display = 'none';
    el.logoutBtn.style.display = 'inline-block';
    el.nuevoProductoBtn.style.display = 'inline-block';
  } else {
    el.estadoSesionBadge.textContent = 'Modo Tienda / Invitado · Ingresa como Andrea para administrar';
    el.loginBtn.style.display = 'inline-block';
    el.logoutBtn.style.display = 'none';
    el.nuevoProductoBtn.style.display = 'none';
  }
  renderProductos();
}

function abrirModalLogin() {
  openModal(
    'Ingreso Administración · Ámbar Accesorios',
    `
      <div class="modal-grid">
        <div class="full">
          <label class="field-label">Usuario</label>
          <input id="loginUsuario" type="text" placeholder="Andrea" autocomplete="username" />
        </div>
        <div class="full">
          <label class="field-label">Contraseña</label>
          <input id="loginClave" type="password" placeholder="••••" autocomplete="current-password" />
        </div>
      </div>
    `,
    async () => {
      const usuario = document.getElementById('loginUsuario').value.trim();
      const clave = document.getElementById('loginClave').value.trim();

      const res = await fetch('api/auth.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ accion: 'login', usuario, clave })
      });
      const data = await res.json();
      if (!data.ok) {
        showToast(data.error || 'Credenciales inválidas', true);
        return;
      }

      state.autenticado = true;
      state.usuario = data.usuario;
      closeModal();
      actualizarUIAuth();
      showToast(`${data.mensaje} Hay ${el.kpiTotal.textContent} referencias en el catálogo.`);
    },
    'Ingresar'
  );
}

async function verificarSesion() {
  const res = await fetch('api/auth.php');
  const data = await res.json();
  state.autenticado = Boolean(data.autenticado);
  state.usuario = data.usuario || null;
  actualizarUIAuth();
}

el.loginBtn.addEventListener('click', abrirModalLogin);

el.logoutBtn.addEventListener('click', async () => {
  await fetch('api/auth.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ accion: 'logout' })
  });
  state.autenticado = false;
  state.usuario = null;
  actualizarUIAuth();
  showToast('Sesión de administración cerrada.');
});

el.nuevoProductoBtn.addEventListener('click', () => {
  if (!state.autenticado) {
    abrirModalLogin();
    return;
  }

  openModal(
    'Registrar nuevo accesorio · Andrea',
    `
      <div class="modal-grid">
        <div>
          <label class="field-label">SKU / Código</label>
          <input id="npSku" type="text" placeholder="Ej. AMB-CAD-008" />
        </div>
        <div>
          <label class="field-label">Tipo de accesorio</label>
          <select id="npTipo">
            <option value="areticos">Areticos</option>
            <option value="manillas">Manillas</option>
            <option value="cadenas">Cadenas</option>
            <option value="escapulario">Escapulario</option>
            <option value="bolsos">Bolsos</option>
            <option value="gafas">Gafas</option>
            <option value="relojes">Relojes</option>
            <option value="otro">Otro</option>
          </select>
        </div>
        <div class="full">
          <label class="field-label">Nombre del accesorio</label>
          <input id="npNombre" type="text" placeholder="Ej. Cadena tejido italiano 60cm" />
        </div>
        <div>
          <label class="field-label">Material</label>
          <select id="npMaterial">
            <option value="oro laminado">Oro laminado</option>
            <option value="rodio">Rodio</option>
            <option value="plata">Plata</option>
            <option value="complementos/otros">Complementos / otros</option>
          </select>
        </div>
        <div>
          <label class="field-label">Proveedor</label>
          <select id="npProveedor">
            <option value="1">Oro Laminado del Caribe</option>
            <option value="2">Platería & Rodio Premium</option>
            <option value="3">Distribuidora Rodio Fino</option>
            <option value="4">Complementos & Moda Mayorista</option>
          </select>
        </div>
        <div>
          <label class="field-label">Stock inicial (alerta roja &lt; 5)</label>
          <input id="npStock" type="number" min="0" value="5" />
        </div>
        <div>
          <label class="field-label">Stock objetivo</label>
          <input id="npObjetivo" type="number" min="1" value="12" />
        </div>
        <div>
          <label class="field-label">Precio costo (COP)</label>
          <input id="npCosto" type="number" min="0" step="100" value="25000" />
        </div>
        <div>
          <label class="field-label">Precio venta (COP)</label>
          <input id="npVenta" type="number" min="0" step="100" value="55000" />
        </div>
        <div>
          <label class="field-label">Rebaja directa (%)</label>
          <input id="npDescuento" type="number" min="0" max="100" step="0.5" value="0" />
        </div>
        <div>
          <label class="field-label">Foto del accesorio</label>
          <input id="npFoto" type="file" accept="image/*" />
        </div>
      </div>
    `,
    async () => {
      const formData = new FormData();
      formData.append('sku', document.getElementById('npSku').value.trim());
      formData.append('tipo_producto', document.getElementById('npTipo').value);
      formData.append('nombre', document.getElementById('npNombre').value.trim());
      formData.append('material', document.getElementById('npMaterial').value);
      formData.append('proveedor_id', document.getElementById('npProveedor').value);
      formData.append('stock_actual', String(parseInt(document.getElementById('npStock').value, 10) || 0));
      formData.append('stock_minimo', '5');
      formData.append('stock_objetivo', String(parseInt(document.getElementById('npObjetivo').value, 10) || 12));
      formData.append('precio_costo', String(parseFloat(document.getElementById('npCosto').value) || 0));
      formData.append('precio_venta', String(parseFloat(document.getElementById('npVenta').value) || 0));
      formData.append('descuento_porcentaje', String(parseFloat(document.getElementById('npDescuento').value) || 0));

      const fotoInput = document.getElementById('npFoto');
      if (fotoInput.files && fotoInput.files[0]) {
        formData.append('imagen_archivo', fotoInput.files[0]);
      }

      const res = await fetch('api/guardar_producto.php', {
        method: 'POST',
        body: formData
      });
      const data = await res.json();
      if (!data.ok) {
        showToast(data.error || 'No se pudo guardar el producto', true);
        return;
      }

      closeModal();
      showToast(data.mensaje);
      await cargarInventario();
    }
  );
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
  el.kpiUnidades.textContent = data.resumen.total_unidades_fisicas;
  el.kpiRojo.textContent = data.resumen.en_alerta_roja_menor_5;
  el.kpiAgotados.textContent = data.resumen.agotados;
  el.kpiFaltantes.textContent = data.resumen.unidades_faltantes_objetivo;

  renderProductos();
}

function renderProductos() {
  if (!state.productos.length) {
    el.productosGrid.innerHTML = '<p style="color:var(--muted);">No hay accesorios que coincidan con el filtro.</p>';
    return;
  }

  el.productosGrid.innerHTML = state.productos.map((p) => {
    const rojoClass = p.alerta_roja ? 'alerta-roja' : '';
    const tagTexto = p.alerta_roja ? p.estado_texto : 'Disponible';
    const fallbackImg = 'assets/img/productos/cadenas.svg';

    const rebajaHtml = p.descuento_porcentaje > 0
      ? `
        <div>
          <span class="precio-final">${fmtMoney(p.precio_final)}</span>
          <span class="precio-tachado">${fmtMoney(p.precio_venta)}</span>
        </div>
        <span class="badge-rebaja">-${p.descuento_porcentaje}%</span>
      `
      : `
        <div>
          <span class="precio-final">${fmtMoney(p.precio_venta)}</span>
        </div>
      `;

    const disminucionHtml = p.ultima_disminucion
      ? '<div style="color:#991b1b;font-weight:700;font-size:0.78rem;">Alarma: última operación disminuyó el stock</div>'
      : '';

    const adminButtonsHtml = state.autenticado
      ? `
        <button class="btn-secondary btn-sm" onclick="abrirModalMovimiento(${p.id})">Stock</button>
        <button class="btn-secondary btn-sm" onclick="abrirModalPrecio(${p.id})">Precio</button>
      `
      : '';

    return `
      <article class="prod-card ${rojoClass}">
        <div>
          <div class="prod-foto-wrap">
            <img src="${p.imagen_url}" alt="${p.nombre}" onerror="this.src='${fallbackImg}'" />
            <span class="prod-estado-tag">${tagTexto}</span>
          </div>

          <div class="prod-body">
            <div>
              <div class="sku">${p.sku}</div>
              <h3 class="prod-title">${p.nombre}</h3>
              <div class="chips-row" style="margin-top:6px;">
                <span class="chip-accesorio">${p.tipo_producto}</span>
                <span class="chip-material">${p.material}</span>
              </div>
            </div>

            <div class="precio-box">
              <div>
                <span class="kpi-label">Precio</span>
                ${rebajaHtml}
              </div>
            </div>

            <div class="stock-box">
              <div><strong>Hay:</strong> ${p.stock_actual} und.</div>
              <div><strong>Faltan:</strong> ${p.faltante_objetivo} und.</div>
              <div><strong>Alerta:</strong> &lt; ${p.stock_minimo}</div>
              <div><strong>Objetivo:</strong> ${p.stock_objetivo} und.</div>
            </div>

            ${disminucionHtml}

            <div class="proveedor-info">
              <strong>Proveedor:</strong> ${p.proveedor.nombre}
              ${p.proveedor.telefono ? ` · ${p.proveedor.telefono}` : ''}
            </div>
          </div>
        </div>

        <div class="card-actions" style="${state.autenticado ? '' : 'grid-template-columns:1fr;'}">
          <button class="btn-morado btn-sm" onclick="accionCarrito('add', ${p.id})" ${p.stock_actual <= 0 ? 'disabled' : ''}>
            + Carrito
          </button>
          ${adminButtonsHtml}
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
    el.cartItems.innerHTML = '<p style="color:var(--muted);font-size:0.88rem;">El carrito está vacío. Agrega accesorios desde el catálogo.</p>';
  } else {
    el.cartItems.innerHTML = items.map((it) => `
      <div class="cart-item">
        <div class="cart-item-top">
          <span>${it.nombre}</span>
          <span>${fmtMoney(it.subtotal_final)}</span>
        </div>
        <div style="font-size:0.78rem;color:var(--muted);margin-top:2px;">
          ${fmtMoney(it.precio_unitario)} c/u
          ${it.descuento_porcentaje > 0 ? ` · Rebaja ${it.descuento_porcentaje}%` : ''}
          ${it.descuento_promo > 0 ? ` · Promo -${fmtMoney(it.descuento_promo)}` : ''}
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
      el.promoEstado.style.color = '#166534';
      el.promoEstado.textContent = `Promoción activa: ${cart.promocion.nombre}`;
    } else if (cart.promocion.valida) {
      el.promoEstado.style.color = '#3b1d5e';
      el.promoEstado.textContent = `Código válido (${cart.promocion.nombre}), sin descuento en estas cantidades.`;
    } else {
      el.promoEstado.style.color = '#991b1b';
      el.promoEstado.textContent = 'Código promocional no válido o vencido.';
    }
  } else {
    el.promoEstado.style.color = '#686270';
    el.promoEstado.textContent = 'Código de prueba: AMBAR10 (10% extra).';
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
  if (!state.autenticado) {
    abrirModalLogin();
    return;
  }
  const p = state.productos.find((x) => x.id === productoId);
  if (!p) return;

  openModal(
    `Movimiento de stock · ${p.nombre}`,
    `
      <div class="modal-grid">
        <div class="full" style="font-size:0.85rem;color:var(--muted);">
          Accesorio: <strong style="color:var(--texto);">${p.tipo_producto}</strong> · Stock actual: <strong style="color:var(--morado-oscuro);">${p.stock_actual}</strong> (Alerta roja &lt; 5)
        </div>
        <div class="full">
          <label class="field-label">Tipo de movimiento</label>
          <select id="movTipo">
            <option value="ENTRADA">ENTRADA (Llegada de pedido / compra)</option>
            <option value="SALIDA">SALIDA (Disminución / despacho)</option>
            <option value="AJUSTE">AJUSTE (Establecer stock exacto)</option>
          </select>
        </div>
        <div>
          <label class="field-label">Cantidad</label>
          <input id="movCantidad" type="number" min="0" value="1" />
        </div>
        <div>
          <label class="field-label">Motivo</label>
          <input id="movMotivo" type="text" placeholder="Ej. Pedido proveedor, venta" />
        </div>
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
  if (!state.autenticado) {
    abrirModalLogin();
    return;
  }
  const p = state.productos.find((x) => x.id === productoId);
  if (!p) return;

  openModal(
    `Actualizar precio · ${p.nombre}`,
    `
      <div class="modal-grid">
        <div>
          <label class="field-label">Precio costo (actual: ${fmtMoney(p.precio_costo)})</label>
          <input id="precioCostoInput" type="number" step="100" value="${p.precio_costo}" />
        </div>
        <div>
          <label class="field-label">Precio venta (actual: ${fmtMoney(p.precio_venta)})</label>
          <input id="precioVentaInput" type="number" step="100" value="${p.precio_venta}" />
        </div>
        <div>
          <label class="field-label">Rebaja directa (%)</label>
          <input id="descuentoInput" type="number" step="0.5" min="0" max="100" value="${p.descuento_porcentaje}" />
        </div>
        <div>
          <label class="field-label">Motivo del cambio</label>
          <input id="motivoPrecioInput" type="text" placeholder="Ej. Ajuste proveedor" />
        </div>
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
  await Promise.all([verificarSesion(), cargarInventario(), cargarCarrito()]);
})();