<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Branch Metrics Report</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 20px; color: #333; }
        .header { text-align: center; border-bottom: 2px solid #007bff; padding-bottom: 20px; margin-bottom: 30px; }
        .header h1 { color: #007bff; margin: 0; }
        .meta { text-align: center; color: #666; margin-top: 6px; }
        .section { margin-bottom: 28px; }
        .section h2 { color: #007bff; border-bottom: 1px solid #ddd; padding-bottom: 6px; }
        .grid-4 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
        .card { border: 1px solid #e5e7eb; border-radius: 6px; padding: 14px; background: #fafafa; }
        .label { font-size: 12px; color: #666; text-transform: uppercase; letter-spacing: .04em; }
        .value { font-size: 20px; font-weight: bold; margin-top: 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #e5e7eb; padding: 8px 10px; font-size: 13px; }
        th { background: #f3f4f6; text-align: left; }
        .footer { margin-top: 36px; text-align: center; font-size: 12px; color: #666; border-top: 1px solid #ddd; padding-top: 14px; }
    </style>
    
</head>
<body>
    <div class="header">
        <h1>Branch Metrics Report</h1>
        <div class="meta">
            <div>
                Branch: {{ $branch->name_en ?? $branch->name ?? ('#' . $branch->id) }}
                @if($branch->organization)
                    — Organization: {{ $branch->organization->name ?? '' }}
                @endif
            </div>
            <div>
                @if(($filters['date_from'] ?? null) || ($filters['date_to'] ?? null))
                    Period: {{ $filters['date_from'] ?? '—' }} → {{ $filters['date_to'] ?? '—' }}
                @else
                    Period: All time
                @endif
            </div>
        </div>
    </div>

    <div class="section">
        <h2>Summary</h2>
        <div class="grid-4">
            <div class="card">
                <div class="label">Total Tickets</div>
                <div class="value">{{ $metrics['total_tickets'] ?? 0 }}</div>
            </div>
            <div class="card">
                <div class="label">Completed</div>
                <div class="value">{{ $metrics['completed_tickets'] ?? 0 }}</div>
            </div>
            <div class="card">
                <div class="label">Pending</div>
                <div class="value">{{ $metrics['pending_tickets'] ?? 0 }}</div>
            </div>
            <div class="card">
                <div class="label">Completion Rate</div>
                <div class="value">{{ isset($metrics['completion_rate']) ? number_format($metrics['completion_rate'] * 100, 1) : '0.0' }}%</div>
            </div>
        </div>
    </div>

    <div class="section">
        <h2>Service Efficiency</h2>
        <div class="grid-4">
            <div class="card">
                <div class="label">MTTR (minutes)</div>
                <div class="value">{{ $metrics['mttr_minutes'] !== null ? number_format($metrics['mttr_minutes'], 1) : '—' }}</div>
            </div>
            <div class="card">
                <div class="label">MTTR (hours)</div>
                <div class="value">{{ $metrics['mttr_hours'] !== null ? number_format($metrics['mttr_hours'], 2) : '—' }}</div>
            </div>
            <div class="card">
                <div class="label">Generated At</div>
                <div class="value" style="font-size:14px; font-weight:600;">{{ ($generated_at ?? now())->format('Y-m-d H:i:s') }}</div>
            </div>
        </div>
    </div>

    <div class="section">
        <h2>Engineer Performance</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:40%">Engineer</th>
                    <th>Assigned</th>
                    <th>Completed</th>
                    <th>Rejected</th>
                    <th>Avg Accept (m)</th>
                    <th>Avg Complete (m)</th>
                    <th>Completion %</th>
                    <th>Rejection %</th>
                </tr>
            </thead>
            <tbody>
                @forelse(($metrics['engineer_performance'] ?? []) as $row)
                    @php($m = $row['metrics'] ?? [])
                    <tr>
                        <td>{{ $row['name'] ?? ('#' . ($row['engineer_id'] ?? '—')) }}</td>
                        <td>{{ $m['assigned_tickets'] ?? 0 }}</td>
                        <td>{{ $m['completed_tickets'] ?? 0 }}</td>
                        <td>{{ $m['rejected_tickets'] ?? 0 }}</td>
                        <td>{{ isset($m['average_acceptance_time_minutes']) ? number_format($m['average_acceptance_time_minutes'], 1) : '—' }}</td>
                        <td>{{ isset($m['average_completion_time_minutes']) ? number_format($m['average_completion_time_minutes'], 1) : '—' }}</td>
                        <td>{{ isset($m['completion_rate']) ? number_format($m['completion_rate'] * 100, 1) : '—' }}%</td>
                        <td>{{ isset($m['rejection_rate']) ? number_format($m['rejection_rate'] * 100, 1) : '—' }}%</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align:center; color:#666;">No engineer data available for this period.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="footer">
        <p>Report generated on {{ ($generated_at ?? now())->format('Y-m-d H:i:s') }}</p>
        <p>Maintenance Management System</p>
    </div>
</body>
</html>


