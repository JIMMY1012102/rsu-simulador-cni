<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Seccion;
use App\Models\Usuario;
use App\Services\Admin\RegistroAlumnosService;
use App\Services\LectorAlumnosExcel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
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

    private function revisar(Request $request, RegistroAlumnosService $registro, LectorAlumnosExcel $lector): array
    {
        $request->validate(['archivo' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:5120']]);
        try {
            $filas = $lector->leer($request->file('archivo')->getRealPath());
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['archivo' => $e instanceof \RuntimeException ? $e->getMessage() : 'Revisa la estructura y la hoja Alumnos del Excel.']);
        }

        return $registro->preparar($filas);
    }

    public function validar(Request $request, LectorAlumnosExcel $lector, RegistroAlumnosService $registro)
    {
        $filas = $this->revisar($request, $registro, $lector);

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

    public function cargar(Request $request, LectorAlumnosExcel $lector, RegistroAlumnosService $registro)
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
        if (! $valido) {
            throw ValidationException::withMessages(['archivo' => 'Valida el archivo seleccionado antes de confirmar la importación.']);
        }
        try {
            $total = DB::transaction(function () use ($request, $lector, $token, $registro) {
                $filas = $this->revisar($request, $registro, $lector);
                if (($token['usuarios'] ?? []) !== array_column($filas, 'usuario')) {
                    throw ValidationException::withMessages(['archivo' => 'Los usuarios disponibles cambiaron. Valida nuevamente para revisar los nombres de usuario.']);
                }

                return $registro->registrar($filas);
            });
        } catch (QueryException $e) {
            // Nunca muestra consultas ni contraseñas en los errores de la interfaz.
            throw ValidationException::withMessages(['archivo' => 'No se importó ningún alumno. Revisa usuarios repetidos y secciones, y vuelve a validar.']);
        }

        return redirect()->route('admin.alumnos.index')->with('status', "Se agregaron {$total} alumnos con sus nombres, apellidos y sección.");
    }
}
