# GEMINI.md — Constitución Técnica y Reglas de Juego del ERP Manufacturero

> **INSTRUCCIÓN OBLIGATORIA PARA EL AGENTE (Google Antigravity):**
> Antes de crear, modificar o eliminar cualquier archivo en este proyecto, DEBES leer íntegramente este archivo (`GEMINI.md`) y `DESIGN_SYSTEM.md`. Toda generación de código debe cumplir sin excepción cada regla arquitectónica, industrial, de seguridad, de sesiones y de diseño aquí establecida.

---

## 1. Identidad del Proyecto y Stack Tecnológico Oficial
- **Naturaleza del Sistema:** ERP Web App Industrial, Comercial y Financiero (Mobile-First) diseñado para una empresa manufacturera embotelladora de bebidas (producción propia, servicio de soplado a terceros/maquila, recarga y control de envases retornables/bidones, comercialización de líneas complementarias, **Contabilidad, Costos y Finanzas**, y **asistencia transversal con Inteligencia Artificial (IA)** en múltiples módulos).
- **Entorno de Desarrollo y Producción:** Desarrollo local en XAMPP (PHP 8.2+ / MariaDB-MySQL); despliegue al cierre de etapa en cPanel compartido.
- **Backend:** PHP 8.2+ con arquitectura **MVC Nativo en Capas** siguiendo estrictamente los estándares **PSR-4** (autoloading con Composer bajo el namespace raíz `App\`) y **PSR-12** (estilo de código, indentación de 4 espacios y `declare(strict_types=1);` en todo archivo PHP).
- **Base de Datos:** MySQL 8 / MariaDB 10.6+ con motor **InnoDB** y cotejamiento `utf8mb4_unicode_ci`. Acceso exclusivo mediante **PDO** con sentencias preparadas reales (`PDO::ATTR_EMULATE_PREPARES => false`).
- **Migraciones y Seeds:** Gestión exclusiva mediante **Phinx** (`database/migrations/` y `database/seeds/`). PROHIBIDO crear scripts `.sql` sueltos o aplicar cambios manuales en la base de datos.
- **Frontend:** HTML5 semántico, CSS3 Mobile-First con **Bootstrap 5** (archivos locales en `public/assets/vendor/`) y **JavaScript ES6+ Modular Nativo** (`<script type="module">`) con `Fetch API`.
- **Librerías Oficiales:**
  - PHP (Composer): `vlucas/phpdotenv`, `robmorgan/phinx`, `dompdf/dompdf`, `phpoffice/phpspreadsheet`.
  - Frontend (Locales en `public/assets/vendor/`): Bootstrap 5, Bootstrap Icons, SweetAlert2, Tom Select, Chart.js.
- **Convenciones Regionales:** Zona horaria `America/Lima` | Moneda base `PEN` (`S/ 1,250.50`) | Formato de fecha en BD: `YYYY-MM-DD HH:MM:SS` | Formato visible al usuario: `dd/mm/yyyy HH:mm`.

---

## 2. Arquitectura Estándar en Capas y Estructura de Directorios
Todo el código fuente debe respetar simétricamente la separación de responsabilidades (Principio de Responsabilidad Única — SRP) para evitar archivos monolíticos:

1. **Rutas (`config/routes/*.php`):** Separadas por dominio (`web.php`, `seguridad.php`, `configuracion.php`, `almacen.php`). Asignan Middlewares explícitos a cada ruta.
2. **Middleware (`app/Middleware/`):** `MaintenanceMiddleware`, `AuthMiddleware`, `SessionTimeoutMiddleware`, `ForcePasswordChangeMiddleware`, `PermissionMiddleware`, `CsrfMiddleware`.
3. **Validator (`app/Validators/<Dominio>/`):** Valida tipos, formatos, obligatoriedad, limpieza de espacios y reglas de entrada antes de ejecutar lógica.
4. **Controller (`app/Controllers/<Dominio>/`):** Solo orquesta HTTP: recibe `Request`, ejecuta `Validator`, invoca `Service` y devuelve `Response` (Vista o JSON). **PROHIBIDO escribir consultas SQL o cálculos de negocio en los Controladores.**
5. **Service (`app/Services/<Dominio>/`):** Contiene las reglas de negocio industriales, control de transacciones ACID (`beginTransaction`, `commit`, `rollBack`) y llamadas a `AuditLogger`. No lee `$_POST`/`$_GET` ni imprime HTML.
6. **Repository (`app/Repositories/<Dominio>/`):** Ejecuta exclusivamente consultas SQL preparadas PDO y hereda paginación estándar de `BaseRepository`. No contiene redirecciones ni reglas de otros dominios.
7. **Views (`app/Views/<dominio>/`):** HTML5 + Bootstrap 5 con escape XSS obligatorio. Todo modal o subcomponente de pantalla se separa en una subcarpeta `partials/` (`_tabla.php`, `_modal_*.php`). **PROHIBIDO escribir consultas SQL dentro de las vistas.**
8. **Frontend Modular (`public/assets/js/`):** Núcleo reciclable en `core/` (`api.js`, `ui.js`, `icons.js`, `table.js`, `select.js`, `session.js`, `forms.js`, `formatters.js`) y scripts específicos por vista en `<dominio>/`.

### Reglas de Higiene del Árbol
- **Cero archivos sueltos:** Ningún controlador, servicio, repositorio, vista o JS de módulo puede crearse suelto en la raíz de su carpeta; siempre debe ir dentro de su subcarpeta de dominio (`Seguridad/`, `Configuracion/`, `Almacen/`).
- **Aislamiento Público/Privado:** `public/` es la ÚNICA carpeta expuesta al navegador. Sesiones (`storage/sessions/`), logs (`storage/logs/`), archivos subidos (`storage/uploads/`) y configuración (`.env`, `config/`) viven fuera de `public/`.
- **Respeto al Alcance:** PROHIBIDO modificar, renombrar o eliminar archivos de módulos ya aprobados que no pertenezcan a la tarea solicitada. No crear archivos temporales (`check.php`, `test.php`, `*_old.js`).

---

## 3. Reglas de Integridad Industrial y Base de Datos (Estándar SAP / Odoo)
1. **Multi-Empresa, Multi-Sucursal y Multi-Almacén:** Toda tabla operativa incluye `empresa_id` (y `sucursal_id` / `almacen_id` cuando corresponda) desde el diseño inicial para soportar la empresa principal y futuras subempresas/plantas.
2. **Borrado Lógico Obligatorio y Ciclo de Vida Homogéneo de Catálogos (Soft Delete — Desactivar vs. Eliminar):** PROHIBIDO ejecutar `DELETE` físico en tablas de negocio. Todos los catálogos maestros (`Cargos`, `Empresas`, `Sucursales`, `Almacenes`, y futuros `Ítems`, `Unidades`, `Clientes`, `Proveedores`, etc.) usan `estado` (`ACTIVO` / `INACTIVO`) y columna `deleted_at` bajo un estándar único:
   - **Desactivar (`estado = INACTIVO`):** Para registros con uso o historial operativo que no deben volver a seleccionarse pero deben seguir consultables y auditables.
   - **Eliminar (`deleted_at = NOW()`, nunca `DELETE` físico):** Permitido **exclusivamente** en registros que **no sean de sistema/principales** (`es_sistema = 0` / `es_principal = 0`) y tengan **`0` referencias ni historial transaccional** (caso típico de registro creado por error de tipeo). Debe cumplir siempre 5 requisitos obligatorios:
     1. **Permiso RBAC dedicado:** `<dominio>.<recurso>.eliminar` (sembrado en `RbacPermisosSeeder` y migrado con Phinx al rol `ADMIN`, incrementando `usuarios.permisos_version`).
     2. **Criterio verificable de cero referencias (en Service y UI):**
        - `Cargos`: `0` usuarios asignados no eliminados.
        - `Empresas`: `es_principal = 0` y `0` sucursales, `0` almacenes, `0` usuarios y `0` cargos no eliminados.
        - `Sucursales`: `es_principal = 0` y `0` almacenes no eliminados.
        - `Almacenes`: `0` usuarios asignados no eliminados (y en Etapa 1.2+, `0` registros de stock/Kardex).
        - `Ítems` / `Unidades` / futuros catálogos: `0` conversiones, saldos, movimientos de Kardex o documentos asociados.
     3. **Liberación segura del índice `UNIQUE` respetando el largo de columna:** Al marcar `deleted_at = NOW()`, archivar la clave de negocio para permitir reutilizarla sin romper longitud máxima (`<CODIGO>__D<id>` o `<CODIGO>__DEL_<id>` truncado al ancho `VARCHAR(30/50)`; para `empresas.ruc VARCHAR(11)` usar `'X' . $id`, garantizando cero colisión con RUCs numéricos peruanos).
     4. **Confirmación y visibilidad condicional en UI:** El botón Eliminar solo se muestra si el usuario posee el permiso `.eliminar`, el registro no es sistema/principal y tiene `0` referencias; siempre exige confirmación previa con SweetAlert2.
     5. **Auditoría forense crítica:** Registrar `ELIMINAR_<ENTIDAD>` en `audit_logs`, declararlo con `nivel => 'danger'` en `AuditService::ACCION_META` e incluirlo en el KPI de cambios críticos de `AuditLogRepository`.
3. **Inmutabilidad de Documentos Confirmados:** Todo movimiento de Kardex (y futuros documentos de compra/venta/producción) confirmado es INMUTABLE: jamás se edita ni se elimina. Para corregir un error se ejecuta una **ANULACIÓN** con motivo obligatorio, generando automáticamente un contra-movimiento que revierte el saldo y deja rastro.
4. **Prohibición Estricta de Stock Negativo:** `KardexService` debe validar y rechazar cualquier salida o transferencia que deje el stock disponible en un almacén por debajo de `0.0000`.
5. **Transacciones ACID y Bloqueo Pesimista:** Toda operación multi-tabla o que altere saldos de stock debe ejecutarse dentro de `beginTransaction()`, `commit()` y `rollBack()`, bloqueando la fila de stock con `SELECT ... FOR UPDATE` para evitar descuadres por concurrencia.
6. **Huella Forense (Audit Trail):** Toda tabla principal incluye `created_at`, `updated_at`, `deleted_at`, `created_by`, `updated_by`. Toda acción crítica (login, intentos fallidos, cambio de clave, cambios de permisos, ingresos, salidas, transferencias y anulaciones) se registra en `audit_logs` con `usuario_id`, `ip_address`, `user_agent`, `accion`, `entidad`, `entidad_id`, `datos_anteriores` (JSON) y `datos_nuevos` (JSON).
7. **Precisión Numérica, Unicidad e Inmutabilidad Condicional de Claves de Negocio:** Usar `DECIMAL(12,2)` para montos monetarios y `DECIMAL(12,4)` para cantidades, costos unitarios y factores de conversión (PROHIBIDO `FLOAT`/`DOUBLE`). Normalizar claves (`codigo`, `sku`, `ruc`) en el Validator y garantizar unicidad con índices `UNIQUE` en MySQL. **Inmutabilidad condicional del `codigo` / `sku` / `ruc`:** En todo catálogo (`Cargos`, `Empresas`, `Sucursales`, `Almacenes`, `Ítems`, `Unidades`, etc.), la clave de negocio solo es editable mientras el registro **no sea de sistema/principal (`es_sistema = 0` / `es_principal = 0`) y tenga `0` referencias/uso operativo** (bajo exactamente la misma matriz de referencias de la Regla 3.2). Apenas exista uso o sea registro de sistema/principal, el campo se bloquea como `readOnly` en el modal con mensaje de ayuda contextual dinámico (explicando por qué está bloqueado o editable) y el Service rechaza cualquier intento de modificarlo (permitiendo editar únicamente nombre, descripción y metadatos).
8. **Rendimiento SQL y Escalabilidad de Filtros:** Prohibido consultas N+1 dentro de bucles `foreach`; usar `JOIN`, índices en llaves foráneas, **índices compuestos** acordes a los filtros reales en tablas transaccionales o de bitácora (ej. `(empresa_id, created_at)`, `(empresa_id, entidad, accion)`) y paginación en el servidor en todos los listados. **PROHIBIDO precargar catálogos no acotados** (usuarios, ítems, clientes, proveedores, lotes) como `<option>` masivos en HTML; usar endpoints de búsqueda remota acotados (`LIMIT 20`, *debounce* `300ms`) vía `js/core/select.js` (`createRemoteSelect`).

---

## 4. Seguridad, Control Global de Sesiones y Gestión de Claves
1. **Protección OWASP:**
   - **SQL Injection:** 100% sentencias preparadas PDO.
   - **XSS:** Escapar toda salida dinámica en vistas mediante helper global `e($valor)` (`htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8')`).
   - **CSRF:** Token CSRF único por sesión validado obligatoriamente por `CsrfMiddleware` en toda petición `POST`, `PUT`, `PATCH` y `DELETE` (incluyendo peticiones Fetch enviando cabecera `X-CSRF-TOKEN`).
   - **Contraseñas y Sesiones:** Hash con `password_hash()` (`PASSWORD_ARGON2ID` o `PASSWORD_BCRYPT`), regeneración de ID de sesión al autenticar (`session_regenerate_id(true)`), cookies `HttpOnly`, `SameSite=Lax` y `Secure` cuando haya HTTPS. Bloqueo temporal tras 5 intentos fallidos de login.
   - **Subida de Archivos:** `FileUploader` debe validar extensión real, tipo MIME real (`finfo_file`), tamaño máximo y generar nombres aleatorios seguros fuera de acceso directo.
   - **Manejo de Errores:** Nunca exponer errores SQL ni stack traces en pantalla; registrar en `storage/logs/app.log` y mostrar mensaje genérico al usuario.
2. **Control Estricto de Inactividad y Sesiones Multi-Dispositivo:**
   - **Tiempo Configurable:** Tiempo máximo de inactividad configurable (por defecto 30 minutos) contado desde la última interacción REAL (`click`, `keydown`, `touchstart` o petición al servidor), sin reinicios por simple movimiento del mouse.
   - **Aviso Interactivo ("¿Sigues ahí?"):** Faltando 2 minutos para vencer la inactividad, mostrar modal `_session_modal.php` con cuenta regresiva en vivo y botón **"Seguir trabajando"** (envía ping al servidor para renovar). Sin respuesta, cerrar sesión automáticamente.
   - **Sincronización Multi-Pestaña:** Usar `BroadcastChannel` (con respaldo `localStorage`) en `session.js`: actividad en una pestaña reinicia el contador en todas las pestañas abiertas del mismo navegador; cerrar sesión en una pestaña cierra todas al instante.
   - **Control Real en Servidor (`user_sessions`):** Registrar sesiones activas en BD con su token y `ultima_actividad`. Permitir al usuario **"Cerrar sesión en todos los dispositivos"** (PC, celular, otros navegadores).
   - **Intercepción Global `401`:** Si una sesión expira durante una petición AJAX/Fetch, el servidor responde HTTP `401` en JSON y `api.js` alerta limpiamente y redirige al Login.
   - **Kill Switch Instantáneo:** Si el Administrador desactiva a un usuario (`INACTIVO`) o revoca sus permisos, sus sesiones activas en `user_sessions` se invalidan de inmediato en la siguiente petición.
3. **Gestión Interna de Contraseñas y RBAC:**
   - **Login y Clave Temporal:** Acceso con `usuario` y `password`. El Administrador crea usuarios internamente (guardando `correo` y `telefono` con prefijo `+51` para etapas futuras) y puede restablecer su contraseña asignando una clave temporal que activa `debe_cambiar_clave = 1` y cierra todas sus sesiones activas. `ForcePasswordChangeMiddleware` obliga al usuario a cambiar su clave al ingresar.
   - **Opción Fija "Mi Cuenta":** Todo usuario autenticado ve en la parte inferior del Sidebar la opción fija **"Mi Cuenta"** para ver sus datos, cambiar su contraseña actual y cerrar sesión en todos los dispositivos. En el Login, "¿Olvidaste tu contraseña?" muestra los datos de soporte configurados en Branding para contactar al Administrador.
   - **Centralización RBAC:** Todo control de acceso a módulos, acciones y visibilidad del sidebar se gestiona exclusivamente desde Cargos/Permisos (`PermisoResolverService` / `SidebarService`, con `PermissionMiddleware` bloqueando accesos directos por URL con HTTP `403`). No agregar switches de permisos o alcances dispersos en formularios de usuarios u otros maestros salvo indicación explícita.

---

## 5. Contratos Técnicos, UX y Sistema de Diseño Único
- **Cumplimiento Obligatorio de `DESIGN_SYSTEM.md`:** PROHIBIDO inventar colores hexadecimales, clases de iconos o estilos de tablas dentro de los módulos. Todo sale de `tokens.css`, `tables.css`, `config/ui_icons.php`, `js/core/icons.js` y `app/Views/components/`.
- **Contratos JSON Estandarizados:** Toda respuesta de API interna debe devolver exactamente:
  ```json
  {
    "success": true,
    "message": "Operación realizada correctamente",
    "data": {},
    "errors": {},
    "meta": { "page": 1, "per_page": 25, "total": 0, "last_page": 1 }
  }
  ```
- **Estándares de Tablas y Formularios:**
  - Paginación obligatoria en el servidor (`10, 25, 50, 100` filas) con texto `"Mostrando X–Y de Z registros"`.
  - Buscador en vivo con *debounce* de `300ms`, filtros escalables vía `js/core/select.js` (Tom Select remoto para catálogos no acotados, Tom Select local con cascada para catálogos dependientes como Entidad → Acción o Sucursal → Almacén, y `<select>` nativo para estados fijos) y botón `"Limpiar filtros"`.
  - Manejo explícito de 3 estados visuales: **Cargando**, **Vacío** y **Error**.
  - Prevención de doble envío (deshabilitar botón + spinner al guardar) y alerta de **cambios sin guardar** (`forms.js`) antes de cerrar modales/formularios editados.
  - **Modales Mobile-First sin ruido visual:** No incluir subtítulos de ayuda (`form-text`) debajo de inputs cuando `label` y `placeholder` ya son claros. Evitar recuadros o banners informativos extensos dentro de modales.
  - **Acciones compactas en móvil (`< 576px`):** Usar íconos o textos cortos en botones auxiliares de formularios (`d-none d-sm-inline` / variante corta en `d-sm-none`) y botones de footer expandibles equitativamente (`flex-fill flex-sm-grow-0`).
  - **Regla de sucursal única:** Ocultar selectores y etiquetas visuales de sucursal en formularios y tablas mientras solo exista **1 sucursal activa** (preseleccionándola automáticamente cuando corresponda); mostrarlos automáticamente cuando existan **2 o más sucursales activas**.
  - **Convención de colores en botones de Acciones:** Editar en azul (`primary` / `btn-outline-primary`), Desactivar/Inactivar en ámbar (`warning` / `btn-outline-warning`), Activar en verde (`success` / `btn-outline-success`) y Eliminar en rojo (`danger` / `btn-outline-danger`).
  - **Prohibición de Diálogos Nativos del Navegador:** PROHIBIDO usar `window.alert`, `window.confirm`, `window.prompt` o el evento `beforeunload` para advertir cambios sin guardar. Toda confirmación debe realizarse con **SweetAlert2** (`confirmarAccion` en `js/core/ui.js`) y los avisos rápidos de éxito/error/información con **Toasts** (`mostrarToast`). Cuando un formulario crítico deba advertir cambios sin guardar, se interceptará la navegación interna (clics en enlaces/botones del ERP) mostrando un SweetAlert2.
  - Exportaciones a Excel (`PhpSpreadsheet`) sanitizadas contra inyección de fórmulas (`=`, `+`, `-`, `@`).

---

## 6. Alcance Funcional de la Etapa 1 y Contexto Arquitectónico de Crecimiento
- **Módulo 1.1 (Seguridad, Branding, Estructura y Directorio de Terceros):** Login seguro, personalización visual del Login (logo, nombre comercial, teléfono, correo, pie), Empresas/Sucursales/Almacenes físicos multipropósito (sin clasificación industrial), donde `Empresas` es la fuente única de datos fiscales (RUC, razón social, dirección fiscal para impresiones) y `Branding` gestiona exclusivamente identidad visual, login y seguridad de sesión; Directorio unificado de Terceros (`CLIENTE`, `PROVEEDOR`, `DISTRIBUIDOR`, `EMPLEADO`) con consulta DNI/RUC desacoplada (Decolecta + caché), Usuarios vinculados 1 a 0..1 con Terceros (`usuarios.tercero_id`), Ficha de Identificación confidencial de Empleados (`empleado_perfiles`) + widget de Cumpleaños del mes controlado por RBAC, Cargos/Permisos (matriz RBAC), Sidebar Dinámico + Mi Cuenta, y Bitácora forense.
- **Módulo 1.2 (Almacén Manufacturero):**
  - Catálogo de Ítems con tipos estrictos: `MATERIA_PRIMA`, `SEMIELABORADO`, `PRODUCTO_TERMINADO`, `ENVASE_RETORNABLE`, `MERCADERIA`, `SERVICIO`, y switches (`controla_stock`, `es_envase_retornable`, `es_producido`, `es_comprable`, `es_vendible`).
  - Unidades de medida (con código SUNAT reservado `NIU`, `KGM`, `LTR`, `BX`, `ZZ`) y conversiones por ítem.
  - Operación **FIFO sin gestión de lotes** (solo fecha de vencimiento dinámica cuando el ítem tiene su switch activo). La vista de stock se presenta en UI como **Inventario** (manteniendo la ruta `/almacen/stock`), con alertas de stock mínimo, Kardex de Almacén (cuyo modal manual filtra dinámicamente sus conceptos según el tipo de operación: entradas, salidas, transferencias y ajustes justificados, más anulaciones con contra-movimiento), control base de envases retornables (bidones vacíos/llenos/dañados) y reportes PDF/Excel.

### 6.1 Visión Transversal de Inteligencia Artificial (IA) — Estándar *Human-in-the-Loop*
El ERP incorporará capacidades de **Inteligencia Artificial en múltiples módulos** (Ventas, Compras, Almacén, Producción, Finanzas y Gerencia) orientadas a reducir la digitación manual y acelerar la operación diaria:
- **Flujo rector de asistencia operativa (ej. Ventas / Cuentas):** La IA podrá recibir entradas multimodales —como **notas de voz**, **capturas de pantalla de conversaciones con el cliente** (WhatsApp/mensajería) o **instrucciones escritas en un chatbox interno**— para interpretar automáticamente al tercero/cliente, ítems, cantidades, envases retornables y condiciones, y **crear un borrador estructurado** de la venta/cuenta. Con ese borrador precargado, el personal solo ingresa a **revisar, corregir si hace falta y validar/confirmar** la operación.
- **Reglas arquitectónicas obligatorias para todo módulo que convivirá con IA (NO programar IA antes de su etapa, SÍ diseñar compatible):**
  1. **Solo borradores, nunca confirmación autónoma:** La IA puede proponer y guardar registros en estado `BORRADOR`, pero **jamás** debe confirmar documentos definitivos, mover stock/Kardex ni emitir asientos contables sin validación explícita de un usuario autenticado con permiso RBAC.
  2. **Estados y trazabilidad de origen:** Los documentos operativos futuros (pedidos, ventas, compras, órdenes de producción, comprobantes) contemplarán ciclo de vida (`BORRADOR` → `CONFIRMADO` → `ANULADO`) y metadato de origen (`MANUAL`, `IA_VOZ`, `IA_IMAGEN`, `IA_CHAT`) para auditar en `audit_logs` qué propuso la IA y qué usuario humano validó el documento.
  3. **Adaptadores desacoplados y secretos protegidos:** Toda integración con proveedores de IA se implementará mediante interfaces/adaptadores (mismo patrón que `DocumentoLookupProviderInterface`), con claves únicamente en `.env`, límites de uso/timeout y degradación elegante al ingreso manual.

### 6.2 Contexto de Contabilidad, Costos Industriales y Finanzas (Puertas Abiertas)
El sistema está concebido para llevar de manera integrada la gestión económica y financiera completa de la embotelladora en etapas posteriores:
- **Contabilidad:** Plan Contable General Empresarial (PCGE), generación automática de asientos desde compras, ventas, movimientos de inventario, producción y tesorería, libros contables y cierres de periodo.
- **Costos Industriales:** Costeo real/promedio de materias primas (preformas, tapas, etiquetas, agua tratada, insumos), órdenes de producción y servicio de soplado/maquila, control de mermas, costo unitario por lote/producto terminado y rentabilidad por línea comercial.
- **Finanzas y Tesorería:** Cuentas por cobrar, cuentas por pagar, cajas/bancos, conciliación de pagos, flujo de caja proyectado y control financiero de garantías o saldos de envases retornables/bidones.
- **Compromisos de compatibilidad desde hoy (NO programar módulos contables aún, mantener puertas abiertas):**
  - Mantener en toda tabla operativa y de Kardex: `empresa_id`, `sucursal_id`, `tercero_id`, `referencia_tipo`/`referencia_id`, `costo_unitario` (`DECIMAL(12,4)`), montos en `DECIMAL(12,2)` con moneda base `PEN` e inmutabilidad estricta de documentos confirmados (reversión exclusivamente por anulación/contra-movimiento) para garantizar cuadre contable, tributario (SUNAT) y financiero sin rehacer el núcleo del ERP.

### 6.3 Estándares Operativos de Ventas, Compras, Tesorería y Tarifas por Cliente
1. **Unicidad de ítems en líneas de Venta/Proforma:** No se permite repetir el mismo `item_id` en múltiples líneas de una misma venta o proforma (para mantener la Nota de Venta limpia y evitar duplicidad); el usuario debe ajustar la cantidad en la línea existente. Validar tanto en frontend como en `VentaValidator`/`VentaService`.
2. **Flujo simplificado hacia Tesorería:** Los formularios de Ventas y Compras omiten campos financieros redundantes (condición/vencimiento en registro rápido; serie/número autogenerados en Ventas y opcionales vía *Completar Comprobante* en Compras). Toda venta o compra confirmada nace en estado de pago `PENDIENTE` para ser cobrada/pagada desde Tesorería (`CxC` / `CxP`), y el tipo de cambio de moneda extranjera se centraliza en Tesorería.
3. **Impresión rápida `@media print`:** Para documentos transaccionales operativos (Notas de Venta y Proformas), se prioriza la vista de impresión HTML con `@media print` (A4 y 80mm) sobre la generación de PDF en servidor para respuesta instantánea.
4. **Lista de Precios por Excepción (`tercero_item_precios`):** Los precios pactados por cliente/distribuidor se almacenan en `DECIMAL(12,4)` con índice único `(empresa_id, tercero_id, item_id)`. Tienen prioridad sobre el precio base del catálogo, pero el precio unitario sigue siendo editable en vivo en la venta; si es menor al `costo_referencial`, se muestra advertencia visual sin bloquear el guardado.
5. **Regla de selectores de almacén por stock:** En cualquier selector de almacén destinado a **salidas** (confirmación de ventas/despachos, salidas de Kardex, almacén origen de transferencias o consumos), filtrar y mostrar únicamente los almacenes con `stock > 0` para ese ítem (mostrando su stock disponible). Si ningún almacén tiene stock, mostrar solo un placeholder deshabilitado (`Sin stock disponible`) y bloquear el envío. En **ingresos** (compras, ingresos manuales o almacén destino de transferencias), mantener visibles todos los almacenes activos.
6. **Regla anti-ambigüedad en asistentes IA:** Cuando una función de IA mapee entidades del catálogo (clientes, proveedores, ítems, almacenes), **nunca debe adivinar ni elegir al azar** si hay 2 o más coincidencias similares o si el texto es incompleto. Ante ambigüedad, debe dejar el campo sin asignar (o excluir esa línea) y reportar explícitamente las opciones candidatas en las notas/advertencias para que el usuario elija manualmente.

---

## 7. Estándar de Normalización de Textos (Mayúsculas/Minúsculas)
Toda entrada de texto en módulos actuales y futuros debe cumplir de forma estricta y consistente la siguiente clasificación:

- **Campos que SIEMPRE van en MAYÚSCULAS:**
  - **Terceros:** Razón social, nombres, apellidos, nombre comercial, direcciones y referencias de ubicación.
  - **Almacén y Catálogo:** Nombres de ítems, códigos/SKU, categorías, marcas, unidades de medida y etiquetas.
  - **Organización y Operación:** Nombres de empresas, sucursales, almacenes, cargos, series/números de comprobantes y placas.
- **Campos que SIEMPRE van en minúsculas:**
  - Correos electrónicos (`mb_strtolower(trim($email), 'UTF-8')`) y nombres de usuario (cuando aplique).
- **Campos que NO se deben transformar (escritura libre o exacta):**
  - Contraseñas, tokens, rutas/URLs, nombres de archivos adjuntos, y campos de texto largo (observaciones, notas, motivos o descripciones extensas).
- **Implementación técnica obligatoria:**
  - **Frontend:** Usar la clase de Bootstrap `text-uppercase` solo en los `<input>` que correspondan. **PROHIBIDO** transformar el valor con JavaScript en el evento `input` para no mover el cursor al editar.
  - **Backend (fuente de verdad):** Normalizar en los `Services` o `Validators` de PHP usando `mb_strtoupper(trim($valor), 'UTF-8')` y `mb_strtolower(trim($valor), 'UTF-8')` (nunca `strtoupper` ni `strtolower`, para respetar tildes y la letra `Ñ`).


---

## 8. Estándares Obligatorios de UX Móvil y Tablas en Futuros Módulos
- **Botón `+ Agregar línea` al pie de la tabla:** En todo modal o formulario con líneas dinámicas (Ventas, Compras, Kardex, Listas de Precios y módulos futuros), el botón `+ Agregar línea` debe colocarse en el pie de la tabla (debajo de la última fila, a la izquierda de los totales/peso), haciendo scroll suave hacia la nueva fila y enfocando su selector de ítem.
- **Ordenamiento por último creado/modificado:** Los listados de catálogos maestros deben usar por defecto `ORDER BY COALESCE(updated_at, created_at) DESC, id DESC` para que el registro recién creado o editado aparezca siempre en la primera fila, con feedback visual breve (`.erp-row-highlight`, ~2s) al recargar.
- **Mobile-First estricto (`360px–430px`):** Tarjetas KPI en grilla 2x2 (`repeat(2, minmax(0, 1fr))` / `col-6`), modales complejos (`modal-lg` / `modal-xl`) con `modal-fullscreen-sm-down`, tablas envueltas en `.table-responsive` y cabeceras/filtros con `flex-wrap` para evitar cualquier desborde horizontal.
- **Rendimiento en modales (cero N+1 en frontend):** Prohibido disparar `fetch` individuales por fila al cargar modales de edición o detalle. Todo endpoint de `detalle` debe entregar los metadatos de cada línea para hidratar `Tom Select` localmente (`addOption` + `setValue(val, true)`), ejecutando en paralelo (`Promise.all`) las consultas independientes iniciales del modal.
