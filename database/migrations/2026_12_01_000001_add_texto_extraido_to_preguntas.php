<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('preguntas', function (Blueprint $table) {
            $table->text('texto_extraido')->nullable()->after('solucion');
            $table->boolean('texto_tiene_grafico')->default(false)->after('texto_extraido');
        });
    }

    public function down(): void
    {
        Schema::table('preguntas', function (Blueprint $table) {
            $table->dropColumn(['texto_extraido', 'texto_tiene_grafico']);
        });
    }
};
