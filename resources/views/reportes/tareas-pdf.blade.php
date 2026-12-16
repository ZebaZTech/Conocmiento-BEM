<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de tareas</title>
    <style>
        @page {
            margin: 24px 28px;
        }

        body {
            color: #1f2937;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9px;
        }

        h1 {
            font-size: 16px;
            margin: 0 0 4px;
        }

        .meta {
            color: #4b5563;
            margin-bottom: 8px;
        }

        .filtros {
            font-size: 8px;
            margin-bottom: 10px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        th {
            background: #e5e7eb;
            border: 1px solid #cbd5e1;
            font-size: 8px;
            padding: 5px;
            text-align: left;
        }

        td {
            border: 1px solid #e2e8f0;
            padding: 4px 5px;
            vertical-align: top;
        }

        tr:nth-child(even) td {
            background: #f8fafc;
        }

        .empty {
            color: #6b7280;
            padding: 16px;
            text-align: center;
        }
    </style>
</head>
<body>
    <h1>Reporte de tareas</h1>
    <div class="meta">Usuario: {{ $usuario }} | Generado: {{ $generadoEn }}</div>
    <div class="filtros">
        @if (empty($filtros))
            Sin filtros aplicados.
        @else
            @foreach ($filtros as $label => $value)
                {{ $label }}: {{ $value }}@if (! $loop->last) | @endif
            @endforeach
        @endif
    </div>

    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Título</th>
                <th>Estado</th>
                <th>Categoría</th>
                <th>Ciclos</th>
                <th>Creada</th>
                <th>Notas</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tareas as $tarea)
                <tr>
                    <td>{{ $tarea['id'] }}</td>
                    <td>{{ $tarea['titulo'] }}</td>
                    <td>{{ $tarea['estado'] }}</td>
                    <td>{{ $tarea['categoria'] }}</td>
                    <td>{{ $tarea['ciclos'] }}</td>
                    <td>{{ $tarea['creada'] }}</td>
                    <td>{{ $tarea['notas'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="empty">No hay tareas para los filtros seleccionados</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
