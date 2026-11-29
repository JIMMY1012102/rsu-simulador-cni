@extends('dwh.shell')

@php
    $seccion = 'modelo';
    $etiqueta = strtoupper($operacion);
@endphp

@section('dwh-page', 'OLAP · '.$etiqueta)

@section('dwh-content')
<div class="dwh-page-heading">
    <div><span class="dwh-eyebrow">Análisis multidimensional</span><h1>Operación OLAP · {{ $etiqueta }}</h1><p>Resultado calculado desde las tablas del Data Warehouse.</p></div>
</div>
<section class="dwh-panel">
    @if($resultado->isNotEmpty())
        <div class="dwh-table-wrap"><table class="dwh-table"><thead><tr>@foreach(array_keys((array)$resultado->first()) as $col)<th>{{ $col }}</th>@endforeach</tr></thead><tbody>
        @foreach($resultado as $row)<tr>@foreach((array)$row as $value)<td>{{ $value }}</td>@endforeach</tr>@endforeach
        </tbody></table></div>
    @else
        <div class="dwh-empty">No hay datos disponibles para esta operación.</div>
    @endif
</section>
<a class="cni-button cni-button--secondary" href="{{ route('dwh.admin', ['seccion' => 'modelo']) }}">Volver al modelo estrella</a>
@endsection
