<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('dwh_configuracion', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 100)->unique();
            $table->string('valor', 100);
            $table->string('categoria', 60);
            $table->string('descripcion', 255)->nullable();
            $table->unsignedBigInteger('actualizado_por')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('dwh_configuracion')->insert([
            ['clave' => 'calidad_min_respuestas', 'valor' => '20', 'categoria' => 'calidad', 'descripcion' => 'Mínimo de respuestas correctas o incorrectas por pregunta.', 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'estabilidad_cv_verde', 'valor' => '10', 'categoria' => 'estabilidad', 'descripcion' => 'Variación porcentual máxima para semáforo verde.', 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'estabilidad_cv_amarillo', 'valor' => '20', 'categoria' => 'estabilidad', 'descripcion' => 'Variación porcentual máxima para semáforo amarillo.', 'created_at' => $now, 'updated_at' => $now],
            ['clave' => 'caida_br brusca_pct', 'valor' => '20', 'categoria' => 'eventos', 'descripcion' => 'Caída porcentual mínima para registrar evento de estabilidad.', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('dwh_configuracion');
    }
};
