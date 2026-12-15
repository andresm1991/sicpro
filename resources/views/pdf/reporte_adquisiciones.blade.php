<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Reporte de adquisiciones</title>
    <style>
        /* Configuración general */
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            color: #333;
            margin: 0;
            padding: 0;
            line-height: 1.4;
            text-transform: uppercase;
        }

        /* Contenedor principal */
        .container {
            width: 100%;
            margin: 0 auto;
            padding: 20px;
            box-sizing: border-box;
        }

        /* Header */
        .header {
            display: flex;
            align-items: center;
            /* Alinea todos los elementos verticalmente */
            justify-content: space-between;
            /* Distribuye espacio entre los elementos */
            margin-bottom: 20px;
        }

        /* Logo */
        .header img {
            float: left;
            max-width: 150px;
            height: 150px;
            vertical-align: middle;
            /* Asegura alineación precisa */
        }

        /* Contenido central */
        .header .content {
            text-align: center;
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            margin-left: 20px;
        }

        .header .content small {
            display: block;
            font-size: 16px;
            font-weight: bold;
            margin: 5px 0;
        }

        /* Detalles del proyecto */
        .details {
            min-width: 300px;
        }

        .details small {
            display: block;
            font-size: 12px;
            margin: 5px 0;
        }

        /* Tabla */
        .tabla-actividades {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .tabla-actividades th,
        .tabla-actividades td {
            border: 1px solid black;
            padding: 8px;
            text-align: left;
            background-color: #fefeff;
        }

        .tabla-actividades th {
            background-color: #d6dce9;
        }

        /* style table header */
        .table-header {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .table-header th,
        .table-header td {
            border: 0;
            background-color: transparent;
        }

        .text-center {
            text-align: center !important;
        }

        .text-right {
            text-align: right !important;
        }

        ul {

            padding: 0 10px 0 10px;
        }


        /* Tabla */
        #table-resumen {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        #table-resumen th,
        #table-resumen td {
            border: 1px solid black;
            padding: 8px;
            text-align: left;
            background-color: #fefeff;
        }

        #table-resumen th {
            background-color: #d6dce9;
        }

        /* Ajustar el ancho de la primera columna */
        #table-resumen th:first-child,
        #table-resumen td:first-child {
            width: 100px;
            /* Ancho fijo para la primera columna */
            min-width: 100px;
            /* Evita que se achique más allá de este valor */
            max-width: 100px;
            /* Evita que se expanda más allá de este valor */
        }

        /* Ajustar el ancho de las demás columnas */
        #table-resumen th:nth-child(2),
        #table-resumen td:nth-child(2) {
            width: 80px;
        }

        /* Ajustar el ancho de las demás columnas */
        #table-resumen th:nth-child(3),
        #table-resumen td:nth-child(3) {
            width: 150px;
        }

        #table-resumen th:nth-child(4),
        #table-resumen td:nth-child(4) {
            width: 150px;
        }

        /* Ajustar el ancho de las demás columnas */
        #table-resumen th:nth-child(8),
        #table-resumen td:nth-child(8) {
            width: 1px;
        }

        #table-resumen th:nth-child(10),
        #table-resumen td:nth-child(10) {
            width: 80px;
        }

        /* Estilos para la marca de agua */
        .watermark {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            opacity: 0.2;
            /* Usar la imagen como fondo */
            background-position: center;
            background-size: cover;
            /* Ajustar la imagen para cubrir todo el fondo */
            background-repeat: no-repeat;
        }

        .watermark img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            /* Ajustar la imagen sin distorsión */
            position: absolute;
            top: 0;
            left: 0;
            z-index: -1;
            opacity: 0.2;
        }

        .bg-success {
            background-color: #28a745 !important;
        }
    </style>
</head>

<body>
    <!-- Marca de agua -->
    <div class="watermark">
        <img src="{{ logoBase64() }}" />
    </div>
    <div class="container">
        <table class="table-header">
            <tbody>
                <tr>
                    <td style="width: 1px;">
                        <img src="{{ logoBase64() }}" alt="Logo del Proyecto" width="150">
                    </td>
                    <td class="text-center">
                        <h2>Reporte de adquisiciones</h2>
                    </td>
                </tr>
                @if ($proveedor != '')
                    <tr>
                        <td colspan="2">
                            <strong>proveedor:
                                {{ isset($proveedor->razon_social) ? $proveedor->razon_social : $proveedor->apellidos . ' ' . $proveedor->nombres }}</strong>
                        </td>
                    </tr>
                @endif
                @if ($producto != '')
                    <tr>
                        <td colspan="2">
                            <strong>Producto: {{ $producto->descripcion }}</strong>
                        </td>
                    </tr>
                @endif

                @if ($fechas != '')
                    <tr>
                        <td colspan="2">
                            <strong>Fecha: {{ $fechas }}</strong>
                        </td>
                    </tr>
                @endif

            </tbody>
        </table>

        <table id="table-resumen">
            <tr>
                <th scope="col">fecha</th>
                <th scope="col">numero</th>
                <th scope="col">proveedor</th>
                <th scope="col">proyecto</th>
                <th scope="col">etapa</th>
                <th scope="col">estado</th>
                <th scope="col">tipo adquisicion</th>
                <th scope="col">factura</th>
                @if ($producto != '')
                    <th scope="col">cantidad</th>
                @endif
                <th scope="col">forma pago</th>
                <th scope="col">total</th>
                <th scope="col">necesidades</th>
            </tr>
            <tbody>
                @forelse ($query as $items)
                    <tr>
                        <td>{{ $items['adquisicion']->fecha }}</td>
                        <td>{{ $items['adquisicion']->numero }}</td>
                        <td>
                            @isset($items['adquisicion']->orden_recepcion)
                                {{ $items['adquisicion']->orden_recepcion->proveedor->razon_social }}
                            @endisset
                        </td>
                        <td>{{ $items['adquisicion']->proyecto->nombre_proyecto }}</td>
                        <td>{{ $items['adquisicion']->etapa->descripcion }}</td>
                        <td>{{ $items['adquisicion']->estado != 'Completado' ? 'Pendiente' : 'Completado' }}</td>
                        <td>{{ $items['adquisicion']->tipo_adquisicion }}</td>
                        <td>@php($facturaUrl = $items['adquisicion']->urlFactura())@if($facturaUrl)<a href="{{ $facturaUrl }}">{{ ($items['adquisicion']->factura ?? '') !== '' ? $items['adquisicion']->factura : 'Ver factura' }}</a>@else{{ $items['adquisicion']->factura ?? '' }}@endif</td>
                        @if ($producto != '')
                            <td>{{ $items['cantidad'] }}</td>
                        @endif
                        <td>
                            @isset($items['adquisicion']->orden_recepcion)
                                {{ $items['adquisicion']->orden_recepcion->forma_pago->descripcion }}
                            @endisset
                        </td>
                        <td>{{ $items['total'] }}</td>
                        <td>{{ $items['necesidad'] }}</td>
                    </tr>
                @empty
                @endforelse
            </tbody>
        </table>

        @if ($producto != '')
            <h2 class="text-right">Total Cantidades: <strong>
                    ${{ number_format($totalCantidades, 2) }}</strong></h2>
        @endif

        <h2 class="text-right">Total General: <strong>
                ${{ number_format($totalGeneral, 4) }}</strong></h2>

    </div>
</body>

</html>
