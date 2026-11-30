<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Ámbar Accesorios · Sistema Administrativo de Inventario</title>
  <link rel="stylesheet" href="assets/css/styles.css" />
</head>
<body>
  <!-- 1. PANTALLA EXCLUSIVA DE INICIO DE SESIÓN -->
  <section id="loginScreen" class="login-screen" aria-label="Inicio de sesión administrativo">
    <div class="login-card">
      <img class="login-logo" src="assets/img/brand/logo-ambar.svg" alt="Logotipo Ámbar Accesorios" />
      <h1>Ámbar Accesorios</h1>
      <p class="login-subtitle">Sistema Privado de Administración e Inventario</p>

      <form id="loginForm" class="login-form" autocomplete="on">
        <div class="field-group">
          <label for="loginUsuario">Usuario administrador</label>
          <input id="loginUsuario" type="text" placeholder="Ingresa tu usuario" required autocomplete="username" />
        </div>

        <div class="field-group">
          <label for="loginClave">Contraseña</label>
          <div class="password-wrap">
            <input id="loginClave" type="password" placeholder="••••••••" required autocomplete="current-password" />
            <button id="togglePassBtn" class="toggle-pass-btn" type="button">Mostrar</button>
          </div>
        </div>

        <div id="loginError" class="login-error" role="alert"></div>

        <button id="loginSubmitBtn" class="btn-primary" type="submit" style="width:100%;padding:11px;">
          Iniciar sesión
        </button>
      </form>
    </div>
  </section>

  <!-- 2. PANEL ADMINISTRATIVO (OCULTO HASTA AUTENTICAR) -->
  <div id="appShell" class="app-shell" style="display:none;">
    <aside id="sidebar" class="sidebar" aria-label="Menú lateral administrativo">
      <div>
        <div class="sidebar-brand">
          <img src="assets/img/brand/logo-ambar.svg" alt="Ámbar Accesorios" />
          <div>
            <h2>Ámbar Accesorios</h2>
            <span>Gestión de Inventario</span>
          </div>
        </div>

        <ul class="nav-list">
          <li><button class="nav-btn active" data-vista="inicio" type="button">Inicio</button></li>
          <li><button class="nav-btn" data-vista="inventario" type="button">Inventario</button></li>
          <li><button class="nav-btn" data-vista="productos" type="button">Productos</button></li>
          <li><button class="nav-btn" data-vista="catalogos" type="button">Categorías y materiales</button></li>
          <li>
            <button class="nav-btn" data-vista="agotados" type="button">
              <span>Productos agotados</span>
              <span id="badgeAgotados" class="nav-pill">0</span>
            </button>
          </li>
          <li>
            <button class="nav-btn" data-vista="alertas" type="button">
              <span>Alertas de inventario</span>
              <span id="badgeAlertas" class="nav-pill">0</span>
            </button>
          </li>
          <li><button class="nav-btn" data-vista="reportes" type="button">Reportes</button></li>
          <li><button class="nav-btn" data-vista="configuracion" type="button">Configuración</button></li>
        </ul>
      </div>

      <div class="sidebar-footer">
        <button class="nav-btn" data-vista="logout" type="button">Cerrar sesión</button>
      </div>
    </aside>

    <div class="main-area">
      <header class="topbar">
        <div class="topbar-left">
          <button id="menuToggle" class="menu-toggle" type="button">Menú</button>
          <h1 id="pageTitle" class="page-title">Panel Principal · Resumen Ejecutivo</h1>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
          <button id="nuevoProductoBtn" class="btn-primary btn-sm" type="button">+ Nuevo producto</button>
          <span class="admin-badge">Administradora: <strong id="adminNombreTop">Andrea</strong></span>
        </div>
      </header>

      <main id="vistaContainer" class="content"></main>
    </div>
  </div>

  <!-- VENTANA MODAL REUTILIZABLE -->
  <div id="modalBackdrop" class="modal-backdrop" role="dialog" aria-modal="true">
    <div class="modal">
      <h3 id="modalTitle"></h3>
      <div id="modalBody"></div>
      <div class="modal-footer">
        <button id="modalCancel" class="btn-secondary btn-sm" type="button">Cancelar</button>
        <button id="modalConfirm" class="btn-primary btn-sm" type="button">Guardar</button>
      </div>
    </div>
  </div>

  <div id="toast" class="toast" role="status"></div>

  <script src="assets/js/app.js"></script>
</body>
</html>