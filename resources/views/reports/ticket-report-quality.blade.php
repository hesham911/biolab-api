<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Service Report</title>
    <style>
        body {
            font-family: 'cairoCustom', 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 8.5pt;
            color: #000;
            margin: 0;
            padding: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        td, th {
            border: 1px solid #000;
            padding: 1.2mm 1.5mm;
            vertical-align: middle;
            font-size: 8.5pt;
        }

        .noborder td, td.noborder {
            border: none;
        }

        .gray {
            background-color: #D9D9D9;
            font-weight: bold;
            text-align: center;
        }

        .center { text-align: center; }
        .bold { font-weight: bold; }
        .small { font-size: 7.5pt; }

        .report-no {
            color: #FF0000;
            font-weight: bold;
            font-size: 11pt;
        }

        .tick {
            font-family: 'DejaVu Sans';
            font-weight: bold;
            font-size: 9pt;
        }

        .box {
            font-family: 'DejaVu Sans';
            border: 1px solid #000;
            font-size: 8pt;
            padding: 0 1.5mm;
        }

        .value {
            font-weight: bold;
        }

        .sig-img {
            max-height: 12mm;
        }

        .mfr-logo {
            max-height: 11mm;
            max-width: 38mm;
        }

        .footer-table td {
            border: 1px solid #000;
            font-size: 7.5pt;
            text-align: center;
            padding: 0.8mm;
        }
    </style>
</head>
<body>

{{-- ======================= PAGE HEADER ======================= --}}
<table class="noborder" style="margin-bottom:2mm;">
    <tr>
        <td class="noborder" style="width:30%; text-align:left; vertical-align:top;">
            @if(file_exists(public_path('bio-logo.png')))
                <img src="{{ public_path('bio-logo.png') }}" alt="BioLab" style="max-width:34mm;">
            @endif
        </td>
        <td class="noborder center" style="width:36%; vertical-align:top;">
            <div class="bold" style="font-size:11pt;">تقرير الصيانة</div>
            <div class="bold" style="font-size:11pt; color:#1F4E9C;">SERVICE REPORT</div>
        </td>
        <td class="noborder center" style="width:34%; vertical-align:top;">
            <div class="bold" style="font-size:10pt;">نظام إدارة الجودة</div>
            <div class="bold" style="font-size:10pt; color:#1F4E9C;">QUALITY MANAGEMENT SYSTEM</div>
        </td>
    </tr>
</table>

{{-- ======================= ROW A: MANUFACTURER + REPORT NO ======================= --}}
<table>
    <tr style="height:13mm;">
        <td style="width:22%;" class="center">
            @if($manufacturerLogoPath ?? null)
                <img src="{{ $manufacturerLogoPath }}" alt="Manufacturer" class="mfr-logo">
            @elseif($manufacturerName ?? null)
                <span class="bold">{{ $manufacturerName }}</span>
            @endif
        </td>
        <td style="width:34%;" class="center">
            <span class="report-no">{{ $serviceReportNo }}</span>
            &nbsp; <span class="bold">No. <u>Service Report</u></span>
            &nbsp; رقم
        </td>
        <td style="width:44%;">&nbsp;</td>
    </tr>
</table>

{{-- ======================= ROW B: INSTRUMENT / SERIAL / DATES + WARRANTY BLOCK ======================= --}}
<table>
    <tr style="height:7mm;">
        <td style="width:20%;" rowspan="2" class="center">
            Instrument:<br><span class="value">{{ $ticket->productSerial?->product?->name_en ?? '-' }}</span>
        </td>
        <td style="width:12%;" rowspan="2" class="center">
            Serial No.<br><span class="value">{{ $ticket->productSerial?->serial_number ?? '-' }}</span>
        </td>
        <td style="width:14%;" rowspan="2" class="center">
            Installation Date<br><span class="value">{{ $installationDate ?? '' }}</span>
        </td>
        <td style="width:20%;" rowspan="2" class="center">
            Date:<br><span class="value">{{ $reportCreatedAt?->format('d/m/Y') }}</span>
        </td>
        <td style="width:17%;" class="center">@if($serviceTypes['warranty'])<span class="tick">✓ </span>@endif Warranty</td>
        <td style="width:17%;" class="center">@if($serviceTypes['full_service'])<span class="tick">✓ </span>@endif Full service</td>
    </tr>
    <tr style="height:7mm;">
        <td class="center">@if($serviceTypes['on_call'])<span class="tick">✓ </span>@endif On call</td>
        <td class="center">@if($serviceTypes['repair'])<span class="tick">✓ </span>@endif repair</td>
    </tr>
</table>

{{-- ======================= ROWS C-E: CUSTOMER + SERVICE TYPE CHECKBOXES ======================= --}}
<table>
    <tr style="height:6.5mm;">
        <td style="width:46%;" rowspan="3">
            Hospital/ Laboratory / Polyclinic<br>
            <span class="value">{{ $ticket->customer?->organization?->name_en ?? $ticket->customer?->organization?->name_ar ?? '-' }}</span>
        </td>
        <td style="width:20%; vertical-align:top;" rowspan="3">Travel Hours:</td>
        <td style="width:34%;" class="center">@if($serviceTypes['emergency_call'])<span class="tick">✓ </span>@endif Emergency call</td>
    </tr>
    <tr style="height:6.5mm;">
        <td class="center">@if($serviceTypes['visit_for_qua'])<span class="tick">✓ </span>@endif Visit for Qua.</td>
    </tr>
    <tr style="height:6.5mm;">
        <td class="center">@if($serviceTypes['installation'])<span class="tick">✓ </span>@endif Installation</td>
    </tr>
    <tr style="height:6.5mm;">
        <td rowspan="2">
            Address:
            <span class="value">
                {{ $ticket->assignedBranch?->address_en ?? $ticket->assignedBranch?->city?->name ?? '' }}
            </span>
        </td>
        <td rowspan="2" style="vertical-align:top;">Tel:</td>
        <td class="center">@if($serviceTypes['visit_for_qua'])<span class="tick">✓ </span>@endif Visit for Qua.</td>
    </tr>
    <tr style="height:6.5mm;">
        <td class="center">@if($serviceTypes['ppm'])<span class="tick">✓ </span>@endif PPM</td>
    </tr>
    <tr style="height:6.5mm;">
        <td>Service Contract:</td>
        <td>Contract:</td>
        <td class="center">@if($serviceTypes['workshop'])<span class="tick">✓ </span>@endif Workshop</td>
    </tr>
</table>

{{-- ======================= INSTRUMENT STATUS + DOCUMENTATION ======================= --}}
<table>
    <tr style="height:6mm;">
        <td style="width:50%;" class="gray">INSTRUMENT STATUS</td>
        <td style="width:50%;" class="gray">DOCUMENTATION</td>
    </tr>
</table>
<table>
    <tr style="height:6mm;">
        <td style="width:16%;" class="center bold">Job completed</td>
        <td style="width:34%;" class="center bold">Instrument working</td>
        <td style="width:50%;" rowspan="2">&nbsp;</td>
    </tr>
    <tr style="height:6mm;">
        <td class="center">
            @if($reportForm?->job_completed === true)<span class="tick">✓</span>@endif Yes
            &nbsp;&nbsp;
            @if($reportForm?->job_completed === false)<span class="tick">✓</span>@endif No
        </td>
        <td class="center">
            @if($instrumentStatus['isWorking'])<span class="tick">✓</span>@endif Yes
            &nbsp;&nbsp;
            @if($instrumentStatus['isNotWorking'])<span class="tick">✓</span>@endif No
            &nbsp;&nbsp;
            @if($instrumentStatus['isUnderTest'])<span class="tick">✓</span>@endif Under test
        </td>
    </tr>
</table>

{{-- ======================= SPARE PARTS ======================= --}}
<table>
    <tr style="height:6mm;">
        <td colspan="6" class="gray">THE SPARE PARTS REQ. / قطع الغيار المطلوبة</td>
    </tr>
    <tr style="height:8mm;">
        <td style="width:6%;" class="gray small">No</td>
        <td style="width:16%;" class="gray small">رقم الكتالوج<br>BMID</td>
        <td style="width:17%;" class="gray small">رقم المصنع<br>Manufacturing No</td>
        <td style="width:37%;" class="gray small">الوصف<br>Description</td>
        <td style="width:10%;" class="gray small">الكمية<br>Qty</td>
        <td style="width:14%;" class="gray small">ملاحظات<br>Notes</td>
    </tr>
    @php
        $sparePartRows = max(3, count($materials));
    @endphp
    @for($i = 0; $i < $sparePartRows; $i++)
        @php $material = $materials[$i] ?? null; @endphp
        <tr style="height:5.5mm;">
            <td class="center">{{ $material ? $i + 1 : ($i < 3 ? $i + 1 : '') }}</td>
            <td class="center">{{ $material['part_no'] ?? '' }}</td>
            <td class="center">{{ $material['manufacturing_no'] ?? '' }}</td>
            <td>{{ $material['description'] ?? '' }}</td>
            <td class="center">{{ $material['qty'] ?? '' }}</td>
            <td>&nbsp;</td>
        </tr>
    @endfor
</table>

{{-- ======================= ALARM / ACTION / SATISFACTION ======================= --}}
<table>
    <tr style="height:6mm;">
        <td style="width:30%; text-align:left;" class="gray">Alarm code/Or Description:</td>
        <td style="width:70%;">
            {{ $reportForm?->alarm_code }}
            @if($reportForm?->alarm_description) — {{ $reportForm->alarm_description }} @endif
        </td>
    </tr>
</table>
<table>
    <tr>
        <td style="height:26mm; vertical-align:top;">
            <span class="bold">Action:</span><br>
            @foreach(($reportForm?->getActionsList() ?? []) as $actionLine)
                {{ $actionLine }}<br>
            @endforeach
            @if($reportForm?->work_summary)
                {{ $reportForm->work_summary }}
            @endif
        </td>
    </tr>
</table>
<table>
    <tr style="height:8mm;">
        <td>
            <span class="bold">Customer Satisfaction:</span>&nbsp;&nbsp;
            Excellent <span class="box">@if($satisfaction['excellent'])✓@else&nbsp;&nbsp;@endif</span>&nbsp;&nbsp;&nbsp;
            Very good <span class="box">@if($satisfaction['very_good'])✓@else&nbsp;&nbsp;@endif</span>&nbsp;&nbsp;&nbsp;
            Good <span class="box">@if($satisfaction['good'])✓@else&nbsp;&nbsp;@endif</span>&nbsp;&nbsp;&nbsp;
            Not good <span class="box">@if($satisfaction['not_good'])✓@else&nbsp;&nbsp;@endif</span>&nbsp;&nbsp;&nbsp;
            <span class="bold">Note:</span> {{ $reportForm?->note }}
        </td>
    </tr>
</table>

{{-- ======================= SIGNATURES ======================= --}}
<table style="margin-top:1.5mm;">
    <tr style="height:6mm;">
        <td style="width:60%;" class="gray">SERVICE ENGINEER</td>
        <td style="width:40%;" class="gray">INSTRUMENT USER/ LAB SENIOR</td>
    </tr>
    <tr style="height:6mm;">
        <td>Name: <span class="value">{{ $engineerData['name'] ?? '' }}</span></td>
        <td>Name: <span class="value">{{ $customerData['name'] !== '-' ? $customerData['name'] : '' }}</span></td>
    </tr>
    <tr style="height:14mm;">
        <td style="vertical-align:top;">
            Signature:
            @if($engineerSigImage ?? null)
                <img src="{{ $engineerSigImage }}" class="sig-img" alt="Engineer Signature">
            @endif
        </td>
        <td style="vertical-align:top;">
            Signature:
            @if($customerSigImage ?? null)
                <img src="{{ $customerSigImage }}" class="sig-img" alt="Customer Signature">
            @endif
        </td>
    </tr>
    <tr style="height:6mm;">
        <td>Date: <span class="value">{{ $engineerData['date'] ?? '' }}</span></td>
        <td>Date: <span class="value">{{ $customerData['date'] !== '-' ? $customerData['date'] : '' }}</span></td>
    </tr>
</table>

@include('reports.partials.pending-signature-notice')

{{-- ======================= FOOTER (every page) ======================= --}}
<htmlpagefooter name="qualityFooter">
    <table class="footer-table">
        <tr>
            <td style="width:20%;">الصفحة {PAGENO} من {nbpg}</td>
            <td style="width:25%;">QR-MD-05-02</td>
            <td style="width:25%;">الإصدار/ المراجعة: 1 / 1</td>
            <td style="width:30%;">تاريخ الإصدار: 29/11/2022</td>
        </tr>
    </table>
</htmlpagefooter>
<sethtmlpagefooter name="qualityFooter" value="on" />

</body>
</html>
