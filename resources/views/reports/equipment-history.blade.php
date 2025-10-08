<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Equipment History Report</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 20px; color: #333; }
        .header { text-align: center; border-bottom: 2px solid #007bff; padding-bottom: 20px; margin-bottom: 30px; }
        .header h1 { color: #007bff; margin: 0; }
        .section { margin-bottom: 28px; }
        .section h2 { color: #007bff; border-bottom: 1px solid #ddd; padding-bottom: 6px; }
        .grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
        .card { border: 1px solid #e5e7eb; border-radius: 6px; padding: 14px; background: #fafafa; }
        .label { font-size: 12px; color: #666; text-transform: uppercase; letter-spacing: .04em; }
        .value { font-size: 16px; font-weight: 600; margin-top: 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #e5e7eb; padding: 8px 10px; font-size: 13px; }
        th { background: #f3f4f6; text-align: left; }
        .footer { margin-top: 36px; text-align: center; font-size: 12px; color: #666; border-top: 1px solid #ddd; padding-top: 14px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Equipment History Report</h1>
        <div style="color:#666; margin-top:6px;">
            Serial: {{ $productSerial->serial_number ?? ('#' . $productSerial->id) }} — Product: {{ $productSerial->product->name ?? 'Unknown' }}
        </div>
    </div>

    <div class="section">
        <h2>Equipment Details</h2>
        <div class="grid-3">
            <div class="card">
                <div class="label">Organization</div>
                <div class="value">{{ $productSerial->organization->name ?? '—' }}</div>
            </div>
            <div class="card">
                <div class="label">Branch</div>
                <div class="value">{{ $productSerial->branch->name_en ?? $productSerial->branch->name ?? '—' }}</div>
            </div>
            <div class="card">
                <div class="label">Model</div>
                <div class="value">{{ $productSerial->product->model ?? '—' }}</div>
            </div>
        </div>
    </div>

    <div class="section">
        <h2>Maintenance KPIs</h2>
        <div class="grid-3">
            <div class="card">
                <div class="label">Total Tickets</div>
                <div class="value">{{ ($tickets ?? collect())->count() }}</div>
            </div>
            <div class="card">
                <div class="label">Completed Tickets</div>
                <div class="value">{{ ($tickets ?? collect())->where('status', \App\Enum\TicketStatusEnum::COMPLETED)->count() }}</div>
            </div>
            <div class="card">
                <div class="label">Last Maintenance</div>
                <div class="value">{{ $equipmentHistory?->last_completed_at?->format('Y-m-d H:i') ?? '—' }}</div>
            </div>
            <div class="card">
                <div class="label">Total Visits</div>
                <div class="value">{{ $equipmentHistory->total_visits ?? 0 }}</div>
            </div>
            <div class="card">
                <div class="label">MTTR (minutes)</div>
                <div class="value">{{ isset($equipmentHistory->mttr_minutes) ? number_format($equipmentHistory->mttr_minutes, 1) : '—' }}</div>
            </div>
            <div class="card">
                <div class="label">MTTR (hours)</div>
                <div class="value">{{ method_exists($equipmentHistory, 'getMttrInHours') ? number_format($equipmentHistory->getMttrInHours(), 2) : '—' }}</div>
            </div>
            <div class="card">
                <div class="label">MTBF (days)</div>
                <div class="value">{{ isset($equipmentHistory->mtbf_days) ? number_format($equipmentHistory->mtbf_days, 1) : '—' }}</div>
            </div>
        </div>
    </div>

    <div class="section">
        <h2>Completed Tickets</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:10%">ID</th>
                    <th style="width:22%">Completed At</th>
                    <th style="width:20%">Priority</th>
                    <th style="width:20%">Type</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse(($tickets ?? collect()) as $t)
                    <tr>
                        <td>#{{ $t->id }}</td>
                        <td>{{ $t->completed_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        <td>{{ $t->priority->value ?? '—' }}</td>
                        <td>{{ $t->type->value ?? '—' }}</td>
                        <td>{{ $t->status->value ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align:center; color:#666;">No completed tickets found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="footer">
        <p>Report generated on {{ now()->format('Y-m-d H:i:s') }}</p>
        <p>Maintenance Management System</p>
    </div>
</body>
</html>


