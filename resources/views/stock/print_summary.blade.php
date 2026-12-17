<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Stock Summary</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
        h1 { font-size: 16px; margin: 0 0 2px 0; color: #1e6b2a; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { background: #e9ecef; text-align: left; padding: 5px; border: 1px solid #bbb; }
        td { padding: 4px 5px; border: 1px solid #ccc; }
        .r { text-align: right; }
        .low { color: #b36b00; font-weight: bold; }
        .out { color: #c00; font-weight: bold; }
        tfoot td { font-weight: bold; background: #f4f4f4; }
    </style>
</head>
<body>
    <h1>Mico Ceylon Organics - Current Stock Summary</h1>
    <div class="muted">
        Printed on {{ $printedAt }} by {{ $printedBy }}<br>
        Filters: {{ count($filters) ? collect($filters)->map(fn ($v, $k) => "$k: $v")->implode('  |  ') : 'None (all items)' }}
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th><th>Item Code</th><th>Item Name</th><th>Type</th><th>Category</th>
                <th>UOM</th><th class="r">Qty On Hand</th><th class="r">Reorder Level</th>
                <th class="r">Stock Value (Rs.)</th><th>Stock Health</th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $row['code'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['type'] }}</td>
                    <td>{{ $row['category'] }}</td>
                    <td>{{ $row['uom'] }}</td>
                    <td class="r">{{ number_format($row['qty'], 3) }}</td>
                    <td class="r">{{ number_format($row['reorder'], 3) }}</td>
                    <td class="r">{{ number_format($row['value'], 2) }}</td>
                    <td class="{{ $row['health'] === 'Low Stock' ? 'low' : ($row['health'] === 'Out of Stock' ? 'out' : '') }}">
                        {{ $row['health'] }}
                    </td>
                </tr>
            @empty
                <tr><td colspan="10" style="text-align:center">No items match the selected filters.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="8" class="r">Total stock value</td>
                <td class="r">{{ number_format($totalValue, 2) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>
</body>
</html>