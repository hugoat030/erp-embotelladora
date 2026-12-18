<?php

declare(strict_types=1);

namespace App\Validators\Terceros;

use DateTimeImmutable;

class EmpleadoPerfilValidator
{
    public const GRUPOS_SANGUINEOS = ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'];

    /**
     * Valida y normaliza la ficha de identificación interna del empleado.
     *
     * @param array<string, mixed> $input
     * @return array{valid: bool, data: array<string, mixed>, errors: array<string, string>, message: ?string}
     */
    public function validateGuardar(array $input): array
    {
        $terceroId = (int) ($input['tercero_id'] ?? 0);
        $fechaNacimiento = $this->normalizarOpcional($input['fecha_nacimiento'] ?? null);
        $mostrarCumpleanos = array_key_exists('mostrar_cumpleanos', $input)
            ? filter_var($input['mostrar_cumpleanos'], FILTER_VALIDATE_BOOLEAN)
            : true;

        $emergNombre = $this->normalizarOpcional($input['emergencia_contacto_nombre'] ?? null);
        $emergParentesco = $this->normalizarOpcional($input['emergencia_parentesco'] ?? null);
        $emergTel = $this->normalizarTelefono($input['emergencia_telefono'] ?? null);
        $emergTelAlt = $this->normalizarTelefono($input['emergencia_telefono_alt'] ?? null);

        $grupoRaw = strtoupper(trim((string) ($input['grupo_sanguineo'] ?? '')));
        $grupoSanguineo = $grupoRaw !== '' ? $grupoRaw : null;
        $alergias = $this->normalizarOpcional($input['alergias_o_condiciones'] ?? null);

        $areaTrabajo = $this->normalizarOpcional($input['area_trabajo'] ?? null);
        $puestoInterno = $this->normalizarOpcional($input['puesto_interno'] ?? null);
        $fechaIngreso = $this->normalizarOpcional($input['fecha_ingreso'] ?? null);

        $errors = [];

        if ($terceroId <= 0) {
            $errors['tercero_id'] = 'El empleado especificado no es válido.';
        }

        if ($fechaNacimiento !== null) {
            $errNac = $this->validarFechaNacimiento($fechaNacimiento);
            if ($errNac !== null) {
                $errors['fecha_nacimiento'] = $errNac;
            }
        }

        if ($fechaIngreso !== null) {
            $errIng = $this->validarFechaIngreso($fechaIngreso);
            if ($errIng !== null) {
                $errors['fecha_ingreso'] = $errIng;
            }
        }

        if ($emergNombre !== null && (mb_strlen($emergNombre, 'UTF-8') < 2 || mb_strlen($emergNombre, 'UTF-8') > 120)) {
            $errors['emergencia_contacto_nombre'] = 'El nombre del contacto de emergencia debe tener entre 2 y 120 caracteres.';
        }

        if ($emergParentesco !== null && mb_strlen($emergParentesco, 'UTF-8') > 50) {
            $errors['emergencia_parentesco'] = 'El parentesco no puede superar los 50 caracteres.';
        }

        if ($emergTel !== null && mb_strlen($emergTel, 'UTF-8') > 25) {
            $errors['emergencia_telefono'] = 'El teléfono de emergencia no puede superar los 25 caracteres.';
        }

        if ($emergTelAlt !== null && mb_strlen($emergTelAlt, 'UTF-8') > 25) {
            $errors['emergencia_telefono_alt'] = 'El teléfono alterno no puede superar los 25 caracteres.';
        }

        // Coherencia mínima del contacto de emergencia para que sea utilizable en incidentes
        if ($emergNombre !== null && $emergTel === null) {
            $errors['emergencia_telefono'] = 'Ingresa el teléfono principal del contacto de emergencia.';
        } elseif ($emergTel !== null && $emergNombre === null) {
            $errors['emergencia_contacto_nombre'] = 'Ingresa el nombre del contacto de emergencia.';
        }

        if ($grupoSanguineo !== null && !in_array($grupoSanguineo, self::GRUPOS_SANGUINEOS, true)) {
            $errors['grupo_sanguineo'] = 'Selecciona un grupo sanguíneo válido.';
        }

        if ($alergias !== null && mb_strlen($alergias, 'UTF-8') > 255) {
            $errors['alergias_o_condiciones'] = 'Las alergias o condiciones médicas no pueden superar los 255 caracteres.';
        }

        if ($areaTrabajo !== null && mb_strlen($areaTrabajo, 'UTF-8') > 80) {
            $errors['area_trabajo'] = 'El área de trabajo no puede superar los 80 caracteres.';
        }

        if ($puestoInterno !== null && mb_strlen($puestoInterno, 'UTF-8') > 80) {
            $errors['puesto_interno'] = 'El puesto interno no puede superar los 80 caracteres.';
        }

        return [
            'valid'   => empty($errors),
            'data'    => [
                'tercero_id'                 => $terceroId,
                'fecha_nacimiento'           => $fechaNacimiento,
                'mostrar_cumpleanos'         => $mostrarCumpleanos,
                'emergencia_contacto_nombre' => $emergNombre,
                'emergencia_parentesco'      => $emergParentesco,
                'emergencia_telefono'        => $emergTel,
                'emergencia_telefono_alt'    => $emergTelAlt,
                'grupo_sanguineo'            => $grupoSanguineo,
                'alergias_o_condiciones'     => $alergias,
                'area_trabajo'               => $areaTrabajo,
                'puesto_interno'             => $puestoInterno,
                'fecha_ingreso'              => $fechaIngreso,
            ],
            'errors'  => $errors,
            'message' => empty($errors) ? null : (reset($errors) ?: 'Revisa los datos de la ficha del empleado.'),
        ];
    }

    private function validarFechaNacimiento(string $fecha): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m)) {
            return 'Ingresa una fecha de nacimiento válida (YYYY-MM-DD).';
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return 'La fecha de nacimiento ingresada no existe en el calendario.';
        }

        $dt = new DateTimeImmutable($fecha);
        $hoy = new DateTimeImmutable('today');
        if ($dt >= $hoy) {
            return 'La fecha de nacimiento debe ser anterior a la fecha actual.';
        }
        if ((int) $m[1] < 1920) {
            return 'Ingresa un año de nacimiento válido (desde 1920).';
        }

        return null;
    }

    private function validarFechaIngreso(string $fecha): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m)) {
            return 'Ingresa una fecha de ingreso válida (YYYY-MM-DD).';
        }
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return 'La fecha de ingreso ingresada no existe en el calendario.';
        }
        if ((int) $m[1] < 1960) {
            return 'Ingresa un año de ingreso válido.';
        }

        $dt = new DateTimeImmutable($fecha);
        $limiteFuturo = (new DateTimeImmutable('today'))->modify('+60 days');
        if ($dt > $limiteFuturo) {
            return 'La fecha de ingreso no puede superar los 60 días hacia el futuro.';
        }

        return null;
    }

    private function normalizarOpcional(mixed $valor): ?string
    {
        $limpio = trim((string) ($valor ?? ''));
        return $limpio !== '' ? $limpio : null;
    }

    private function normalizarTelefono(mixed $valor): ?string
    {
        $raw = trim((string) ($valor ?? ''));
        if ($raw === '') {
            return null;
        }

        $compacto = preg_replace('/[\s\-().]+/', '', $raw) ?? '';
        if (preg_match('/^9[0-9]{8}$/', $compacto)) {
            return '+51' . $compacto;
        }
        if (preg_match('/^51(9[0-9]{8})$/', $compacto, $m)) {
            return '+51' . $m[1];
        }
        if (preg_match('/^\+51(9[0-9]{8})$/', $compacto, $m)) {
            return '+51' . $m[1];
        }

        return $raw;
    }
}
