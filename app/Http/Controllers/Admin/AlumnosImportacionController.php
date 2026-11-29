<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Seccion;
use App\Models\Usuario;
use App\Services\LectorAlumnosExcel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Throwable;

class AlumnosImportacionController extends Controller
{
    public function index()
    {
        $secciones = Seccion::where('activo', true)->orderBy('grado')->orderBy('nombre')->get();
        $alumnos = Usuario::with('seccion')->where('rol', 'estudiante')->orderBy('apellidos')->orderBy('nombres')->paginate(30);
        return view('admin.alumnos', compact('secciones', 'alumnos'));
    }

    public function actualizarSeccion(Request $request, int $alumno): RedirectResponse
    {
        $datos = $request->validate([
            'seccion_id' => [
                'required',
                'integer',
                Rule::exists('secciones', 'id')->where(fn ($query) => $query->where('activo', true)),
            ],
        ]);

        DB::transaction(function () use ($alumno, $datos) {
            $seccion = Seccion::query()
                ->whereKey((int) $datos['seccion_id'])
                ->where('activo', true)
                ->lockForUpdate()
                ->firstOrFail();

            $estudiante = Usuario::query()
                ->whereKey($alumno)
                ->where('rol', 'estudiante')
                ->lockForUpdate()
                ->firstOrFail();

            $estudiante->seccion_id = $seccion->id;
            $estudiante->save();
        });

        return redirect()->route('admin.alumnos.index')
            ->with('status', 'La sección del alumno se actualizó correctamente.');
    }

    public function plantilla(LectorAlumnosExcel $lector)
    {
        return response()->download($lector->plantilla(), 'Plantilla_Alumnos_CNI.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function revisar(Request $request, LectorAlumnosExcel $lector): array
    {
        $request->validate(['archivo' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:5120']]);
        try {
            $filas = $lector->leer($request->file('archivo')->getRealPath());
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['archivo' => $e instanceof \RuntimeException ? $e->getMessage() : 'Revisa la estructura y la hoja Alumnos del Excel.']);
        }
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

    public function validar(Request $request, LectorAlumnosExcel $lector)
    {
        $filas = $this->revisar($request, $lector);
        return response()->json([
            'total' => count($filas),
            'usuarios' => array_map(fn ($fila) => ['nombres' => $fila['nombres'], 'apellidos' => $fila['apellidos'], 'usuario' => $fila['usuario']], $filas),
            'validacion' => Crypt::encryptString(json_encode([
                'proposito' => 'importar-alumnos',
                'usuario' => $request->user('web')->id,
                'hash' => hash_file('sha256', $request->file('archivo')->getRealPath()),
                'vence' => now()->addMinutes(15)->timestamp,
                'usuarios' => array_column($filas, 'usuario'),
            ], JSON_THROW_ON_ERROR)),
        ]);
    }

    public function cargar(Request $request, LectorAlumnosExcel $lector)
    {
        $request->validate(['archivo' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:5120']]);
        try {
            $token = json_decode(Crypt::decryptString((string) $request->input('validacion')), true, 512, JSON_THROW_ON_ERROR);
            $valido = ($token['proposito'] ?? '') === 'importar-alumnos'
                && ($token['usuario'] ?? null) === $request->user('web')->id
                && ($token['vence'] ?? 0) > now()->timestamp
                && hash_equals((string) ($token['hash'] ?? ''), hash_file('sha256', $request->file('archivo')->getRealPath()));
        } catch (Throwable $e) {
            $valido = false;
        }
        if (!$valido) {
            throw ValidationException::withMessages(['archivo' => 'Valida el archivo seleccionado antes de confirmar la importación.']);
        }
        try {
            $total = DB::transaction(function () use ($request, $lector, $token) {
                $filas = $this->revisar($request, $lector);
                if (($token['usuarios'] ?? []) !== array_column($filas, 'usuario')) {
                    throw ValidationException::withMessages(['archivo' => 'Los usuarios disponibles cambiaron. Valida nuevamente para revisar los nombres de usuario.']);
                }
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
        } catch (QueryException $e) {
            // Nunca muestra consultas ni contraseñas en los errores de la interfaz.
            throw ValidationException::withMessages(['archivo' => 'No se importó ningún alumno. Revisa usuarios repetidos y secciones, y vuelve a validar.']);
        }
        return redirect()->route('admin.alumnos.index')->with('status', "Se agregaron {$total} alumnos con sus nombres, apellidos y sección.");
    }
}
