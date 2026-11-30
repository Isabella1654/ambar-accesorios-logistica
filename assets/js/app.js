const state = {
  admin: null,
  vista: 'inicio',
  q: '',
  materialId: '',
  categoriaId: '',
  estadoFiltro: 'todos',
  kpis: {
    total_productos: 0,
    total_unidades: 0,
    total_bajos: 0,
    total_agotados: 0,
    valor_total_inventario: 0
  },
  productos: [],
  categorias: [],
  materiales: [],
  proveedores: [],
  config: {},
  reportes: { movimientos: [], por_material: [] }
};

const el = {
  loginScreen: document.getElementById('loginScreen'),
  loginForm: document.getElementById('loginForm'),
  loginUsuario: document.getElementById('loginUsuario'),
  loginClave: document.getElementById('loginClave'),
  togglePassBtn: document.getElementById('togglePassBtn'),
  loginError: document.getElementById('loginError'),
  loginSubmitBtn: document.getElementById('loginSubmitBtn'),
  appShell: document.getElementById('appShell'),
  sidebar: document.getElementById('sidebar'),
  menuToggle: document.getElementById('menuToggle'),
  pageTitle: document.getElementById('pageTitle'),
  adminNombreTop: document.getElementById('adminNombreTop'),
  nuevoProductoBtn: document.getElementById('nuevoProductoBtn'),
  badgeAgotados: document.getElementById('badgeAgotados'),
  badgeAlertas: document.getElementById('badgeAlertas'),
  vistaContainer: document.getElementById('vistaContainer'),
  modalBackdrop: document.getElementById('modalBackdrop'),
  modalTitle: document.getElementById('modalTitle'),
  modalBody: document.getElementById('modalBody'),
  modalConfirm: document.getElementById('modalConfirm'),
  modalCancel: document.getElementById('modalCancel'),
  toast: document.getElementById('toast')
};

let modalCallback = null;

function fmtCOP(val) {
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

function openModal(title, html, onConfirm, confirmLabel = 'Guardar', showConfirm = true) {
  el.modalTitle.textContent = title;
  el.modalBody.innerHTML = html;
  el.modalConfirm.textContent = confirmLabel;
  el.modalConfirm.style.display = showConfirm ? 'inline-block' : 'none';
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

el.togglePassBtn.addEventListener('click', () => {
  const esPass = el.loginClave.type === 'password';
  el.loginClave.type = esPass ? 'text' : 'password';
  el.togglePassBtn.textContent = esPass ? 'Ocultar' : 'Mostrar';
});

el.menuToggle.addEventListener('click', () => {
  el.sidebar.classList.toggle('open');
});

async function apiFetch(url, options = {}) {
  const res = await fetch(url, options);
  const data = await res.json();
  if (res.status === 401 || data.requiere_login) {
    mostrarLogin();
    throw new Error(data.error || 'Sesión expirada');
  }
  return data;
}

function mostrarLogin() {
  state.admin = null;
  el.appShell.style.display = 'none';
  el.loginScreen.style.display = 'flex';
}

async function iniciarApp(admin) {
  state.admin = admin;
  el.adminNombreTop.textContent = admin.nombre || admin.usuario;
  el.loginScreen.style.display = 'none';
  el.appShell.style.display = 'flex';
  await Promise.all([cargarCatalogos(), cargarInventario()]);
  renderVista();
}

el.loginForm.addEventListener('submit', async (e) => {
  e.preventDefault();
  el.loginError.classList.remove('show');
  el.loginSubmitBtn.disabled = true;
  el.loginSubmitBtn.textContent = 'Verificando...';

  try {
    const res = await fetch('api/auth.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        accion: 'login',
        usuario: el.loginUsuario.value.trim(),
        clave: el.loginClave.value
      })
    });
    const data = await res.json();
    if (!data.ok) {
      el.loginError.textContent = data.error || 'Credenciales incorrectas.';
      el.loginError.classList.add('show');
      return;
    }
    el.loginClave.value = '';
    await iniciarApp(data.admin);
    showToast(data.mensaje);
  } catch (err) {
    el.loginError.textContent = 'Error de conexión con el servidor.';
    el.loginError.classList.add('show');
  } finally {
    el.loginSubmitBtn.disabled = false;
    el.loginSubmitBtn.textContent = 'Iniciar sesión';
  }
});

async function cerrarSesion() {
  await fetch('api/auth.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ accion: 'logout' })
  });
  mostrarLogin();
}

async function cargarCatalogos() {
  const data = await apiFetch('api/catalogos.php');
  if (!data.ok) return;
  state.categorias = data.categorias || [];
  state.materiales = data.materiales || [];
  state.proveedores = data.proveedores || [];
  state.config = data.config || {};
  state.reportes = data.reportes || { movimientos: [], por_material: [] };
}

async function cargarInventario() {
  let estadoQuery = state.estadoFiltro;
  if (state.vista === 'agotados') estadoQuery = 'agotados';
  if (state.vista === 'alertas') estadoQuery = 'alertas';

  const params = new URLSearchParams({
    q: state.q,
    material_id: state.materialId,
    categoria_id: state.categoriaId,
    estado: estadoQuery
  });

  const data = await apiFetch(`api/productos.php?${params.toString()}`);
  if (!data.ok) {
    showToast(data.error || 'No se pudo cargar el inventario', true);
    return;
  }

  state.kpis = data.kpis;
  state.productos = data.data || [];
  el.badgeAgotados.textContent = state.kpis.total_agotados;
  el.badgeAlertas.textContent = state.kpis.total_bajos + state.kpis.total_agotados;
}

document.querySelectorAll('.nav-btn[data-vista]').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const v = btn.dataset.vista;
    if (v === 'logout') {
      await cerrarSesion();
      return;
    }
    state.vista = v;
    if (v === 'inicio' || v === 'inventario' || v === 'productos') {
      state.estadoFiltro = 'todos';
    }
    document.querySelectorAll('.nav-btn[data-vista]').forEach((b) => b.classList.remove('active'));
    btn.classList.add('active');
    el.sidebar.classList.remove('open');

    const titulos = {
      inicio: 'Panel Principal · Resumen Ejecutivo',
      inventario: 'Inventario General y Existencias',
      productos: 'Catálogo Administrativo de Productos',
      catalogos: 'Categorías y Materiales Administrables',
      agotados: 'Productos Agotados (0 unidades)',
      alertas: 'Alertas de Inventario (Existencias bajas / Agotados)',
      reportes: 'Reportes e Historial de Movimientos',
      configuracion: 'Configuración de Reglas de Negocio'
    };
    el.pageTitle.textContent = titulos[v] || 'Ámbar Accesorios';

    await cargarInventario();
    renderVista();
  });
});

function renderKpisHtml() {
  const k = state.kpis;
  return `
    <section class="kpi-grid">
      <div class="kpi-card purple">
        <div class="kpi-label">Total productos registrados</div>
        <div class="kpi-val">${k.total_productos}</div>
      </div>
      <div class="kpi-card purple">
        <div class="kpi-label">Total unidades disponibles</div>
        <div class="kpi-val">${k.total_unidades}</div>
      </div>
      <div class="kpi-card warn">
        <div class="kpi-label">Existencias bajas</div>
        <div class="kpi-val">${k.total_bajos}</div>
      </div>
      <div class="kpi-card danger">
        <div class="kpi-label">Productos agotados</div>
        <div class="kpi-val">${k.total_agotados}</div>
      </div>
      <div class="kpi-card purple">
        <div class="kpi-label">Valor total estimado</div>
        <div class="kpi-val">${fmtCOP(k.valor_total_inventario)}</div>
      </div>
    </section>
  `;
}

function renderFiltrosHtml(mostrarEstado = true) {
  const matOpts = state.materiales.map((m) =>
    `<option value="${m.id}" ${String(state.materialId) === String(m.id) ? 'selected' : ''}>${m.nombre}</option>`
  ).join('');

  const catOpts = state.categorias.map((c) =>
    `<option value="${c.id}" ${String(state.categoriaId) === String(c.id) ? 'selected' : ''}>${c.nombre}</option>`
  ).join('');

  const estadoSelect = mostrarEstado ? `
    <select id="filtroEstado">
      <option value="todos" ${state.estadoFiltro === 'todos' ? 'selected' : ''}>Estado: Todos</option>
      <option value="bajos" ${state.estadoFiltro === 'bajos' ? 'selected' : ''}>Existencias bajas</option>
      <option value="agotados" ${state.estadoFiltro === 'agotados' ? 'selected' : ''}>Agotados</option>
      <option value="alertas" ${state.estadoFiltro === 'alertas' ? 'selected' : ''}>Todas las alertas</option>
    </select>
  ` : '';

  return `
    <div class="panel">
      <div class="filters-bar">
        <input id="filtroBuscar" type="search" value="${state.q}" placeholder="Buscar por nombre, referencia o SKU..." />
        <select id="filtroMaterial">
          <option value="">Material: Todos</option>
          ${matOpts}
        </select>
        <select id="filtroCategoria">
          <option value="">Categoría: Todas</option>
          ${catOpts}
        </select>
        ${estadoSelect}
      </div>
    </div>
  `;
}

function bindFiltros() {
  const b = document.getElementById('filtroBuscar');
  const m = document.getElementById('filtroMaterial');
  const c = document.getElementById('filtroCategoria');
  const e = document.getElementById('filtroEstado');

  if (b) {
    b.addEventListener('input', async (ev) => {
      state.q = ev.target.value.trim();
      await cargarInventario();
      renderGridProductos();
    });
  }
  if (m) {
    m.addEventListener('change', async (ev) => {
      state.materialId = ev.target.value;
      await cargarInventario();
      renderGridProductos();
    });
  }
  if (c) {
    c.addEventListener('change', async (ev) => {
      state.categoriaId = ev.target.value;
      await cargarInventario();
      renderGridProductos();
    });
  }
  if (e) {
    e.addEventListener('change', async (ev) => {
      state.estadoFiltro = ev.target.value;
      await cargarInventario();
      renderGridProductos();
    });
  }
}

function renderGridProductos() {
  const cont = document.getElementById('gridProductosSlot');
  if (!cont) return;

  if (!state.productos.length) {
    cont.innerHTML = `<div class="panel empty-state">No se encontraron productos con los filtros seleccionados.</div>`;
    return;
  }

  cont.innerHTML = `<div class="productos-grid">` + state.productos.map((p) => {
    const statusClass = p.estado_codigo === 'agotado'
      ? 'status-agotado'
      : (p.estado_codigo === 'bajo' ? 'status-bajo' : 'status-disponible');

    const promoBadge = p.promo_activa
      ? `<span class="discount-pill">-${p.descuento_porcentaje}% OFF</span>`
      : '';

    const priceHtml = p.promo_activa
      ? `<span class="price-final">${fmtCOP(p.precio_final)}</span><span class="price-old">${fmtCOP(p.precio_venta)}</span>`
      : `<span class="price-final">${fmtCOP(p.precio_venta)}</span>`;

    return `
      <article class="prod-card estado-${p.estado_codigo}">
        <div>
          <div class="prod-img-box">
            <img src="${p.imagen_url}" alt="${p.nombre}" onerror="this.src='assets/img/brand/default-accesorio.svg'" />
            <span class="status-pill ${statusClass}">${p.estado_etiqueta}</span>
            ${promoBadge}
          </div>

          <div class="prod-content">
            <div>
              <div class="prod-sku">SKU: ${p.sku} · Ref #${p.id}</div>
              <h3 class="prod-name">${p.nombre}</h3>
            </div>

            <div class="tags-row">
              <span class="tag tag-cat">${p.categoria_nombre}</span>
              <span class="tag tag-mat">${p.material_nombre}</span>
            </div>

            <div class="price-row">${priceHtml}</div>

            <div class="stock-meter">
              <span><strong>Disponibles:</strong> ${p.stock_actual} / ${p.stock_maximo} und.</span>
              <span><strong>Alerta:</strong> &le; ${p.umbral_alerta}</span>
            </div>
          </div>
        </div>

        <div class="prod-actions">
          <button class="btn-secondary btn-sm" onclick="verDetalleProducto(${p.id})">Detalles</button>
          <button class="btn-secondary btn-sm" onclick="abrirModalProducto(${p.id})">Editar</button>
          <button class="btn-primary btn-sm" onclick="abrirModalExistencias(${p.id})">Existencias</button>
          <button class="btn-secondary btn-sm" onclick="abrirModalPromocion(${p.id})">Promoción</button>
        </div>
      </article>
    `;
  }).join('') + `</div>`;
}

function renderVista() {
  const v = state.vista;

  if (v === 'inicio' || v === 'inventario' || v === 'productos' || v === 'agotados' || v === 'alertas') {
    const mostrarKpis = v === 'inicio' || v === 'inventario';
    const mostrarEstado = v !== 'agotados' && v !== 'alertas';
    el.vistaContainer.innerHTML = `
      ${mostrarKpis ? renderKpisHtml() : ''}
      ${renderFiltrosHtml(mostrarEstado)}
      <div id="gridProductosSlot"></div>
    `;
    bindFiltros();
    renderGridProductos();
    return;
  }

  if (v === 'catalogos') {
    el.vistaContainer.innerHTML = `
      <div class="two-col">
        <div class="panel">
          <h3 style="margin-top:0;color:var(--purple-900);">Categorías de accesorios</h3>
          <div style="display:flex;gap:8px;">
            <input id="nuevaCatInput" type="text" placeholder="Nueva categoría (ej. Tobilleras)" />
            <button class="btn-primary" onclick="agregarCatalogo('add_categoria', 'nuevaCatInput')">Agregar</button>
          </div>
          <div class="chip-list">
            ${state.categorias.map((c) => `
              <div class="chip-row">
                <strong>${c.nombre}</strong>
                <button class="btn-danger btn-sm" onclick="desactivarCatalogo('del_categoria', ${c.id})">Desactivar</button>
              </div>
            `).join('')}
          </div>
        </div>

        <div class="panel">
          <h3 style="margin-top:0;color:var(--purple-900);">Materiales</h3>
          <div style="display:flex;gap:8px;">
            <input id="nuevoMatInput" type="text" placeholder="Nuevo material (ej. Acero quirúrgico)" />
            <button class="btn-primary" onclick="agregarCatalogo('add_material', 'nuevoMatInput')">Agregar</button>
          </div>
          <div class="chip-list">
            ${state.materiales.map((m) => `
              <div class="chip-row">
                <strong>${m.nombre}</strong>
                <button class="btn-danger btn-sm" onclick="desactivarCatalogo('del_material', ${m.id})">Desactivar</button>
              </div>
            `).join('')}
          </div>
        </div>
      </div>
    `;
    return;
  }

  if (v === 'reportes') {
    const porMat = state.reportes.por_material || [];
    const movs = state.reportes.movimientos || [];
    el.vistaContainer.innerHTML = `
      ${renderKpisHtml()}
      <div class="panel">
        <h3 style="margin-top:0;color:var(--purple-900);">Resumen por material</h3>
        <table class="data-table">
          <thead>
            <tr>
              <th>Material</th>
              <th>Referencias</th>
              <th>Unidades en stock</th>
              <th>Valor estimado</th>
            </tr>
          </thead>
          <tbody>
            ${porMat.map((r) => `
              <tr>
                <td><strong>${r.material}</strong></td>
                <td>${r.referencias}</td>
                <td>${r.unidades}</td>
                <td>${fmtCOP(r.valor_estimado)}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>

      <div class="panel">
        <h3 style="margin-top:0;color:var(--purple-900);">Historial reciente de movimientos</h3>
        <table class="data-table">
          <thead>
            <tr>
              <th>Fecha</th>
              <th>SKU</th>
              <th>Producto</th>
              <th>Tipo</th>
              <th>Cant.</th>
              <th>Stock</th>
              <th>Motivo</th>
            </tr>
          </thead>
          <tbody>
            ${movs.map((m) => `
              <tr>
                <td>${m.creado_en}</td>
                <td>${m.sku}</td>
                <td>${m.producto_nombre}</td>
                <td><strong>${m.tipo_movimiento}</strong></td>
                <td>${m.cantidad}</td>
                <td>${m.stock_anterior} &rarr; ${m.stock_nuevo}</td>
                <td>${m.motivo || '-'}</td>
              </tr>
            `).join('')}
          </tbody>
        </table>
      </div>
    `;
    return;
  }

  if (v === 'configuracion') {
    const maxDef = state.config.stock_maximo_default || '5';
    const umbDef = state.config.umbral_alerta_default || '2';
    el.vistaContainer.innerHTML = `
      <div class="panel" style="max-width:560px;">
        <h3 style="margin-top:0;color:var(--purple-900);">Reglas de inventario configurables</h3>
        <p style="color:var(--muted);font-size:0.88rem;">
          Define el máximo de unidades por referencia y el umbral que activa la alerta de existencias bajas.
        </p>
        <div class="modal-grid">
          <div>
            <label style="font-size:0.8rem;font-weight:600;">Máximo por referencia (default)</label>
            <input id="cfgMax" type="number" min="1" value="${maxDef}" />
          </div>
          <div>
            <label style="font-size:0.8rem;font-weight:600;">Umbral de alerta (&le; unidades)</label>
            <input id="cfgUmbral" type="number" min="0" value="${umbDef}" />
          </div>
          <div class="full">
            <label style="display:flex;align-items:center;gap:8px;font-size:0.86rem;cursor:pointer;">
              <input id="cfgAplicarTodos" type="checkbox" style="width:auto;" />
              Aplicar estos valores a todos los productos actuales
            </label>
          </div>
        </div>
        <div style="margin-top:16px;">
          <button class="btn-primary" onclick="guardarConfiguracion()">Guardar configuración</button>
        </div>
      </div>
    `;
  }
}

async function agregarCatalogo(accion, inputId) {
  const inp = document.getElementById(inputId);
  const nombre = inp ? inp.value.trim() : '';
  const data = await apiFetch('api/catalogos.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ accion, nombre })
  });
  if (!data.ok) {
    showToast(data.error || 'No se pudo guardar', true);
    return;
  }
  showToast(data.mensaje);
  await cargarCatalogos();
  renderVista();
}

async function desactivarCatalogo(accion, id) {
  if (!confirm('¿Confirmas desactivar este registro?')) return;
  const data = await apiFetch('api/catalogos.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ accion, id })
  });
  if (!data.ok) {
    showToast(data.error || 'No se pudo desactivar', true);
    return;
  }
  showToast(data.mensaje);
  await cargarCatalogos();
  renderVista();
}

async function guardarConfiguracion() {
  const stock_maximo_default = parseInt(document.getElementById('cfgMax').value, 10) || 5;
  const umbral_alerta_default = parseInt(document.getElementById('cfgUmbral').value, 10) || 2;
  const aplicar_a_todos = document.getElementById('cfgAplicarTodos').checked;

  const data = await apiFetch('api/catalogos.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      accion: 'save_config',
      stock_maximo_default,
      umbral_alerta_default,
      aplicar_a_todos
    })
  });
  if (!data.ok) {
    showToast(data.error || 'Error al guardar configuración', true);
    return;
  }
  showToast(data.mensaje);
  await Promise.all([cargarCatalogos(), cargarInventario()]);
  renderVista();
}

el.nuevoProductoBtn.addEventListener('click', () => abrirModalProducto(0));

function abrirModalProducto(id = 0) {
  const p = id > 0 ? state.productos.find((x) => x.id === id) : null;
  const maxDef = state.config.stock_maximo_default || 5;
  const umbDef = state.config.umbral_alerta_default || 2;

  const catOpts = state.categorias.map((c) =>
    `<option value="${c.id}" ${p && p.categoria_id === c.id ? 'selected' : ''}>${c.nombre}</option>`
  ).join('');

  const matOpts = state.materiales.map((m) =>
    `<option value="${m.id}" ${p && p.material_id === m.id ? 'selected' : ''}>${m.nombre}</option>`
  ).join('');

  const provOpts = `<option value="">Sin proveedor asignado</option>` + state.proveedores.map((pr) =>
    `<option value="${pr.id}" ${p && p.proveedor_id === pr.id ? 'selected' : ''}>${pr.nombre_proveedor}</option>`
  ).join('');

  const btnFotoDel = p && p.tiene_foto_real
    ? `<button type="button" class="btn-danger btn-sm" onclick="eliminarFotoProducto(${p.id})">Eliminar foto actual</button>`
    : '';

  const btnDesactivar = p
    ? `<button type="button" class="btn-danger btn-sm" onclick="desactivarProducto(${p.id})">Desactivar producto</button>`
    : '';

  openModal(
    p ? `Editar producto · ${p.sku}` : 'Nuevo producto · Ámbar Accesorios',
    `
      <div class="modal-grid">
        <div>
          <label style="font-size:0.78rem;font-weight:600;">SKU *</label>
          <input id="fSku" type="text" value="${p ? p.sku : ''}" placeholder="Ej. AMB-CAD-008" />
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Categoría *</label>
          <select id="fCat">${catOpts}</select>
        </div>
        <div class="full">
          <label style="font-size:0.78rem;font-weight:600;">Nombre del producto *</label>
          <input id="fNombre" type="text" value="${p ? p.nombre : ''}" placeholder="Ej. Cadena eslabón tejido cubano" />
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Material *</label>
          <select id="fMat">${matOpts}</select>
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Proveedor</label>
          <select id="fProv">${provOpts}</select>
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">${p ? 'Existencias actuales (solo lectura)' : 'Existencias iniciales'}</label>
          <input id="fStock" type="number" min="0" value="${p ? p.stock_actual : maxDef}" ${p ? 'disabled' : ''} />
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Máximo permitido</label>
          <input id="fMax" type="number" min="1" value="${p ? p.stock_maximo : maxDef}" />
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Umbral alerta (&le; und.)</label>
          <input id="fUmbral" type="number" min="0" value="${p ? p.umbral_alerta : umbDef}" />
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Precio costo (COP)</label>
          <input id="fCosto" type="number" min="0" step="100" value="${p ? p.precio_costo : 0}" />
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Precio venta (COP) *</label>
          <input id="fVenta" type="number" min="0" step="100" value="${p ? p.precio_venta : 0}" />
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Descuento (%)</label>
          <input id="fDesc" type="number" min="0" max="95" step="0.5" value="${p ? p.descuento_porcentaje : 0}" />
        </div>
        <div class="full">
          <label style="display:flex;align-items:center;gap:8px;font-size:0.84rem;cursor:pointer;">
            <input id="fPromoActiva" type="checkbox" style="width:auto;" ${p && p.promo_activa ? 'checked' : ''} />
            Promoción activa
          </label>
        </div>
        <div class="full">
          <label style="font-size:0.78rem;font-weight:600;">Fotografía real del accesorio (JPG, PNG, WEBP)</label>
          <input id="fFoto" type="file" accept="image/jpeg,image/png,image/webp" />
        </div>
        <div class="full" style="display:flex;gap:8px;flex-wrap:wrap;">
          ${btnFotoDel}
          ${btnDesactivar}
        </div>
      </div>
    `,
    async () => {
      const fd = new FormData();
      fd.append('accion', 'save');
      if (p) fd.append('id', String(p.id));
      fd.append('sku', document.getElementById('fSku').value.trim());
      fd.append('categoria_id', document.getElementById('fCat').value);
      fd.append('nombre', document.getElementById('fNombre').value.trim());
      fd.append('material_id', document.getElementById('fMat').value);
      fd.append('proveedor_id', document.getElementById('fProv').value);
      fd.append('stock_actual', document.getElementById('fStock').value);
      fd.append('stock_maximo', document.getElementById('fMax').value);
      fd.append('umbral_alerta', document.getElementById('fUmbral').value);
      fd.append('precio_costo', document.getElementById('fCosto').value);
      fd.append('precio_venta', document.getElementById('fVenta').value);
      fd.append('descuento_porcentaje', document.getElementById('fDesc').value);
      fd.append('promo_activa', document.getElementById('fPromoActiva').checked ? '1' : '0');

      const fotoEl = document.getElementById('fFoto');
      if (fotoEl.files && fotoEl.files[0]) {
        fd.append('imagen_archivo', fotoEl.files[0]);
      }

      const data = await apiFetch('api/guardar_producto.php', {
        method: 'POST',
        body: fd
      });
      if (!data.ok) {
        showToast(data.error || 'No se pudo guardar el producto', true);
        return;
      }
      closeModal();
      showToast(data.mensaje);
      await cargarInventario();
      renderVista();
    }
  );
}

async function eliminarFotoProducto(id) {
  if (!confirm('¿Eliminar la fotografía actual y volver a la imagen predeterminada?')) return;
  const data = await apiFetch('api/guardar_producto.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ accion: 'delete_photo', id })
  });
  if (!data.ok) {
    showToast(data.error || 'Error al eliminar foto', true);
    return;
  }
  closeModal();
  showToast(data.mensaje);
  await cargarInventario();
  renderVista();
}

async function desactivarProducto(id) {
  if (!confirm('¿Desactivar este producto del catálogo activo? Se conservará su historial.')) return;
  const data = await apiFetch('api/guardar_producto.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ accion: 'deactivate', id })
  });
  if (!data.ok) {
    showToast(data.error || 'Error al desactivar', true);
    return;
  }
  closeModal();
  showToast(data.mensaje);
  await cargarInventario();
  renderVista();
}

function abrirModalExistencias(id) {
  const p = state.productos.find((x) => x.id === id);
  if (!p) return;

  openModal(
    `Existencias · ${p.nombre}`,
    `
      <div class="modal-grid">
        <div class="full" style="background:var(--purple-50);padding:10px;border-radius:10px;font-size:0.86rem;">
          Disponibles: <strong>${p.stock_actual}</strong> / ${p.stock_maximo} und. · Umbral alerta: &le; ${p.umbral_alerta}
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Movimiento</label>
          <select id="mTipo">
            <option value="ENTRADA">ENTRADA (+)</option>
            <option value="SALIDA">SALIDA (-)</option>
          </select>
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Cantidad</label>
          <input id="mCant" type="number" min="1" max="${p.stock_maximo}" value="1" />
        </div>
        <div class="full">
          <label style="font-size:0.78rem;font-weight:600;">Motivo / Observación</label>
          <input id="mMotivo" type="text" placeholder="Ej. Reposición proveedor / Despacho" />
        </div>
      </div>
    `,
    async () => {
      const tipo_movimiento = document.getElementById('mTipo').value;
      const cantidad = parseInt(document.getElementById('mCant').value, 10) || 0;
      const motivo = document.getElementById('mMotivo').value.trim();

      const data = await apiFetch('api/movimiento.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ producto_id: p.id, tipo_movimiento, cantidad, motivo })
      });
      if (!data.ok) {
        showToast(data.error || 'Error al registrar movimiento', true);
        return;
      }
      closeModal();
      showToast(data.mensaje);
      await Promise.all([cargarInventario(), cargarCatalogos()]);
      renderVista();
    },
    'Aplicar movimiento'
  );
}

function abrirModalPromocion(id) {
  const p = state.productos.find((x) => x.id === id);
  if (!p) return;

  openModal(
    `Precio y promoción · ${p.nombre}`,
    `
      <div class="modal-grid">
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Precio de venta (COP)</label>
          <input id="pVenta" type="number" min="0" step="100" value="${p.precio_venta}" />
        </div>
        <div>
          <label style="font-size:0.78rem;font-weight:600;">Descuento (%)</label>
          <input id="pDesc" type="number" min="0" max="95" step="0.5" value="${p.descuento_porcentaje}" />
        </div>
        <div class="full">
          <label style="display:flex;align-items:center;gap:8px;font-size:0.86rem;cursor:pointer;">
            <input id="pActiva" type="checkbox" style="width:auto;" ${p.promo_activa ? 'checked' : ''} />
            Activar promoción en este producto
          </label>
        </div>
      </div>
    `,
    async () => {
      const precio_venta = parseFloat(document.getElementById('pVenta').value);
      const descuento_porcentaje = parseFloat(document.getElementById('pDesc').value) || 0;
      const promo_activa = document.getElementById('pActiva').checked ? 1 : 0;

      const data = await apiFetch('api/guardar_producto.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          accion: 'promo',
          id: p.id,
          precio_venta,
          descuento_porcentaje,
          promo_activa
        })
      });
      if (!data.ok) {
        showToast(data.error || 'Error al actualizar promoción', true);
        return;
      }
      closeModal();
      showToast(data.mensaje);
      await cargarInventario();
      renderVista();
    }
  );
}

async function verDetalleProducto(id) {
  const data = await apiFetch(`api/productos.php?detalle_id=${id}`);
  if (!data.ok) {
    showToast(data.error || 'No se pudo cargar el detalle', true);
    return;
  }
  const p = data.producto;
  const movs = data.movimientos || [];
  const img = p.imagen_url || 'assets/img/brand/default-accesorio.svg';

  openModal(
    `Ficha de producto · ${p.sku}`,
    `
      <div style="display:grid;gap:12px;">
        <img src="${img}" alt="${p.nombre}" style="width:100%;height:190px;object-fit:cover;border-radius:12px;border:1px solid var(--border);" onerror="this.src='assets/img/brand/default-accesorio.svg'" />
        <div>
          <strong style="font-size:1.08rem;">${p.nombre}</strong>
          <div style="color:var(--muted);font-size:0.85rem;">${p.categoria_nombre || ''} · ${p.material_nombre || ''}</div>
        </div>
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:8px;background:var(--purple-50);padding:10px;border-radius:10px;font-size:0.85rem;">
          <div><strong>Stock actual:</strong> ${p.stock_actual} / ${p.stock_maximo}</div>
          <div><strong>Umbral alerta:</strong> &le; ${p.umbral_alerta}</div>
          <div><strong>Precio costo:</strong> ${fmtCOP(p.precio_costo)}</div>
          <div><strong>Precio venta:</strong> ${fmtCOP(p.precio_venta)}</div>
          <div><strong>Descuento:</strong> ${p.descuento_porcentaje}% (${Number(p.promo_activa) === 1 ? 'Activa' : 'Inactiva'})</div>
          <div><strong>Proveedor:</strong> ${p.nombre_proveedor || 'Sin asignar'}</div>
        </div>
        <div>
          <strong style="font-size:0.86rem;color:var(--purple-900);">Últimos movimientos</strong>
          ${movs.length ? `
            <ul style="margin:6px 0 0;padding-left:18px;font-size:0.82rem;color:var(--muted);">
              ${movs.map((m) => `<li><strong>${m.tipo_movimiento}</strong> (${m.cantidad}) · ${m.stock_anterior} &rarr; ${m.stock_nuevo} (${m.creado_en})</li>`).join('')}
            </ul>
          ` : '<p style="font-size:0.82rem;color:var(--muted);">Sin movimientos registrados.</p>'}
        </div>
      </div>
    `,
    null,
    'Cerrar',
    false
  );
}

(async function bootstrap() {
  try {
    const res = await fetch('api/auth.php');
    const data = await res.json();
    if (data.ok && data.autenticado && data.admin) {
      await iniciarApp(data.admin);
    } else {
      mostrarLogin();
    }
  } catch (e) {
    mostrarLogin();
  }
})();