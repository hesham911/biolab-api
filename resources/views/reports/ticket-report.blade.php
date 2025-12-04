<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>Service Report - #{{ $ticket->id ?? '' }}</title>

    <style>
        @page {
            margin: 12mm 12mm 16mm 12mm;
        }

        * { box-sizing: border-box; }

        body {
            font-family: "DejaVu Sans", "Tahoma", "Arial", sans-serif; /* خط مناسب لـ PDF + عربي */
            font-size: 11px;
            color: #000;
            direction: rtl;
        }

        .wrap { width: 100%; }

        table { width: 100%; border-collapse: collapse; }

        th, td { font-size: 11px; }

        /* الصف العلوي */
        .top-row td { vertical-align: top; }

        .logo-cell {
            width: 28%;
            text-align: left;
        }

        .logo-main {
            height: 32px;
            display: block;
        }

        .logo-manufacturer {
            height: 24px;
            margin-top: 4px;
            display: block;
        }

        .middle-cell {
            width: 22%;
            text-align: center;
            font-size: 12px;
        }

        .middle-cell .sr-title { display: block; font-size: 13px; }

        .middle-cell .sr-num { margin-top: 4px; }

        .middle-cell .sr-num .num {
            color: #e53935;
            font-weight: bold;
        }

        .right-cell {
            width: 50%;
            text-align: right;
            font-size: 13px;
            line-height: 1.4;
        }

        .right-cell .ar-name {
            color: #0072bc;
            font-weight: bold;
        }

        .right-cell .en-name { color: #0072bc; }

        .top-divider {
            border-top: 1px solid #000;
            margin: 10px 0 10px 0;
        }

        /* جدول Branch / Date / Serial / Instrument */
        .info-table th,
        .info-table td {
            border: 1px solid #bfbfbf;
            padding: 4px 6px;
        }

        .info-table th {
            background: #f5f5f5;
            text-align: left;
            font-weight: bold;
        }

        .info-table td { text-align: right; }

        /* Contact / City */
        .contact-row td {
            padding: 5px 0;
            font-size: 11px;
        }

        .contact-label {
            font-weight: bold;
            padding-left: 4px;
            padding-right: 4px;
        }

        /* شريط نوع الزيارة */
        .visit-bar-wrap {
            margin-top: 2px;
            margin-bottom: 10px;
        }

        .visit-table {
            border: 1.5px solid #00b0f0;
        }

        .visit-table td {
            border-left: 1px solid #d9d9d9;
            padding: 4px 5px;
            font-size: 10px;
            text-align: center;
            white-space: nowrap;
        }

        .visit-table td:last-child { border-left: none; }

        .visit-item { background: #f4f4f4; }

        .visit-item.active {
            background: #e3f6ed;
            color: #00b050;
            font-weight: bold;
        }

        .section-title {
            margin: 0 0 4px 0;
            text-align: center;
            font-weight: bold;
        }

        /* Instrument Status */
        .status-table th,
        .status-table td {
            border: 1px solid #bfbfbf;
            padding: 4px 6px;
        }

        .status-table th {
            background: #f5f5f5;
            text-align: center;
            font-weight: bold;
        }

        .status-table td { vertical-align: top; }

        .status-option {
            margin-bottom: 2px;
            font-size: 10.5px;
            white-space: nowrap;
        }

        .status-label {
            display: inline-block;
            min-width: 60px;
        }

        .status-check {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            border: 1px solid #999;
            text-align: center;
            line-height: 10px;
            font-size: 10px;
        }

        .status-check.on {
            border-color: #00b050;
            color: #00b050;
            font-weight: bold;
        }

        /* Work hours */
        .work-hours {
            margin-top: 4px;
            font-size: 10.5px;
            text-align: center;
        }

        /* Spare parts */
        .spare-title {
            margin-top: 10px;
            margin-bottom: 3px;
            text-align: center;
            font-weight: bold;
        }

        .spare-table th,
        .spare-table td {
            border: 1px solid #bfbfbf;
            padding: 4px 6px;
        }

        .spare-header {
            background: #0072bc;
            color: #fff;
        }

        /* Alarm */
        .alarm-table {
            margin-top: 6px;
        }

        .alarm-table th,
        .alarm-table td {
            border: 1px solid #bfbfbf;
            padding: 4px 6px;
        }

        .alarm-header {
            background: #0072bc;
            color: #fff;
        }

        /* التوقيعات */
        .bottom-band {
            margin-top: 10px;
        }

        .bottom-band-header th {
            background: #0072bc;
            color: #fff;
            text-align: center;
            padding: 4px 6px;
            border: 1px solid #0072bc;
        }

        .bottom-band-body td {
            border: 1px solid #bfbfbf;
            padding: 4px 6px;
            height: 60px;
            vertical-align: top;
        }

        .sig-label { font-weight: bold; }

        .sig-img {
            max-height: 35px;
            margin-top: 3px;
        }

        /* ISO + Footer */
        .iso-note {
            margin-top: 8px;
            font-size: 9px;
            text-align: center;
        }

        .footer {
            margin-top: 6px;
            font-size: 9px;
            text-align: center;
            color: #555;
        }
    </style>
</head>
<body>
<div class="wrap">
    {{-- HEADER --}}
    <table class="top-row">
        <tr>
            <td class="logo-cell">
                {{-- شعار Biolab --}}
                <img src="{{ public_path('images/bio-logo.png') }}" class="logo-main" alt="Biolab">
                {{-- شعار الشركة المصنعة للمعدة --}}
                @if(!empty($manufacturerLogoPath))
                    <img src="{{ $manufacturerLogoPath }}" class="logo-manufacturer" alt="Manufacturer">
                @endif
            </td>
            <td class="middle-cell">
                <span class="sr-title">Service Report</span>
                <span class="sr-num">
                    رقم <span class="num">{{ $ticket->id ?? '163' }}</span>
                </span>
            </td>
            <td class="right-cell">
                <div class="ar-name">بايولاب للأدوية والمستلزمات الطبية</div>
                <div class="en-name">Biolab for Drugs &amp; Medical Supplies</div>
            </td>
        </tr>
    </table>

    <div class="top-divider"></div>

    {{-- BASIC INFO --}}
    <table class="info-table">
        <tr>
            <th>Branch</th>
            <th>Date</th>
            <th>.Serial No</th>
            <th>Instrument Model</th>
        </tr>
        <tr>
            <td>{{ $ticket->assignedBranch?->name_ar ?? 'المركز الرئيسي - عدن' }}</td>
            <td>{{ optional($ticket->requested_at)->format('Y-m-d') ?? '2022-02-13' }}</td>
            <td>{{ $ticket->productSerial?->serial_number ?? '' }}</td>
            <td>{{ $ticket->productSerial?->product?->name_ar ?? 'جهاز قلب' }}</td>
        </tr>
    </table>

    {{-- Contact / City --}}
    <table class="contact-row">
        <tr>
            <td style="width:50%;">
                <span class="contact-label">Contact Name</span>
                <span>{{ $ticket->customer?->employee?->name ?? 'منية' }}</span>
            </td>
            <td style="width:50%; text-align:right;">
                <span class="contact-label">City</span>
                <span>{{ $ticket->assignedBranch?->city?->name ?? 'عدن كريتر' }}</span>
            </td>
        </tr>
    </table>

    {{-- VISIT TYPE --}}
    @php
        // Use ticket type to determine visit type
        // client_request = emergency/visit_for_que, periodic = ppm
        $ticketType = $ticket->type?->value ?? 'client_request';
        $visitType = match($ticketType) {
            'periodic' => 'ppm',
            'client_request' => 'visit_for_que',
            default => 'visit_for_que'
        };
    @endphp
    <div class="visit-bar-wrap">
        <table class="visit-table">
            <tr>
                <td class="visit-item {{ $visitType === 'emergency' ? 'active' : '' }}">Emergency Call</td>
                <td class="visit-item {{ $visitType === 'visit_for_que' ? 'active' : '' }}">Visit For Que.</td>
                <td class="visit-item {{ $visitType === 'installation' ? 'active' : '' }}">Installation</td>
                <td class="visit-item {{ $visitType === 'ppm' ? 'active' : '' }}">PPM</td>
                <td class="visit-item {{ $visitType === 'workshop' ? 'active' : '' }}">Workshop</td>
            </tr>
        </table>
    </div>

    {{-- INSTRUMENT STATUS --}}
    @php
        $visit = $visit ?? $ticket->visits->first();
        $reportForm = $reportForm ?? $visit?->reportForm;
        
        // Job completed from report form
        $jobCompleted = $reportForm?->job_completed ?? false;
        
        // Instrument working: 0 = no, 1 = yes, 2 = under_test
        $instrumentWorkingValue = $reportForm?->instrument_working?->value ?? 1; // default to 1 (working)
        $instrumentWorking = match($instrumentWorkingValue) {
            0 => 'no',
            1 => 'yes',
            2 => 'under_test',
            default => 'yes',
        };
        
        $workHours = null;
        $startTime = null;
        $endTime = null;

        if ($visit && $visit->started_at && $visit->ended_at) {
            $minutes = $visit->started_at->diffInMinutes($visit->ended_at);
            $h = floor($minutes / 60);
            $m = $minutes % 60;
            $workHours = sprintf('%d:%02d', $h, $m);
            $startTime = $visit->started_at->format('H:i');
            $endTime = $visit->ended_at->format('H:i');
        }
    @endphp

    <p class="section-title">Instrument Status</p>
    <table class="status-table">
        <tr>
            <th style="width:50%;">Job Comp</th>
            <th style="width:50%;">Instrument Working</th>
        </tr>
        <tr>
            <td>
                <div class="status-option">
                    <span class="status-label">Yes</span>
                    <span class="status-check {{ $jobCompleted ? 'on' : '' }}">
                        @if($jobCompleted) ✔ @endif
                    </span>
                </div>
                <div class="status-option">
                    <span class="status-label">No</span>
                    <span class="status-check {{ !$jobCompleted ? 'on' : '' }}">
                        @if(!$jobCompleted) ✔ @endif
                    </span>
                </div>
            </td>
            <td>
                <div class="status-option">
                    <span class="status-label">Yes</span>
                    <span class="status-check {{ $instrumentWorking === 'yes' ? 'on' : '' }}">
                        @if($instrumentWorking === 'yes') ✔ @endif
                    </span>
                </div>
                <div class="status-option">
                    <span class="status-label">No</span>
                    <span class="status-check {{ $instrumentWorking === 'no' ? 'on' : '' }}">
                        @if($instrumentWorking === 'no') ✔ @endif
                    </span>
                </div>
                <div class="status-option">
                    <span class="status-label">Under Test</span>
                    <span class="status-check {{ $instrumentWorking === 'under_test' ? 'on' : '' }}">
                        @if($instrumentWorking === 'under_test') ✔ @endif
                    </span>
                </div>
            </td>
        </tr>
    </table>

    {{-- WORK HOURS FIELD --}}
    <div class="work-hours">
        <strong>Work Hours:</strong>
        @if($workHours)
            {{ $workHours }}
            &nbsp; (Start: {{ $startTime }} | End: {{ $endTime }})
        @else
            {{-- لو مش موجودة بيانات الزيارة --}}
        @endif
    </div>

    {{-- SPARE PARTS --}}
    <p class="spare-title">The Spare Parts Requested</p>
    <table class="spare-table">
        <tr class="spare-header">
            <th style="width:28%;">Mat Number</th>
            <th>Description</th>
            <th style="width:12%;">Qty</th>
        </tr>
        @if($reportForm && ($reportForm->mat_no || $reportForm->description))
            <tr>
                <td>{{ $reportForm->mat_no ?? '' }}</td>
                <td>{{ $reportForm->description ?? '' }}</td>
                <td>{{ $reportForm->quantity ?? '0' }}</td>
            </tr>
        @else
            <tr>
                <td colspan="3" style="text-align: center; padding: 8px;">-</td>
            </tr>
        @endif
    </table>

    {{-- ALARM --}}
    <table class="alarm-table">
        <tr class="alarm-header">
            <th style="width:28%;">Alarm code</th>
            <th>Description</th>
            <th style="width:17%;">Action</th>
        </tr>
        <tr>
            <td>{{ $reportForm?->alarm_code ?? $ticket->clientRequestDetails?->alarm_code ?? '' }}</td>
            <td>{{ $reportForm?->alarm_description ?? $ticket->clientRequestDetails?->alarm_message ?? '' }}</td>
            <td>{{ $reportForm?->action ?? '' }}</td>
        </tr>
    </table>

    {{-- SIGNATURES --}}
    <div class="bottom-band">
        <table>
            <tr class="bottom-band-header">
                <th style="width:50%;">SERVICE ENGINEER</th>
                <th style="width:50%;">INSTRUMENT USER/ LAB SENIOR</th>
            </tr>
            <tr class="bottom-band-body">
                <td>
                    <div><span class="sig-label">Name:</span> {{ $ticket->assignedEngineer?->employee?->name ?? 'منية' }}</div>
                    <div><span class="sig-label">Date:</span> {{ optional($ticket->completed_at)->format('Y-m-d') ?? '2022-02-13' }}</div>
                </td>
                <td>
                    <div><span class="sig-label">Name:</span> {{ $ticket->customer?->employee?->name ?? 'منية' }}</div>
                    <div><span class="sig-label">Date:</span> {{ optional($ticket->completed_at)->format('Y-m-d') ?? '2022-02-13' }}</div>
                    <div>
                        <span class="sig-label">Signature :</span>
                        @if(!empty($customerSigImage) && file_exists($customerSigImage))
                            <img src="{{ $customerSigImage }}" class="sig-img" alt="Signature">
                        @endif
                    </div>
                </td>
            </tr>
        </table>
    </div>

    {{-- ISO TEXT (من النموذج القديم) --}}
    <div class="iso-note">
        {{ $isoText ?? '' }}
    </div>

    {{-- FOOTER --}}
    <div class="footer">
        المركز الرئيسي : عدن - الأدارة 353313 - 02 , المكلا - الديس - مسجد الشهداء مقابل بن نبهان 307274 - 05 ,
        سيئون - شارع الجزائر بجانب مستوصف المدينة الطبي 447914 - 05
    </div>

</div>
</body>
</html>
