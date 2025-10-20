<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Maintenance Report - Ticket #{{ $ticket->id }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            color: #333;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #007bff;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .header h1 {
            color: #007bff;
            margin: 0;
        }
        .section {
            margin-bottom: 30px;
        }
        .section h2 {
            color: #007bff;
            border-bottom: 1px solid #ddd;
            padding-bottom: 5px;
        }
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        .info-item {
            margin-bottom: 10px;
        }
        .info-label {
            font-weight: bold;
            color: #555;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .status-completed {
            background-color: #d4edda;
            color: #155724;
        }
        .priority-urgent {
            background-color: #f8d7da;
            color: #721c24;
        }
        .priority-normal {
            background-color: #d1ecf1;
            color: #0c5460;
        }
        .form-section {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .signature-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-top: 40px;
        }
        .signature-box {
            text-align: center;
            border: 1px solid #ddd;
            padding: 20px;
            border-radius: 5px;
        }
        .signature-image {
            max-width: 200px;
            max-height: 100px;
            margin-bottom: 10px;
        }
        .footer {
            margin-top: 50px;
            text-align: center;
            font-size: 12px;
            color: #666;
            border-top: 1px solid #ddd;
            padding-top: 20px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Maintenance Report</h1>
        <p>Ticket #{{ $ticket->id }} - {{ $ticket->type->value }}</p>
    </div>

    <!-- Ticket Information -->
    <div class="section">
        <h2>Ticket Information</h2>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Ticket ID:</div>
                <div>#{{ $ticket->id }}</div>
            </div>
            <div class="info-item">
                <div class="info-label">Type:</div>
                <div>{{ ucfirst($ticket->type->value) }}</div>
            </div>
            <div class="info-item">
                <div class="info-label">Status:</div>
                <div>
                    <span class="status-badge status-completed">{{ ucfirst($ticket->status->value) }}</span>
                </div>
            </div>
            <div class="info-item">
                <div class="info-label">Priority:</div>
                <div>
                    <span class="status-badge priority-{{ $ticket->priority->value }}">{{ ucfirst($ticket->priority->value) }}</span>
                </div>
            </div>
            <div class="info-item">
                <div class="info-label">Requested At:</div>
                <div>{{ $ticket->requested_at?->format('Y-m-d H:i:s') }}</div>
            </div>
            <div class="info-item">
                <div class="info-label">Completed At:</div>
                <div>{{ $ticket->completed_at?->format('Y-m-d H:i:s') }}</div>
            </div>
        </div>
    </div>

    <!-- Customer Information -->
    <div class="section">
        <h2>Customer Information</h2>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Customer Name:</div>
                <div>{{ $ticket->customer->employee->name ?? 'N/A' }}</div>
            </div>
            <div class="info-item">
                <div class="info-label">Email:</div>
                <div>{{ $ticket->customer->employee->email ?? 'N/A' }}</div>
            </div>
            <div class="info-item">
                <div class="info-label">Organization:</div>
                <div>{{ $ticket->customer->organization->name ?? 'N/A' }}</div>
            </div>
        </div>
    </div>

    <!-- Equipment Information -->
    <div class="section">
        <h2>Equipment Information</h2>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Product Name:</div>
                <div>{{ $ticket->productSerial->product->name ?? 'N/A' }}</div>
            </div>
            <div class="info-item">
                <div class="info-label">Serial Number:</div>
                <div>{{ $ticket->productSerial->serial_number ?? 'N/A' }}</div>
            </div>
            <div class="info-item">
                <div class="info-label">Model:</div>
                <div>{{ $ticket->productSerial->product->model ?? 'N/A' }}</div>
            </div>
        </div>
    </div>

    <!-- Engineer Information -->
    <div class="section">
        <h2>Engineer Information</h2>
        <div class="info-grid">
            <div class="info-item">
                <div class="info-label">Engineer Name:</div>
                <div>{{ $ticket->assignedEngineer->employee->name ?? 'N/A' }}</div>
            </div>
            <div class="info-item">
                <div class="info-label">Branch:</div>
                <div>{{ $ticket->assignedBranch->name_en ?? 'N/A' }}</div>
            </div>
        </div>
    </div>

    @if($ticket->clientRequestDetails)
    <!-- Client Request Details -->
    <div class="section">
        <h2>Client Request Details</h2>
        <div class="form-section">
            <div class="info-item">
                <div class="info-label">Alarm Code:</div>
                <div>{{ $ticket->clientRequestDetails->alarm_code ?? 'N/A' }}</div>
            </div>
            <div class="info-item">
                <div class="info-label">Alarm Message:</div>
                <div>{{ $ticket->clientRequestDetails->alarm_message ?? 'N/A' }}</div>
            </div>
            <div class="info-item">
                <div class="info-label">Order Type:</div>
                <div>{{ ucfirst($ticket->clientRequestDetails->order_type ?? 'N/A') }}</div>
            </div>
        </div>
    </div>
    @endif

    @if($reportForm)
    <!-- Report Form -->
    <div class="section">
        <h2>Maintenance Report Form</h2>
        
        <!-- Step 1: Received By -->
        <div class="form-section">
            <h3>Step 1: Received By</h3>
            @if($reportForm->received_by)
                <ul>
                    @foreach($reportForm->getReceivedByOptions() as $option)
                        <li>{{ $option['en'] ?? $option['ar'] ?? 'N/A' }}</li>
                    @endforeach
                </ul>
            @else
                <p>No options selected</p>
            @endif
        </div>

        <!-- Step 2: Job Details -->
        <div class="form-section">
            <h3>Step 2: Job Details</h3>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Job Completed:</div>
                    <div>{{ $reportForm->job_completed ? 'Yes' : 'No' }}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Instrument Working:</div>
                    <div>{{ $reportForm->instrument_working ? 'Yes' : 'No' }}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Material Number:</div>
                    <div>{{ $reportForm->mat_no ?? 'N/A' }}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Quantity:</div>
                    <div>{{ $reportForm->quantity ?? 'N/A' }}</div>
                </div>
            </div>
            @if($reportForm->description)
            <div class="info-item">
                <div class="info-label">Description:</div>
                <div>{{ $reportForm->description }}</div>
            </div>
            @endif
        </div>

        <!-- Step 3: Alarm and Action -->
        <div class="form-section">
            <h3>Step 3: Alarm and Action Details</h3>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Alarm Code:</div>
                    <div>{{ $reportForm->alarm_code ?? 'N/A' }}</div>
                </div>
            </div>
            @if($reportForm->alarm_description)
            <div class="info-item">
                <div class="info-label">Alarm Description:</div>
                <div>{{ $reportForm->alarm_description }}</div>
            </div>
            @endif
            @if($reportForm->action)
            <div class="info-item">
                <div class="info-label">Action Taken:</div>
                <div>{{ $reportForm->action }}</div>
            </div>
            @endif
            @if($reportForm->note)
            <div class="info-item">
                <div class="info-label">Notes:</div>
                <div>{{ $reportForm->note }}</div>
            </div>
            @endif
        </div>
    </div>
    @endif

    <!-- Signatures -->
    <div class="section">
        <h2>Signatures</h2>
        <div class="signature-section">
            <div class="signature-box">
                <h4>Engineer Signature</h4>
                @if($signatures['engineer'])
                    <img src="{{ $signatures['engineer']->getSignatureUrl() }}" alt="Engineer Signature" class="signature-image">
                    <p>{{ $signatures['engineer']->name }}</p>
                    <p>{{ $signatures['engineer']->signed_at->format('Y-m-d H:i:s') }}</p>
                @else
                    <p>No signature available</p>
                @endif
            </div>
            <div class="signature-box">
                <h4>Instrument User Signature</h4>
                @if($signatures['instrument_user'])
                    <img src="{{ $signatures['instrument_user']->getSignatureUrl() }}" alt="Instrument User Signature" class="signature-image">
                    <p>{{ $signatures['instrument_user']->name }}</p>
                    <p>{{ $signatures['instrument_user']->signed_at->format('Y-m-d H:i:s') }}</p>
                @else
                    <p>No signature available</p>
                @endif
            </div>
        </div>
    </div>

    <div class="footer">
        <p>Report generated on {{ now()->format('Y-m-d H:i:s') }}</p>
        <p>This is an automated report generated by the Maintenance Management System</p>
    </div>
</body>
</html>
