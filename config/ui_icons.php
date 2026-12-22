<?php

declare(strict_types=1);

/**
 * Diccionario centralizado de iconos (Bootstrap Icons).
 * Toda vista o componente PHP debe resolver iconos desde este archivo
 * en lugar de escribir clases `bi-*` manualmente.
 * Debe mantenerse sincronizado 1:1 con `public/assets/js/core/icons.js`.
 */
return [
    // Navegación principal y módulos
    'dashboard'        => 'bi bi-speedometer2',
    'seguridad'        => 'bi bi-shield-lock',
    'usuarios'         => 'bi bi-people',
    'cargos'           => 'bi bi-person-badge',
    'permisos'         => 'bi bi-key',
    'auditoria'        => 'bi bi-journal-text',
    'configuracion'    => 'bi bi-gear',
    'branding'         => 'bi bi-palette',
    'empresas'         => 'bi bi-building',
    'sucursales'       => 'bi bi-shop',
    'almacenes'        => 'bi bi-box-seam',
    'almacen'          => 'bi bi-boxes',
    'items'            => 'bi bi-upc-scan',
    'unidades'         => 'bi bi-rulers',
    'stock'            => 'bi bi-clipboard-data',
    'kardex'           => 'bi bi-arrow-left-right',
    'envases'          => 'bi bi-droplet',
    'reportes'         => 'bi bi-file-earmark-bar-graph',
    'compras'          => 'bi bi-bag-check',
    'ventas'           => 'bi bi-cart-check',
    'tesoreria'        => 'bi bi-safe2',
    'bancos'           => 'bi bi-bank',
    'billetera'        => 'bi bi-wallet2',
    'cxc'              => 'bi bi-arrow-down-left-circle',
    'cxp'              => 'bi bi-arrow-up-right-circle',
    'terceros'         => 'bi bi-person-lines-fill',
    'mi_cuenta'        => 'bi bi-person-circle',

    // Directorio de terceros y roles
    'cliente'          => 'bi bi-person-check',
    'proveedor'        => 'bi bi-truck',
    'distribuidor'     => 'bi bi-diagram-3',
    'empleado'         => 'bi bi-person-vcard',
    'documento'        => 'bi bi-card-heading',
    'ubicacion'        => 'bi bi-geo-alt',
    'cumpleanos'       => 'bi bi-cake2',
    'emergencia'       => 'bi bi-heart-pulse',
    'calendario'       => 'bi bi-calendar-event',
    'llamar'           => 'bi bi-telephone-outbound',
    'puesto'           => 'bi bi-briefcase',

    // Acciones CRUD y controles UI
    'crear'            => 'bi bi-plus-lg',
    'editar'           => 'bi bi-pencil-square',
    'ver'              => 'bi bi-eye',
    'ocultar'          => 'bi bi-eye-slash',
    'eliminar'         => 'bi bi-trash',
    'anular'           => 'bi bi-x-octagon',
    'duplicar'         => 'bi bi-copy',
    'bloquear'         => 'bi bi-shield-slash',
    'guardar'          => 'bi bi-check2-circle',
    'cancelar'         => 'bi bi-x-lg',
    'buscar'           => 'bi bi-search',
    'filtrar'          => 'bi bi-funnel',
    'limpiar'          => 'bi bi-eraser',
    'recargar'         => 'bi bi-arrow-clockwise',
    'exportar_pdf'     => 'bi bi-file-earmark-pdf',
    'exportar_excel'   => 'bi bi-file-earmark-excel',
    'imprimir'         => 'bi bi-printer',
    'subir'            => 'bi bi-upload',
    'descargar'        => 'bi bi-download',
    'adjunto'          => 'bi bi-paperclip',
    'comprobante'      => 'bi bi-receipt',
    'pendiente'        => 'bi bi-hourglass-split',
    'despacho'         => 'bi bi-truck',
    'proforma'         => 'bi bi-file-earmark-check',
    'peso'             => 'bi bi-speedometer',
    'regalo'           => 'bi bi-gift',
    'menu'             => 'bi bi-list',
    'cerrar'           => 'bi bi-x',
    'volver'           => 'bi bi-arrow-left',
    'chevron_izquierda'=> 'bi bi-chevron-left',
    'chevron_derecha'  => 'bi bi-chevron-right',
    'chevron_abajo'    => 'bi bi-chevron-down',

    // Movimientos de Kardex e inventario
    'entrada'          => 'bi bi-box-arrow-in-down',
    'salida'           => 'bi bi-box-arrow-up',
    'transferencia'    => 'bi bi-arrow-left-right',
    'ajuste'           => 'bi bi-sliders',
    'alerta_stock'     => 'bi bi-exclamation-triangle',
    'categorias'       => 'bi bi-tags',
    'conversion'       => 'bi bi-arrow-repeat',
    'lote'             => 'bi bi-qr-code-scan',
    'confirmar'        => 'bi bi-check2-all',
    'borrador'         => 'bi bi-file-earmark-text',
    'envase_lleno'     => 'bi bi-droplet-fill',
    'envase_vacio'     => 'bi bi-droplet',
    'envase_danado'    => 'bi bi-exclamation-octagon',
    'lavado'           => 'bi bi-stars',
    'moneda'           => 'bi bi-cash-coin',

    // Sesión y autenticación
    'login'            => 'bi bi-box-arrow-in-right',
    'logout'           => 'bi bi-box-arrow-right',
    'password'         => 'bi bi-lock',
    'dispositivos'     => 'bi bi-laptop',
    'reloj'            => 'bi bi-clock-history',

    // Estados y retroalimentación
    'activo'           => 'bi bi-check-circle-fill',
    'inactivo'         => 'bi bi-slash-circle-fill',
    'exito'            => 'bi bi-check-circle',
    'advertencia'      => 'bi bi-exclamation-triangle-fill',
    'error'            => 'bi bi-x-circle-fill',
    'info'             => 'bi bi-info-circle-fill',
    'vacio'            => 'bi bi-inbox',
    'cargando'         => 'bi bi-arrow-repeat',

    // Contacto y soporte
    'correo'           => 'bi bi-envelope',
    'telefono'         => 'bi bi-telephone',
    'enlace'           => 'bi bi-link-45deg',
    'copiar'           => 'bi bi-clipboard-check',
    'whatsapp'         => 'bi bi-whatsapp',
    'enviar'           => 'bi bi-send',
];
