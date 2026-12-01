<?php

namespace App\Services\Admin;

use App\Models\Seccion;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Reglas únicas para crear alumnos; las usan la importación por Excel y la confirmación desde el asistente. */
class RegistroAlumnosService
{
    public function preparar(array $filas): array
    {
        $vistos = [];
        $identidades = [];
        $errores = [];
        foreach ($filas as &$fila) {
            $fila['nombres'] = Str::squish($fila['nombres']);
            $fila['apellidos'] = Str::squish($fila['apellidos']);
            $validacion = Validator::make($fila, [
                'dni' => ['required', 'string', 'regex:/^[0-9]{8}$/D'],
                'apellidos' => ['required', 'string', 'max:100'],
                'nombres' => ['required', 'string', 'max:100'],
                'grado' => ['required', 'string', 'max:20'],
                'seccion' => ['required', 'string', 'max:10'],
            ], ['dni.regex' => 'El DNI debe contener exactamente 8 dígitos. Conserva los ceros iniciales.'], ['dni' => 'DNI', 'seccion' => 'sección']);
            foreach ($validacion->errors()->all() as $mensaje) {
                $errores[] = 'Fila '.$fila['fila'].': '.$mensaje;
            }
            $parte = static function (string $valor): string {
                $primero = preg_split('/\s+/u', trim($valor))[0] ?? '';
                return ucfirst(strtolower(preg_replace('/[^a-zA-Z]/', '', Str::ascii($primero))));
            };
            $nombre = $parte($fila['nombres']);
            $apellido = $parte($fila['apellidos']);
            if ($nombre === '' || $apellido === '') {
                $errores[] = 'Fila '.$fila['fila'].': nombres y apellidos deben contener letras para generar el usuario.';
            }
            $base = substr($nombre, 0, 24).'_'.substr($apellido, 0, 24);
            $usuario = $base;
            $numero = 2;
            while (isset($vistos[strtolower($usuario)]) || Usuario::whereRaw('LOWER(usuario) = ?', [strtolower($usuario)])->exists()) {
                $sufijo = '_'.$numero++;
                $usuario = substr($base, 0, 50 - strlen($sufijo)).$sufijo;
            }
            $vistos[strtolower($usuario)] = true;
            $fila['usuario'] = $usuario;
            $seccion = Seccion::where('grado', $fila['grado'])->where('nombre', $fila['seccion'])->where('activo', true)->first();
            if (!$seccion) {
                $errores[] = 'Fila '.$fila['fila'].': grado y sección no corresponden a una sección activa. Revisa la lista disponible.';
            }
            $fila['seccion_id'] = $seccion?->id;
            $nombres = Str::lower(Str::squish($fila['nombres']));
            $apellidos = Str::lower(Str::squish($fila['apellidos']));
            $identidad = json_encode([$nombres, $apellidos, $fila['seccion_id']]);
            $existente = $seccion && Usuario::where('rol', 'estudiante')->where('seccion_id', $seccion->id)
                ->whereRaw('LOWER(nombres) = ?', [$nombres])->whereRaw('LOWER(apellidos) = ?', [$apellidos])->exists();
            if (isset($identidades[$identidad]) || $existente) {
                $errores[] = 'Fila '.$fila['fila'].': ya hay un alumno con los mismos nombres y apellidos en esta sección. Revisa el registro para evitar duplicados.';
            }
            $identidades[$identidad] = true;
        }
        unset($fila);
        if ($errores) {
            throw ValidationException::withMessages(['archivo' => array_slice($errores, 0, 30)]);
        }
        return $filas;
    }

    public function registrar(array $filas): int
    {
        return DB::transaction(function () use ($filas) {
            // Mantiene activas las secciones durante toda la inserción.
            $ids = array_unique(array_column($filas, 'seccion_id'));
            if (Seccion::whereIn('id', $ids)->where('activo', true)->lockForUpdate()->get()->count() !== count($ids)) {
                throw ValidationException::withMessages(['archivo' => 'Una sección cambió. Valida otra vez el archivo.']);
            }
            foreach ($filas as $fila) {
                Usuario::create([
                    'usuario' => $fila['usuario'], 'password' => Hash::make($fila['dni']),
                    'apellidos' => $fila['apellidos'], 'nombres' => $fila['nombres'],
                    'seccion_id' => $fila['seccion_id'], 'rol' => 'estudiante', 'activo' => true,
                ]);
            }
            return count($filas);
        });
    }
}
