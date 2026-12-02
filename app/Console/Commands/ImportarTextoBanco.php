<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ImportarTextoBanco extends Command
{
    protected $signature = 'banco:importar-texto {archivo=storage/app/ocr/banco_ocr.csv} {--dry-run}';

    protected $description = 'Importa texto OCR y presencia de gráficos al banco de preguntas.';

    public function handle(): int
    {
        $ruta = $this->argument('archivo');
        $manejador = @fopen($ruta, 'rb');
        if ($manejador === false) {
            $this->error("No se pudo abrir el archivo: {$ruta}");
            return self::FAILURE;
        }

        try {
            $cabeceras = fgetcsv($manejador);
            if ($cabeceras === false) {
                throw new RuntimeException('El CSV no contiene cabecera.');
            }
            $cabeceras[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cabeceras[0]);
            $indices = array_flip($cabeceras);
            foreach (['codigo', 'texto', 'tiene_grafico'] as $columna) {
                if (! array_key_exists($columna, $indices)) {
                    throw new RuntimeException("Falta la columna requerida: {$columna}");
                }
            }

            $filas = [];
            while (($fila = fgetcsv($manejador)) !== false) {
                $codigo = trim((string) ($fila[$indices['codigo']] ?? ''));
                if ($codigo === '') {
                    continue;
                }
                $texto = (string) ($fila[$indices['texto']] ?? '');
                $texto = preg_replace('/^\s*\d{1,3}\s*[.,);:]\s*/u', '', $texto);
                $texto = mb_substr(preg_replace('/\s+/u', ' ', trim($texto)), 0, 5000);
                $filas[] = [
                    'codigo' => $codigo,
                    'texto_extraido' => $texto === '' ? null : $texto,
                    'texto_tiene_grafico' => strtolower(trim((string) ($fila[$indices['tiene_grafico']] ?? ''))) === 'si',
                ];
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        } finally {
            fclose($manejador);
        }

        $actualizadas = 0;
        $vacias = 0;
        $noEncontrados = [];
        DB::transaction(function () use ($filas, &$actualizadas, &$vacias, &$noEncontrados) {
            foreach ($filas as $fila) {
                $pregunta = DB::table('preguntas')->where('codigo', $fila['codigo'])->first(['id']);
                if ($pregunta === null) {
                    if (count($noEncontrados) < 10) {
                        $noEncontrados[] = $fila['codigo'];
                    }
                    continue;
                }
                $actualizadas++;
                if ($fila['texto_extraido'] === null) {
                    $vacias++;
                }
                if (! $this->option('dry-run')) {
                    DB::table('preguntas')->where('id', $pregunta->id)->update([
                        'texto_extraido' => $fila['texto_extraido'],
                        'texto_tiene_grafico' => $fila['texto_tiene_grafico'],
                    ]);
                }
            }
        });

        $this->info('Actualizadas: '.$actualizadas.($this->option('dry-run') ? ' (simulación)' : ''));
        $this->info('Códigos no encontrados: '.(count($noEncontrados) ? implode(', ', $noEncontrados) : 'ninguno'));
        $this->info('Vacías: '.$vacias);
        return self::SUCCESS;
    }
}
