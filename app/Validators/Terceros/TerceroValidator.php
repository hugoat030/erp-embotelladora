<?php

declare(strict_types=1);

namespace App\Validators\Terceros;

use App\Core\TextNormalizer;

class TerceroValidator
{
    public const TIPOS_PERSONA = ['NATURAL', 'JURIDICA'];
    public const TIPOS_DOCUMENTO = ['DNI', 'RUC', 'CE', 'PASAPORTE', 'SIN_DOC'];
    public const ROLES_VALIDOS = ['CLIENTE', 'EMPLEADO', 'PROVEEDOR', 'DISTRIBUIDOR'];
    public const ORIGENES_VALIDOS = ['MANUAL', 'API_DNI', 'API_RUC', 'API_EDITADO'];

    /**
     * Catálogo 06 SUNAT: Tipos de documento de identidad.
     *
     * @var array<string, string>
     */
    public const CODIGO_SUNAT_POR_TIPO = [
        'DNI'       => '1',
        'CE'        => '4',
        'RUC'       => '6',
        'PASAPORTE' => '7',
        'SIN_DOC'   => '0',
    ];

    /**
     * Valida y normaliza el alta o edición de un tercero y sus roles múltiples.
     *
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, string>, message: ?string}
     */
    public function validateGuardar(array $input, bool $esEdicion = false): array
    {
        $id = (int) ($input['id'] ?? 0);
        $tipoDocumento = TextNormalizer::upper($input['tipo_documento'] ?? 'DNI');
        $esSinDoc = $tipoDocumento === 'SIN_DOC';
        $numeroRaw = trim((string) ($input['numero_documento'] ?? ''));

        if ($esSinDoc) {
            $numeroDocumento = null;
        } elseif (in_array($tipoDocumento, ['DNI', 'RUC'], true)) {
            $numeroDocumento = preg_replace('/\D+/', '', $numeroRaw) ?? '';
        } else {
            // CE y Pasaporte: alfanumérico estricto en mayúsculas (sin espacios ni guiones) para evitar duplicados disfrazados
            $numeroDocumento = TextNormalizer::upper(preg_replace('/[^A-Za-z0-9]+/', '', $numeroRaw) ?? '');
        }

        $tipoPersona = $esSinDoc
            ? 'NATURAL'
            : $this->resolverTipoPersona($tipoDocumento, (string) $numeroDocumento, (string) ($input['tipo_persona'] ?? ''));
        $codigoDocSunat = self::CODIGO_SUNAT_POR_TIPO[$tipoDocumento] ?? '1';
        $requiereRegularizacionFiscal = $esSinDoc;
        $confirmarDuplicadoSinDoc = filter_var($input['confirmar_duplicado_sin_doc'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $nombres = TextNormalizer::upperNullable($input['nombres'] ?? null);
        $apellidoPaterno = TextNormalizer::upperNullable($input['apellido_paterno'] ?? null);
        $apellidoMaterno = TextNormalizer::upperNullable($input['apellido_materno'] ?? null);
        $razonSocial = TextNormalizer::upperNullable($input['razon_social'] ?? null);
        $nombreComercial = TextNormalizer::upperNullable($input['nombre_comercial'] ?? null);

        $direccion = TextNormalizer::upperNullable($input['direccion'] ?? null);
        $ubigeoRaw = preg_replace('/\D+/', '', trim((string) ($input['ubigeo'] ?? ''))) ?? '';
        $ubigeo = $ubigeoRaw !== '' ? $ubigeoRaw : null;
        $departamento = TextNormalizer::upperNullable($input['departamento'] ?? null);
        $provincia = TextNormalizer::upperNullable($input['provincia'] ?? null);
        $distrito = TextNormalizer::upperNullable($input['distrito'] ?? null);

        $telefono = $this->normalizarTelefono($input['telefono'] ?? null);
        $correo = TextNormalizer::lowerNullable($input['correo'] ?? null);
        $observaciones = $this->normalizarOpcional($input['observaciones'] ?? null);

        $sucursalRaw = (int) ($input['sucursal_id'] ?? 0);
        $sucursalId = $sucursalRaw > 0 ? $sucursalRaw : null;

        $listaPrecioRaw = (int) ($input['lista_precio_id'] ?? 0);
        $listaPrecioId = $listaPrecioRaw > 0 ? $listaPrecioRaw : null;

        $origenDatos = TextNormalizer::upper($input['origen_datos'] ?? 'MANUAL');
        if (!in_array($origenDatos, self::ORIGENES_VALIDOS, true)) {
            $origenDatos = 'MANUAL';
        }

        $estadoSunat = TextNormalizer::upperNullable($input['estado_sunat'] ?? null);
        $condicionSunat = TextNormalizer::upperNullable($input['condicion_sunat'] ?? null);
        $roles = $this->normalizarRoles($input['roles'] ?? []);

        $errors = [];

        if ($esEdicion && $id <= 0) {
            $errors['id'] = 'El tercero seleccionado no es válido.';
        }

        if (!in_array($tipoDocumento, self::TIPOS_DOCUMENTO, true)) {
            $errors['tipo_documento'] = 'El tipo de documento seleccionado no es válido.';
        } elseif (!$esSinDoc) {
            $errorDoc = $this->validarNumeroDocumento($tipoDocumento, (string) $numeroDocumento);
            if ($errorDoc !== null) {
                $errors['numero_documento'] = $errorDoc;
            }
        }

        if ($esSinDoc) {
            $origenDatos = 'MANUAL';
            $estadoSunat = null;
            $condicionSunat = null;

            $tieneAlias = $nombreComercial !== null && mb_strlen($nombreComercial, 'UTF-8') >= 2;
            $tieneNombres = $nombres !== null && mb_strlen($nombres, 'UTF-8') >= 2;
            if (!$tieneAlias && !$tieneNombres) {
                $errors['nombre_comercial'] = 'Para clientes sin documento, ingresa un nombre comercial o alias (mín. 2 caracteres) o los nombres.';
            }
            if ($nombres !== null && mb_strlen($nombres, 'UTF-8') > 100) {
                $errors['nombres'] = 'Los nombres no pueden superar los 100 caracteres.';
            }
            if ($apellidoPaterno !== null && mb_strlen($apellidoPaterno, 'UTF-8') > 80) {
                $errors['apellido_paterno'] = 'El apellido paterno no puede superar los 80 caracteres.';
            }
            if ($apellidoMaterno !== null && mb_strlen($apellidoMaterno, 'UTF-8') > 80) {
                $errors['apellido_materno'] = 'El apellido materno no puede superar los 80 caracteres.';
            }
            if ($razonSocial !== null && mb_strlen($razonSocial, 'UTF-8') > 180) {
                $errors['razon_social'] = 'La razón social no puede superar los 180 caracteres.';
            }
            if ($telefono === null && $direccion === null) {
                $msgContacto = 'Ingresa al menos un teléfono o dirección/referencia para identificar al cliente sin documento.';
                $errors['telefono'] = $msgContacto;
                $errors['direccion'] = $msgContacto;
            }
        } elseif ($tipoPersona === 'JURIDICA') {
            $nombres = null;
            $apellidoPaterno = null;
            $apellidoMaterno = null;

            if ($razonSocial === null) {
                $errors['razon_social'] = 'La razón social es obligatoria para personas jurídicas.';
            } elseif (mb_strlen($razonSocial, 'UTF-8') < 3 || mb_strlen($razonSocial, 'UTF-8') > 180) {
                $errors['razon_social'] = 'La razón social debe tener entre 3 y 180 caracteres.';
            }
        } else {
            if ($nombres === null) {
                $errors['nombres'] = 'Los nombres son obligatorios para personas naturales.';
            } elseif (mb_strlen($nombres, 'UTF-8') < 2 || mb_strlen($nombres, 'UTF-8') > 100) {
                $errors['nombres'] = 'Los nombres deben tener entre 2 y 100 caracteres.';
            }

            if ($apellidoPaterno === null) {
                $errors['apellido_paterno'] = 'El apellido paterno es obligatorio para personas naturales.';
            } elseif (mb_strlen($apellidoPaterno, 'UTF-8') < 2 || mb_strlen($apellidoPaterno, 'UTF-8') > 80) {
                $errors['apellido_paterno'] = 'El apellido paterno debe tener entre 2 y 80 caracteres.';
            }

            if ($apellidoMaterno !== null && mb_strlen($apellidoMaterno, 'UTF-8') > 80) {
                $errors['apellido_materno'] = 'El apellido materno no puede superar los 80 caracteres.';
            }

            if ($razonSocial !== null && mb_strlen($razonSocial, 'UTF-8') > 180) {
                $errors['razon_social'] = 'La razón social no puede superar los 180 caracteres.';
            }
        }

        if ($nombreComercial !== null && mb_strlen($nombreComercial, 'UTF-8') > 150) {
            $errors['nombre_comercial'] = 'El nombre comercial no puede superar los 150 caracteres.';
        }

        if ($direccion !== null && mb_strlen($direccion, 'UTF-8') > 255) {
            $errors['direccion'] = 'La dirección no puede superar los 255 caracteres.';
        }

        if ($ubigeo !== null && !preg_match('/^\d{6}$/', $ubigeo)) {
            $errors['ubigeo'] = 'El ubigeo debe tener exactamente 6 dígitos.';
        }

        if ($departamento !== null && mb_strlen($departamento, 'UTF-8') > 80) {
            $errors['departamento'] = 'El departamento no puede superar los 80 caracteres.';
        }

        if ($provincia !== null && mb_strlen($provincia, 'UTF-8') > 80) {
            $errors['provincia'] = 'La provincia no puede superar los 80 caracteres.';
        }

        if ($distrito !== null && mb_strlen($distrito, 'UTF-8') > 80) {
            $errors['distrito'] = 'El distrito no puede superar los 80 caracteres.';
        }

        if ($telefono !== null && mb_strlen($telefono, 'UTF-8') > 25) {
            $errors['telefono'] = 'El teléfono no puede superar los 25 caracteres.';
        }

        if ($correo !== null && (mb_strlen($correo, 'UTF-8') > 120 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false)) {
            $errors['correo'] = 'Ingresa un correo electrónico válido.';
        }

        if ($observaciones !== null && mb_strlen($observaciones, 'UTF-8') > 1000) {
            $errors['observaciones'] = 'Las observaciones no pueden superar los 1000 caracteres.';
        }

        if ($estadoSunat !== null && mb_strlen($estadoSunat, 'UTF-8') > 40) {
            $estadoSunat = mb_substr($estadoSunat, 0, 40, 'UTF-8');
        }

        if ($condicionSunat !== null && mb_strlen($condicionSunat, 'UTF-8') > 40) {
            $condicionSunat = mb_substr($condicionSunat, 0, 40, 'UTF-8');
        }

        if (empty($roles)) {
            $errors['roles'] = 'Selecciona al menos un rol (Cliente, Empleado, Proveedor o Distribuidor).';
        } elseif ($tipoPersona === 'JURIDICA' && in_array('EMPLEADO', $roles, true)) {
            $errors['roles'] = 'Una persona jurídica (RUC 20) no puede tener asignado el rol de Empleado.';
        }

        $nombreCompleto = $this->construirNombreCompleto(
            $tipoPersona,
            $nombres,
            $apellidoPaterno,
            $apellidoMaterno,
            $razonSocial,
            $nombreComercial
        );

        return [
            'valid'   => empty($errors),
            'data'    => [
                'id'                             => $id,
                'sucursal_id'                    => $sucursalId,
                'lista_precio_id'                => $listaPrecioId,
                'tipo_persona'                   => $tipoPersona,
                'tipo_documento'                 => $tipoDocumento,
                'codigo_doc_sunat'               => $codigoDocSunat,
                'numero_documento'               => $numeroDocumento,
                'requiere_regularizacion_fiscal' => $requiereRegularizacionFiscal ? 1 : 0,
                'confirmar_duplicado_sin_doc'    => $confirmarDuplicadoSinDoc,
                'nombres'                        => $nombres,
                'apellido_paterno' => $apellidoPaterno,
                'apellido_materno' => $apellidoMaterno,
                'razon_social'     => $razonSocial,
                'nombre_comercial' => $nombreComercial,
                'nombre_completo'  => $nombreCompleto,
                'direccion'        => $direccion,
                'ubigeo'           => $ubigeo,
                'departamento'     => $departamento,
                'provincia'        => $provincia,
                'distrito'         => $distrito,
                'telefono'         => $telefono,
                'correo'           => $correo,
                'observaciones'    => $observaciones,
                'origen_datos'     => $origenDatos,
                'estado_sunat'     => $estadoSunat,
                'condicion_sunat'  => $condicionSunat,
                'roles'            => $roles,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa los datos del tercero.'),
        ];
    }

    /**
     * Valida los datos de entrada para una consulta externa de DNI o RUC.
     *
     * @param array<string, mixed> $input
     * @return array{
     *     valid: bool,
     *     data: array{tipo_documento: string, numero_documento: string, forzar_refresco: bool, excluir_id: ?int},
     *     errors: array<string, string>,
     *     message: ?string
     * }
     */
    public function validateConsultaDocumento(array $input): array
    {
        $tipoDocumento = TextNormalizer::upper($input['tipo_documento'] ?? '');
        $numeroDocumento = preg_replace('/\D+/', '', trim((string) ($input['numero_documento'] ?? ''))) ?? '';
        $forzarRefresco = filter_var($input['forzar_refresco'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $excluirRaw = (int) ($input['excluir_id'] ?? 0);
        $excluirId = $excluirRaw > 0 ? $excluirRaw : null;

        $errors = [];

        if (!in_array($tipoDocumento, ['DNI', 'RUC'], true)) {
            $errors['tipo_documento'] = 'La consulta automática está disponible solo para DNI o RUC.';
        } else {
            $errorDoc = $this->validarNumeroDocumento($tipoDocumento, $numeroDocumento);
            if ($errorDoc !== null) {
                $errors['numero_documento'] = $errorDoc;
            }
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'tipo_documento'   => $tipoDocumento,
                'numero_documento' => $numeroDocumento,
                'forzar_refresco'  => $forzarRefresco,
                'excluir_id'       => $excluirId,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Documento inválido para consulta.'),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array{id: int, estado: string}, errors: array<string, string>, message: ?string}
     */
    public function validateEstado(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $estado = TextNormalizer::upper($input['estado'] ?? '');
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'El tercero especificado no es válido.';
        }
        if (!in_array($estado, ['ACTIVO', 'INACTIVO'], true)) {
            $errors['estado'] = 'El estado solicitado no es válido.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => ['id' => $id, 'estado' => $estado],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Datos inválidos.'),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array{id: int}, errors: array<string, string>, message: ?string}
     */
    public function validateEliminar(array $input): array
    {
        $id = (int) ($input['id'] ?? 0);
        $errors = [];

        if ($id <= 0) {
            $errors['id'] = 'El tercero especificado no es válido.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => ['id' => $id],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Datos inválidos.'),
        ];
    }

    /**
     * Valida el algoritmo oficial de dígito verificador SUNAT (módulo 11) para RUC peruano.
     */
    public static function validarDigitoVerificadorRuc(string $ruc): bool
    {
        if (!preg_match('/^(10|15|16|17|20)\d{9}$/', $ruc)) {
            return false;
        }

        $factores = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;

        for ($i = 0; $i < 10; $i++) {
            $suma += ((int) $ruc[$i]) * $factores[$i];
        }

        $resto = $suma % 11;
        $calculado = 11 - $resto;
        if ($calculado === 10) {
            $calculado = 0;
        } elseif ($calculado === 11) {
            $calculado = 1;
        }

        return $calculado === (int) $ruc[10];
    }

    private function validarNumeroDocumento(string $tipoDocumento, string $numeroDocumento): ?string
    {
        if ($numeroDocumento === '') {
            return 'El número de documento es obligatorio.';
        }

        if ($tipoDocumento === 'DNI') {
            if (!preg_match('/^\d{8}$/', $numeroDocumento)) {
                return 'El DNI debe tener exactamente 8 dígitos numéricos.';
            }
            return null;
        }

        if ($tipoDocumento === 'RUC') {
            if (!preg_match('/^\d{11}$/', $numeroDocumento)) {
                return 'El RUC debe tener exactamente 11 dígitos numéricos.';
            }
            if (!preg_match('/^(10|15|16|17|20)/', $numeroDocumento)) {
                return 'El RUC peruano debe iniciar con 10, 15, 16, 17 o 20.';
            }
            if (!self::validarDigitoVerificadorRuc($numeroDocumento)) {
                return 'El RUC ingresado no supera la validación del dígito verificador SUNAT.';
            }
            return null;
        }

        if ($tipoDocumento === 'CE') {
            if (!preg_match('/^[A-Z0-9]{8,12}$/', $numeroDocumento)) {
                return 'El Carné de Extranjería debe tener entre 8 y 12 caracteres alfanuméricos sin espacios ni guiones (en Perú suele ser de 9 dígitos).';
            }
            return null;
        }

        if ($tipoDocumento === 'PASAPORTE') {
            if (!preg_match('/^[A-Z0-9]{6,15}$/', $numeroDocumento)) {
                return 'El Pasaporte debe tener entre 6 y 15 caracteres alfanuméricos sin espacios ni guiones.';
            }
            return null;
        }

        if (!preg_match('/^[A-Z0-9]{6,15}$/', $numeroDocumento)) {
            return 'Ingresa un número de documento alfanumérico válido (6 a 15 caracteres).';
        }

        return null;
    }

    private function resolverTipoPersona(string $tipoDocumento, string $numeroDocumento, string $tipoInput): string
    {
        if ($tipoDocumento === 'RUC') {
            if (str_starts_with($numeroDocumento, '20')) {
                return 'JURIDICA';
            }
            if (preg_match('/^(10|15|16|17)/', $numeroDocumento)) {
                return 'NATURAL';
            }
            $upper = TextNormalizer::upper($tipoInput);
            return in_array($upper, self::TIPOS_PERSONA, true) ? $upper : 'JURIDICA';
        }

        return 'NATURAL';
    }

    private function construirNombreCompleto(
        string $tipoPersona,
        ?string $nombres,
        ?string $apellidoPaterno,
        ?string $apellidoMaterno,
        ?string $razonSocial,
        ?string $nombreComercial = null
    ): string {
        if ($tipoPersona === 'JURIDICA') {
            return mb_substr((string) ($razonSocial ?? ''), 0, 220, 'UTF-8');
        }

        $partes = array_filter([
            $nombres,
            $apellidoPaterno,
            $apellidoMaterno,
        ], static fn (?string $p): bool => $p !== null && $p !== '');

        $completo = trim(implode(' ', $partes));
        if ($completo === '' && $razonSocial !== null) {
            $completo = $razonSocial;
        }
        if ($completo === '' && $nombreComercial !== null) {
            $completo = $nombreComercial;
        }

        return mb_substr($completo, 0, 220, 'UTF-8');
    }

    /**
     * @return array<int, string>
     */
    private function normalizarRoles(mixed $raw): array
    {
        $lista = [];
        if (is_array($raw)) {
            $lista = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $lista = explode(',', $raw);
        }

        $limpios = [];
        foreach ($lista as $item) {
            $rol = TextNormalizer::upper($item);
            if (in_array($rol, self::ROLES_VALIDOS, true) && !in_array($rol, $limpios, true)) {
                $limpios[] = $rol;
            }
        }

        sort($limpios);
        return $limpios;
    }

    private function normalizarOpcional(mixed $valor): ?string
    {
        $limpio = trim((string) ($valor ?? ''));
        return $limpio !== '' ? $limpio : null;
    }

    /**
     * Limpia espacios/símbolos en celulares peruanos de 9 dígitos (aceptándolos directamente sin exigir `+51`),
     * conservando también formatos con `+51` o teléfonos fijos válidos.
     */
    private function normalizarTelefono(mixed $valor): ?string
    {
        $raw = trim((string) ($valor ?? ''));
        if ($raw === '') {
            return null;
        }

        $compacto = preg_replace('/[\s\-().]+/', '', $raw) ?? '';
        if (preg_match('/^9[0-9]{8}$/', $compacto)) {
            return $compacto;
        }
        if (preg_match('/^\+51(9[0-9]{8})$/', $compacto)) {
            return $compacto;
        }

        return $raw;
    }
}
