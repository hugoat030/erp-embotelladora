# DESIGN_SYSTEM.md — Sistema de Diseño Único del ERP Manufacturero

> **Regla Obligatoria:** Todo desarrollo frontend y de vistas PHP en `erp-embotelladora` debe cumplir estrictamente este documento en conjunto con `GEMINI.md`.
> **PROHIBIDO** inventar colores hexadecimales, escribir clases de Bootstrap Icons (`bi-*`) directamente en vistas o scripts de módulos, o crear estilos ad-hoc que dupliquen el núcleo visual. 

---

## 1. Principios de Diseño y Arquitectura de Assets
- **Mobile-First Industrial:** Interfaz clara, de alto contraste y cómoda tanto en escritorio de oficina como en tablets/celulares de planta y almacén.
- **Fuente Única de Verdad:**
  - **Tokens visuales:** `public/assets/css/core/tokens.css`
  - **Estilos núcleo:** `public/assets/css/core/` (`layout.css`, `sidebar.css`, `tables.css`, `components.css`)
  - **Estilos por dominio:** `public/assets/css/<dominio>/` (ej. `css/seguridad/login.css`)
  - **Iconos en PHP/Vistas:** `config/ui_icons.php`
  - **Iconos en JS (ES6):** `public/assets/js/core/icons.js`
  - **Librerías de terceros locales:** `public/assets/vendor/` (Bootstrap 5, Bootstrap Icons, SweetAlert2, Tom Select, Chart.js).

---

## 2. Paleta de Variables CSS (`public/assets/css/core/tokens.css`)

Todo color, espacio, tipografía, radio, sombra o capa `z-index` debe referenciarse usando `var(--erp-...)`.

### 2.1 Colores de Marca (Industrial Embotelladora)
| Variable CSS | Valor | Uso previsto |
|---|---|---|
| `--erp-primary` | `#0f4c81` | Color principal de marca, botones primarios, enlaces activos, encabezados clave |
| `--erp-primary-hover` | `#0b3a63` | Estado `:hover` de controles primarios |
| `--erp-primary-active` | `#082c4b` | Estado `:active` / foco presionado primario |
| `--erp-primary-soft` | `#e7f1fa` | Fondos suaves de resaltado o badges informativos de marca |
| `--erp-primary-contrast` | `#ffffff` | Texto sobre `--erp-primary` |
| `--erp-secondary` | `#0086a8` | Acento hídrico/embotelladora para acciones secundarias e indicadores |
| `--erp-secondary-hover` | `#006c88` | Estado `:hover` de controles secundarios |
| `--erp-secondary-soft` | `#e3f6fa` | Fondos suaves secundarios |
| `--erp-secondary-contrast` | `#ffffff` | Texto sobre `--erp-secondary` |

### 2.2 Colores Semánticos
| Variable CSS | Valor | Uso previsto |
|---|---|---|
| `--erp-success` | `#15803d` | Éxito, registros `ACTIVO`, entradas de inventario, stock saludable |
| `--erp-success-hover` | `#166534` | Estado `:hover` de acciones de éxito |
| `--erp-success-soft` | `#dcfce7` | Fondo de alertas/badges de éxito (`.erp-badge-success`) |
| `--erp-success-border` | `#86efac` | Borde de alertas/badges de éxito |
| `--erp-warning` | `#b45309` | Advertencias, stock en mínimo, ajustes de inventario, sesión por expirar |
| `--erp-warning-hover` | `#92400e` | Estado `:hover` de acciones de advertencia |
| `--erp-warning-soft` | `#fef3c7` | Fondo de alertas/badges de advertencia (`.erp-badge-warning`) |
| `--erp-warning-border` | `#fcd34d` | Borde de alertas/badges de advertencia |
| `--erp-danger` | `#b91c1c` | Errores, registros `INACTIVO`, anulaciones, salidas críticas, stock agotado |
| `--erp-danger-hover` | `#991b1b` | Estado `:hover` de acciones destructivas/anulación |
| `--erp-danger-soft` | `#fee2e2` | Fondo de alertas/badges de error (`.erp-badge-danger`) |
| `--erp-danger-border` | `#fca5a5` | Borde de alertas/badges de error |
| `--erp-info` | `#0369a1` | Información operativa, transferencias entre almacenes, ayudas contextuales |
| `--erp-info-hover` | `#075985` | Estado `:hover` informativo |
| `--erp-info-soft` | `#e0f2fe` | Fondo de alertas/badges informativos (`.erp-badge-info`) |
| `--erp-info-border` | `#7dd3fc` | Borde de alertas/badges informativos |

### 2.3 Neutrales, Superficies, Bordes y Sidebar
| Variable CSS | Valor | Uso previsto |
|---|---|---|
| `--erp-bg-body` | `#f3f6f9` | Fondo general de la aplicación |
| `--erp-bg-surface` | `#ffffff` | Tarjetas, modales, barra superior, fondo de tablas |
| `--erp-bg-surface-alt` | `#f8fafc` | Encabezados y pies de tabla, bloques secundarios |
| `--erp-bg-sidebar` | `#0f172a` | Fondo del Sidebar lateral oscuro |
| `--erp-bg-sidebar-hover` | `#1e293b` | Estado `:hover` de ítems del Sidebar |
| `--erp-bg-sidebar-active` | `#0f4c81` | Ítem activo del Sidebar |
| `--erp-border-color` | `#dce3ec` | Bordes estándar de tarjetas, inputs y filas |
| `--erp-border-strong` | `#cbd5e1` | Separadores destacados y encabezados de tabla |
| `--erp-border-sidebar` | `#1e293b` | Líneas divisorias dentro del Sidebar |

### 2.4 Tipografía, Espaciado, Radios, Sombras y Layout
- **Tipografía:** `--erp-font-sans` para interfaz general; `--erp-font-mono` (`.erp-mono`) para códigos SKU, documentos de Kardex, cantidades decimales y montos `PEN`.
- **Escala tipográfica:** `--erp-font-size-xs` (`0.75rem`), `--erp-font-size-sm` (`0.875rem`), `--erp-font-size-base` (`0.9375rem`), `--erp-font-size-lg` (`1.125rem`), `--erp-font-size-xl` (`1.375rem`).
- **Textos:** `--erp-text-primary` (`#0f172a`), `--erp-text-secondary` (`#475569`), `--erp-text-muted` (`#64748b`), `--erp-text-inverse` (`#ffffff`), `--erp-text-sidebar` (`#cbd5e1`), `--erp-text-sidebar-active` (`#ffffff`).
- **Espaciado:** `--erp-space-1` (`0.25rem`) hasta `--erp-space-6` (`2rem`).
- **Radios:** `--erp-radius-sm` (`0.375rem`), `--erp-radius-md` (`0.5rem`), `--erp-radius-lg` (`0.75rem`), `--erp-radius-pill` (`9999px`).
- **Sombras:** `--erp-shadow-sm`, `--erp-shadow-md`, `--erp-shadow-lg`.
- **Dimensiones:** `--erp-sidebar-width` (`260px`), `--erp-sidebar-collapsed-width` (`72px`), `--erp-topbar-height` (`60px`).
- **Z-index:** `--erp-z-topbar` (`1020`), `--erp-z-sidebar` (`1030`), `--erp-z-modal-backdrop` (`1050`), `--erp-z-modal` (`1055`), `--erp-z-toast` (`1080`).
- **Bootstrap 5:** `tokens.css` reasigna las variables `--bs-primary`, `--bs-secondary`, `--bs-success`, `--bs-warning`, `--bs-danger`, `--bs-info`, `--bs-body-bg`, `--bs-body-color`, `--bs-border-color` y `--bs-body-font-family` para que todos los componentes de Bootstrap respeten la paleta del ERP.

---

## 3. Semántica de Colores del Dominio Industrial

| Contexto de Negocio | Semántica | Token / Clase recomendada |
|---|---|---|
| Registro habilitado (`ACTIVO`) | Éxito | `--erp-success` / `.erp-badge-success` |
| Registro deshabilitado (`INACTIVO`) | Peligro / Neutral crítico | `--erp-danger` / `.erp-badge-danger` |
| Kardex: **Entrada** de almacén | Éxito | `--erp-success` / `.erp-badge-success` |
| Kardex: **Salida** de almacén | Peligro | `--erp-danger` / `.erp-badge-danger` |
| Kardex: **Transferencia** entre almacenes | Información | `--erp-info` / `.erp-badge-info` |
| Kardex: **Ajuste** justificado | Advertencia | `--erp-warning` / `.erp-badge-warning` |
| Kardex: **Anulación** / contra-movimiento | Peligro | `--erp-danger` / `.erp-badge-danger` |
| Stock por encima del mínimo | Éxito | `--erp-success` / `.erp-badge-success` |
| Stock igual o cercano al mínimo | Advertencia | `--erp-warning` / `.erp-badge-warning` |
| Stock en `0.0000` o crítico | Peligro | `--erp-danger` / `.erp-badge-danger` |
| Envases retornables (llenos / vacíos / dañados) | Éxito / Info / Peligro | `.erp-badge-success` / `.erp-badge-info` / `.erp-badge-danger` |
| Aviso de inactividad de sesión (`-2 min`) | Advertencia | `--erp-warning` |

---

## 4. Uso Obligatorio de Iconos (`config/ui_icons.php` y `js/core/icons.js`)

Queda estrictamente prohibido escribir clases como `<i class="bi bi-pencil-square"></i>` directamente en vistas PHP o archivos JS de dominio. Todos los iconos se resuelven por **clave semántica**.

### 4.1 Sincronización 1:1
- Cada vez que se necesite un icono nuevo, se debe registrar con la **misma clave semántica** tanto en `config/ui_icons.php` como en `public/assets/js/core/icons.js`.

### 4.2 Uso en PHP / Vistas (`config/ui_icons.php`)
```php
<?php
$icons = require dirname(__DIR__, 3) . '/config/ui_icons.php';
?>
<button type="button" class="btn btn-primary">
    <i class="<?= htmlspecialchars($icons['crear'], ENT_QUOTES, 'UTF-8') ?> me-1" aria-hidden="true"></i>
    Nuevo registro
</button>
```
*(Cuando se implemente el helper global de vistas en `app/Views/components/`, las vistas lo consumirán a través de dicho componente o helper sin repetir la carga manual).*

### 4.3 Uso en JavaScript ES6 (`public/assets/js/core/icons.js`)
```javascript
import { getIconClass, renderIcon } from '../core/icons.js';

// Renderizado directo
const editBtnHtml = `<button class="btn btn-sm btn-outline-primary">${renderIcon('editar', 'me-1')}Editar</button>`;

// Obtención de clase
const iconClass = getIconClass('exportar_excel');
```

---

## 5. Estándares de Tablas, Estados y Formularios
- **Tablas (`.erp-table-card`, `.erp-table`):**
  - Paginación en servidor con selector `10, 25, 50, 100` y leyenda `"Mostrando X–Y de Z registros"`.
  - Buscador con *debounce* de `300ms` y botón `"Limpiar filtros"` con icono `limpiar`.
  - 3 estados explícitos obligatorios dentro de `.erp-table-state`: **Cargando** (`cargando`), **Vacío** (`vacio`) y **Error** (`error`).
- **Formularios y Modales:**
  - Prevención de doble envío (deshabilitar botón + spinner) gestionada en `public/assets/js/core/forms.js`.
  - Aviso de cambios sin guardar antes de cerrar modales o abandonar formularios modificados.
  - Valores numéricos y monetarios alineados a la derecha con clase `.erp-mono` y formato regional `S/ 1,250.50` / `dd/mm/yyyy HH:mm`.
  - **Modales Mobile-First sin ruido visual:** No incluir subtítulos de ayuda (`form-text`) debajo de inputs cuando `label` y `placeholder` ya son claros. Evitar recuadros o banners informativos extensos dentro de modales.
  - **Uniformidad de controles en modales:** Todos los inputs, selects y campos de fecha dentro de un mismo formulario modal deben compartir exactamente el mismo tamaño (`form-control` / `form-select` o todos `-sm`), misma altura y alineación de etiquetas/filas (usar `align-items-end` cuando una columna tenga switches u otros elementos junto al label).
  - **Acciones compactas en móvil (`< 576px`):** Usar íconos o textos cortos en botones auxiliares de formularios (`d-none d-sm-inline` / etiqueta corta en `d-sm-none`) y botones de footer expandibles (`flex-fill flex-sm-grow-0`).
  - **Centralización RBAC:** Todo control de acceso a módulos, acciones y visibilidad del sidebar se gestiona exclusivamente desde Cargos/Permisos (`PermisoResolverService` / `SidebarService`). No agregar switches de permisos o alcances dispersos en formularios de usuarios u otros maestros salvo indicación explícita.
## Criterios de Uso: Tom Select, Filtros Escalables y SweetAlert2
- **Tom Select (`public/assets/vendor/tom-select/` + `public/assets/js/core/select.js`):**
  - **Búsqueda remota obligatoria (`createRemoteSelect`):** Usar siempre en catálogos no acotados o que pueden crecer a cientos/miles de registros (`usuarios`, `ítems`, `clientes`, `proveedores`, `documentos`). Prohibido inyectar todos los registros como `<option>` en el HTML; exponer un endpoint ligero `?q=...&limit=20` con *debounce* de `300ms`.
  - **Búsqueda local (`createSearchSelect`):** Usar en catálogos medianos/dinámicos (`cargos`, `sucursales`, `almacenes`, `entidades`, `acciones`) o selección múltiple filtrable. Cuando exista dependencia jerárquica (ej. `Entidad → Acción`, `Sucursal → Almacén`), encadenar con `replaceSelectOptions`.
  - **Controles nativos (`<select>`):** Mantener `<select>` nativo en opciones cortas fijas (2–5 opciones como `estado`, `tipo`, `per_page`) y evitar Tom Select dentro de cada fila de tablas grandes.
  - **Limpieza de filtros:** `table.js` limpia automáticamente tanto controles nativos como instancias de Tom Select al pulsar `"Limpiar filtros"`.
  - **Reglas técnicas obligatorias (evitar regresiones UI):**
    - Instanciar siempre a través de `js/core/select.js` (prohibido llamar `new TomSelect(...)` directamente en scripts de módulos).
    - **PROHIBIDO pasar `wrapperClass: ''` (cadena vacía):** Todo selector Tom Select debe recibir explícitamente una clase oficial de contenedor según su contexto:
      - Toolbars/filtros: `erp-ts-filter` o `erp-ts-filter-wide` (altura fija `31px`).
      - Formularios/modales estándar (`form-select`): `erp-ts-modal-single` (ancho `100%`, altura fija `38px`).
      - Tablas de detalle o campos compactos dentro de modales (`form-select-sm`, ej. líneas de Kardex): `erp-ts-modal-sm` (ancho `100%`, altura fija `31px`).
      - Selección múltiple con chips: `erp-ts-multi`.
      - *Motivo:* sin clase de contenedor y sin `flex-wrap: nowrap !important` + `min-width: 0` + `overflow: hidden` en `.ts-control` y `.item`, Tom Select hereda `flex-wrap: wrap` de Bootstrap 5, provocando que al escribir o seleccionar un texto/SKU largo el `<input>` salte de línea y engrose el campo.
    - Mantener `allowEmptyOption: false` y no agregar opciones `{ value: '' }` en `addOption`/`replaceSelectOptions`: así `<option value="">` actúa exclusivamente como *placeholder* en una sola línea (sin aparecer preseleccionado ni mostrar `×` al iniciar).
    - En estilos sobre `tom-select.bootstrap5.min.css`, **no** retirar `border` ni `background-image` de `.ts-wrapper.form-select`, ya que Bootstrap 5 quita el borde al `.ts-control` interno con `!important` y depende del wrapper para borde, flecha, foco y alineación en una línea; usar `dropdownParent: 'body'` fuera de modales (o el elemento `.modal` dentro de modales) para evitar recortes por `.erp-table-card { overflow: hidden }` o `.table-responsive`.
    - **Reposicionamiento automático al hacer scroll:** Todo Tom Select instanciado vía `js/core/select.js` (`createSearchSelect`, `createRemoteSelect`, `createMultiSelect`) con `dropdownParent: 'body'` queda cubierto automáticamente por `attachDropdownReposition(...)`, que reposiciona el menú en `scroll`/`resize` y lo cierra limpiamente si el control sale del área visible de `.modal-body`. No replicar listeners manuales en scripts de módulos.
    - **Etiqueta limpia en selectores de ítems:** En todos los selectores Tom Select de ítems (`/almacen/items/buscar`), mostrar únicamente el nombre del producto (sin prefijo de SKU), manteniendo la búsqueda por SKU activa en backend.
- **SweetAlert2 (`public/assets/js/core/ui.js`):** Usar en confirmaciones de acciones críticas/destructivas (anular con motivo, desactivar, cerrar sesión global) y alertas relevantes de éxito/error del sistema. Los avisos rápidos de éxito/error/información deben usar **Toasts** (`mostrarToast`). NO usar para errores campo a campo en formularios (mostrar debajo del input), ni para filtros/paginación de tablas, ni para el modal de inactividad ("¿Sigues ahí?").
- **Prohibición de Diálogos Nativos:** PROHIBIDO usar `window.alert`, `window.confirm`, `window.prompt` o el evento `beforeunload` para advertir cambios sin guardar. En formularios que requieran advertencia de salida, `trackUnsavedChanges` (`js/core/forms.js`) intercepta la navegación interna (clics en enlaces del ERP) mostrando un SweetAlert2.
- **Patrón Compacto de Columna `ACCIONES` en Tablas Operativas:** Dejar máximo **2 botones directos visibles** (ej. `Ver detalle` e `Imprimir` cuando aplique) y agrupar el resto de acciones secundarias/contextuales en un menú desplegable `⋮` (`mas_acciones`) con `data-bs-popper-config='{"strategy":"fixed"}'` para evitar recortes dentro de `.table-responsive`.
- **Convención Semántica de Colores en Botones de `ACCIONES`:**
  - **Editar:** Azul (`btn-outline-primary`).
  - **Desactivar / Inactivar:** Ámbar (`btn-outline-warning`), diferenciándolo visualmente del borrado.
  - **Activar:** Verde (`btn-outline-success`).
  - **Eliminar:** Rojo (`btn-outline-danger`).
- **Regla de Sucursal Única en Formularios y Tablas:** Ocultar selectores y etiquetas/subtítulos visuales de sucursal mientras solo exista **1 sucursal activa** en el sistema (preseleccionándola en formularios cuando aplique); mostrarlos automáticamente cuando existan **2 o más sucursales activas**.
- **Cabeceras Operativas y Dropdown `Reportes`:** En cabeceras de módulos operativos debe existir máximo **1 botón sólido principal** (azul `btn-primary`). Las exportaciones (`Exportar Excel`, `Exportar PDF`) y el enlace al `Centro de Reportes` (`/almacen/reportes`) se agrupan en un único botón desplegable neutro (`btn-outline-secondary dropdown-toggle` con texto `Reportes`).
- **Responsive Móvil Obligatorio:** Las tarjetas KPI deben mostrarse en cuadrícula **2x2** (`repeat(2, minmax(0, 1fr))` / `col-6`) en pantallas `< 576px`; las cabeceras y barras de filtros deben usar `flex-wrap gap-2` para evitar desbordes horizontales; los modales operativos y de detalle grandes deben incluir `modal-fullscreen-sm-down` y envolver todas sus tablas internas en `.table-responsive`.
- **Modales de Detalle y Tablas Dinámicas:** Las tablas dentro de modales no deben repetir datos ya visibles en la cabecera (ej. `Almacén` salvo en Transferencias, o `Sentido`), y deben ocultar dinámicamente las columnas condicionales (`Vencimiento`, `Costos`) cuando no apliquen.
- **Lenguaje de Negocio en UI:** Prohibido mostrar jerga técnica o códigos internos en textos visibles (ej. `ACID`, `Atómico`, `CONTRA_MOVIMIENTO`); usar siempre etiquetas legibles en español operativo.

- **Botón `+ Agregar línea` siempre al pie de la tabla:** En todo modal o formulario con tabla de líneas dinámicas (Ventas, Compras, Kardex, Listas de Precios, etc.), el botón `+ Agregar línea` debe ubicarse en el **pie de la tabla** (debajo de la última fila, a la izquierda del bloque de totales/peso), nunca en la cabecera superior. Al agregar una fila, hacer scroll suave automático hacia ella y enfocar el selector de ítem.
- **Ordenamiento por última actividad en listados maestros:** Todos los listados de catálogos/maestros (`Ítems`, `Terceros`, `Usuarios`, `Empresas`, `Sucursales`, `Almacenes`, `Unidades`, `Categorías`, `Listas de Precios`) deben ordenarse por defecto con `ORDER BY COALESCE(updated_at, created_at) DESC, id DESC` para mostrar siempre primero el registro recién creado o editado, aplicando opcionalmente el resaltado suave `.erp-row-highlight` (~2s) vía `highlightTableRow` / `resetToFirstPage({ highlightFirst: true })` en `js/core/table.js`.
- **Cumplimiento estricto Mobile-First (`360px–430px`):** Todo nuevo módulo debe garantizar tarjetas KPI en grilla 2x2 (`repeat(2, minmax(0, 1fr))` / `col-6`), modales complejos con `modal-fullscreen-sm-down`, tablas envueltas en `.table-responsive` y cabeceras/barras de filtros con `flex-wrap` para cero desborde horizontal.
- **Campos numéricos (`<input type="number">`):**
  - El cambio de valor por rueda del mouse (`wheel`) está bloqueado globalmente en `js/core/sidebar.js` (`event.preventDefault()` + `active.blur()` con `{ passive: false }`) para evitar modificaciones accidentales de cantidades o precios.
  - Los campos de **Cantidad** en líneas nuevas nacen siempre vacíos (`value=""` con `placeholder="0"`), nunca prellenados con `1`.
  - Los campos numéricos con valor por defecto (precios, bonificaciones, montos) seleccionan su contenido automáticamente al recibir foco (`onfocus="this.select()"`).
- **Prohibido el patrón N+1 en modales y `Tom Select`:**
  - Nunca disparar peticiones `fetch` individuales por fila (dentro de bucles `for` / `forEach` / `for...of`) al abrir un modal de edición o detalle.
  - Todo endpoint de `detalle` debe incluir en una sola respuesta los metadatos necesarios de cada línea (etiqueta/nombre del ítem, `unidad_id`, unidades/conversiones, pesos y referencias) para hidratar `Tom Select` localmente con `addOption(...)` y `setValue(val, true)`.
  - Las llamadas independientes al abrir un modal deben ejecutarse en paralelo con `Promise.all`.

---

## 6. Estándar de Reportes y Mantenibilidad Global

Todo reporte gerencial, operativo o comercial del ERP debe cumplir sin excepción estas 5 reglas obligatorias para evitar motores paralelos y garantizar uniformidad visual:

1. **Centro de Reportes único (`/almacen/reportes`):**
   - Todos los reportes viven centralizados como tarjetas en el **Centro de Reportes** (`app/Views/almacen/reportes.php` + `public/assets/js/almacen/reportes.js`), siguiendo siempre el flujo único: **tarjeta → clic → modal de filtros (`#modalGenerarReporte`) → exportar PDF o Excel (`.xlsx`)**.
   - Queda prohibido crear pantallas de reportes aisladas o motores de exportación paralelos dentro de cada módulo.
2. **Atajos contextuales desde módulos (`?abrir=<clave>&...`):**
   - El botón `Reportes` en la cabecera de cada módulo redirige a la ruta del Centro de Reportes pasando parámetros en la URL (ej. `/almacen/reportes?abrir=listas_precios&lista_id=1`).
   - Al detectar `?abrir=<clave>`, el Centro de Reportes precarga automáticamente los filtros recibidos en la URL y abre de inmediato el modal de ese reporte.
3. **Uniformidad PDF (`print_header.php`, `print.css`, `PdfService.php`):**
   - Todo PDF debe reutilizar `app/Views/components/print_header.php`, `public/assets/css/core/print.css` (compilado junto con `tokens.css` mediante `PdfService::obtenerCssCorporativo()`) y `app/Services/Documentos/PdfService.php` para mantener el mismo logo en Base64, franja de identidad, tipografía, paleta y tablas.
   - En reportes comerciales pensados para compartir con clientes (como **Tarifarios / Listas de Precios** o cotizaciones), se deben **omitir datos internos** (usuario que imprime, SKUs o códigos internos de base de datos y pie de auditoría interna).
4. **Uniformidad Excel (`.xlsx`):**
   - Todo archivo `.xlsx` generado con `PhpSpreadsheet` debe iniciar con el encabezado corporativo estándar: **Empresa (Razón Social y RUC)**, **título del reporte**, **filtros aplicados** y **fecha/hora de generación** (`dd/mm/yyyy HH:mm`).
   - Debajo del encabezado se renderiza una tabla limpia con autofiltro (`setAutoFilter`) lista para filtrar, montos numéricos tipados y sanitización obligatoria contra inyección de fórmulas (`=`, `+`, `-`, `@`, `TAB`).
5. **Tematización global sin estilos fijos:**
   - Usar siempre las variables de `public/assets/css/core/tokens.css` y las clases oficiales `.erp-*` / `.pdf-*` de `print.css`.
   - Queda prohibido escribir colores hexadecimales fijos (`#hex`) o atributos `style="..."` innecesarios en vistas PHP, asegurando que cualquier cambio futuro de identidad o tema se aplique globalmente en pantalla y en PDFs.

