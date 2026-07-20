<!DOCTYPE html>
<html lang="ar" dir="ltr">
<head>
    <meta charset="UTF-8">
    <title>Service Report - #{{ $ticket->id ?? '' }}</title>

    <style>
        @page {
            margin: 12mm 12mm 25mm 12mm;
            footer: html_reportFooter;
        }

        @font-face {
            font-family: 'cairoCustom';
            src: url('{{ public_path('fonts/cairo/Cairo/static/Cairo-Bold.ttf') }}') format('truetype');
            font-weight: bold;
            font-style: normal;
        }

        @font-face {
            font-family: 'OpenSansCustom';
            src: url('{{ public_path('fonts/OpenSans/OpenSans-Bold.ttf') }}') format('truetype');
            font-weight: bold;
            font-style: normal;
        }

        body {
            font-family:
                    "OpenSansCustom",
                    "cairoCustom",
                    "DejaVu Sans",
                    "Arial",
                    "Helvetica",
                    sans-serif;
            font-size: 11px;
            color: #000;
            direction: ltr;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            font-size: 9pt;
            padding: 5px;
            border: 0.7pt solid #000;
        }

        .no-border td,
        .no-border th {
            border: none;
        }

        .header-wrapper {
            margin-bottom: 10mm;
        }

        .header-title {
            font-family: 'cairoCustom', Arial, Helvetica, sans-serif;
            font-size: 18px;
        }

        .service-report-text {
            font-size: 13px;
        }

        .service-report-number {
            color: #c00;
            font-size: 12px;
        }

        .manufacturer-pill {
            display: inline-block;
            margin-top: 8mm;
            padding: 4px 18px;
            border-radius: 16px;
            border: 1pt solid #007CC4;
            font-size: 12px;
        }

        .divider {
            margin-top: 8mm;
            border-bottom: 1pt solid #000;
        }

        .section-title-center {
            text-align: center;
            margin: 8px 0;
            font-weight: bold;
        }

        .section-title-small {
            text-align: center;
            margin: 3px 0;
            font-size: 9pt;
        }

        .status-table th,
        .status-table td {
            text-align: center;
        }

        .spare-title {
            margin-top: 8px;
            margin-bottom: 2px;
            font-weight: bold;
            text-align: center;
        }

        .blue-header {
            background: #007CC4;
            color: #fff;
            font-weight: bold;
            text-align: center;
        }

        .blue-header-black {
            background: #007CC4;
            color: #000;
            font-weight: bold;
            text-align: center;
            font-size: 9pt;
            padding: 4px 0;
        }

        .problem-title {
            margin-top: 10px;
            margin-bottom: 4px;
            text-align: center;
            font-weight: bold;
        }

        .text-box {
            border: 0.7pt solid #000;
            padding: 8px;
            min-height: 26px;
            font-size: 9pt;
        }

        .visit-type-table td {
            font-size: 8.5pt;
            text-align: center;
            padding: 4px 3px;
        }

        .visit-selected {
            color: #00a859;
            font-weight: bold;
        }

        .footer-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9pt;
        }

        .footer-table td {
            border: 0.5pt solid #999;
            padding: 3px 6px;
        }

        .footer-date {
            text-align: right;
        }

        .footer-revision {
            text-align: center;
        }

        .footer-model {
            text-align: center;
        }

        .footer-page {
            text-align: left;
        }

        .signature-header th {
            background: #007CC4;
            color: #000;
            text-align: center;
            font-weight: bold;
        }

        .signature-cell {
            font-size: 9pt;
        }

        .sig-img {
            max-height: 35px;
        }

        .center {
            text-align: center;
        }

        .left {
            text-align: left;
        }

        .right {
            text-align: right;
        }

        .no-wrap {
            white-space: nowrap;
        }
    </style>
</head>
<body>

{{-- ======================= HEADER (page 1 only) ======================= --}}
<div class="header-wrapper">

    <table class="no-border">
        <tr>
            {{-- الشمال: لوجو Biolab --}}
            <td style="width:40%; text-align:left; vertical-align:top;">
                @if(file_exists(public_path('bio-logo.png')))
                    <img src="{{ public_path('bio-logo.png') }}" alt="Biolab Logo" style="max-width:120px;">
                @endif
            </td>

            {{-- الوسط: Service Report + رقم --}}
            <td style="width:20%; text-align:center; vertical-align:top;">
                <div class="service-report-text">Service Report</div>
                <div class="service-report-number">
                    رقم
                    {{ $ticket->id ?? '' }}-{{ $ticket->created_at ? $ticket->created_at->format('Ymd') : '' }}
                </div>
            </td>

            {{-- اليمين: بايولاب (عربي RTL) --}}
            <td style="width:40%; text-align:right; vertical-align:top;">
                <div class="header-title" style="direction: rtl; text-align:right;">
                    <div>
                        <strong>
                            <span style="color:#007CC4;">بايولاب</span> للأدوية والمستلزمات الطبية
                        </strong>
                    </div>
                    <div style="font-size:14px;">إدارة نظام الجودة والتطوير</div>
                </div>
            </td>
        </tr>
    </table>

    {{-- كبسولة اسم المصنع/اللوجو --}}
    <div>
        @if(!empty($manufacturerLogoPath) && file_exists($manufacturerLogoPath))
            <span class="manufacturer-pill">
                <img src="{{ $manufacturerLogoPath }}" alt="Manufacturer" style="max-height:18px;">
            </span>
        @else
            <span class="manufacturer-pill">
                {{ $manufacturerName }}
            </span>
        @endif
    </div>

    <div class="divider"></div>
</div>

{{-- ======================= BODY ======================= --}}

{{-- جدول الفرع / التاريخ / السيريال / الموديل --}}
<table>
    <tr>
        <th class="center">Branch</th>
        <th class="center">Date</th>
        <th class="center">Serial No.</th>
        <th class="center">Instrument Model</th>
    </tr>
    <tr>
        <td class="center">{{ $ticket->assignedBranch?->name_en ?? '' }}</td>
        <td class="center">{{ optional($ticket->requested_at)->format('Y-m-d') ?? now()->format('Y-m-d') }}</td>
        <td class="center">{{ $ticket->productSerial?->serial_number ?? '' }}</td>
        <td class="center">{{ $ticket->productSerial?->product?->name_en ?? '' }}</td>
    </tr>
</table>

{{-- Customer name / Location --}}
<table class="no-border" style="margin-top:6mm; margin-bottom:2mm;">
    <tr>
        <td class="left" style="width:50%; font-weight:bold;">Customer Name</td>
        <td class="right" style="width:50%; font-weight:bold;">Location</td>
    </tr>
    <tr>
        <td class="left">
            {{ $customerData['organization_name'] ?? $ticket->customer?->employee?->name  ?? '' }}
        </td>
        <td class="right">
            {{ $ticket->assignedBranch?->city?->name ?? '' }}
        </td>
    </tr>
</table>

{{-- Visit / Service type row --}}
@if(!empty($allReceivedByOptions))
    @php
        $selected = $selectedOptionIds ?? [];
    @endphp

    <table style="margin-top:6mm; border-collapse:collapse;">
        <tr>
            <td style="
                border:0.7pt solid #007CC4;
                padding:4px 6px;
                font-size:9pt;
            ">
                <table class="no-border" style="width:100%; border-collapse:collapse;">
                    <tr>
                        @foreach($allReceivedByOptions as $option)
                            <td style="
                                border:none;
                                padding:0 18px;
                                text-align:center;
                                white-space:nowrap;
                                color:{{ in_array($option->id, $selected) ? '#00a859' : '#777' }};
                                font-weight:{{ in_array($option->id, $selected) ? 'bold' : 'normal' }};
                            ">
                                {{ $option->options_en ?? $option->options_ar ?? '' }}
                            </td>
                        @endforeach
                    </tr>
                </table>
            </td>
        </tr>
    </table>
@endif

{{-- ======================= Instrument Status ======================= --}}
<div class="section-title-center" style="margin-top:8mm;">Instrument Status</div>

<table class="status-table">
    <tr>
        <th>Job Comp</th>
        <th>Instrument Working</th>
        <th>Work Hours</th>
    </tr>
    <tr>
        {{-- ====================== Job Comp ====================== --}}
        @php $jobDone = (bool)($reportForm->job_completed ?? false); @endphp
        <td style="text-align:center;">
            <table class="no-border" style="margin:0 auto; border-collapse:collapse;">
                <tr>
                    {{-- checks row --}}
                    <td style="border:none; padding:0 12px;
                               font-family:'DejaVu Sans';
                               font-size:12pt;
                               text-align:center;
                               color:{{ $jobDone ? '#00a859' : 'transparent' }};">
                        &#10003;
                    </td>
                    <td style="border:none; padding:0 12px;
                               font-family:'DejaVu Sans';
                               font-size:12pt;
                               text-align:center;
                               color:{{ !$jobDone ? '#00a859' : 'transparent' }};">
                        &#10003;
                    </td>
                </tr>
                <tr>
                    {{-- labels row --}}
                    <td style="border:none; padding-top:2px; text-align:center;
                               color:{{ $jobDone ? '#00a859' : '#777' }};
                               font-weight:{{ $jobDone ? 'bold' : 'normal' }};">
                        Yes
                    </td>
                    <td style="border:none; padding-top:2px; text-align:center;
                               color:{{ !$jobDone ? '#00a859' : '#777' }};
                               font-weight:{{ !$jobDone ? 'bold' : 'normal' }};">
                        No
                    </td>
                </tr>
            </table>
        </td>

        {{-- ================== Instrument Working ================== --}}
        @php
            $isUnderTest  = $instrumentStatus['isUnderTest']  ?? false;
            $isWorking    = $instrumentStatus['isWorking']    ?? false;
            $isNotWorking = $instrumentStatus['isNotWorking'] ?? false;
        @endphp
        <td style="text-align:center;">
            <table class="no-border" style="margin:0 auto; border-collapse:collapse;">
                <tr>
                    {{-- checks row --}}
                    <td style="border:none; padding:0 10px;
                               font-family:'DejaVu Sans';
                               font-size:12pt;
                               text-align:center;
                               color:{{ $isWorking ? '#00a859' : 'transparent' }};">
                        &#10003;
                    </td>
                    <td style="border:none; padding:0 10px;
                               font-family:'DejaVu Sans';
                               font-size:12pt;
                               text-align:center;
                               color:{{ $isNotWorking ? '#00a859' : 'transparent' }};">
                        &#10003;
                    </td>
                    <td style="border:none; padding:0 10px;
                               font-family:'DejaVu Sans';
                               font-size:12pt;
                               text-align:center;
                               color:{{ $isUnderTest ? '#00a859' : 'transparent' }};">
                        &#10003;
                    </td>
                </tr>
                <tr>
                    {{-- labels row --}}
                    <td style="border:none; padding-top:2px; text-align:center;
                               color:{{ $isWorking ? '#00a859' : '#777' }};
                               font-weight:{{ $isWorking ? 'bold' : 'normal' }};">
                        Yes
                    </td>
                    <td style="border:none; padding-top:2px; text-align:center;
                               color:{{ $isNotWorking ? '#00a859' : '#777' }};
                               font-weight:{{ $isNotWorking ? 'bold' : 'normal' }};">
                        No
                    </td>
                    <td style="border:none; padding-top:2px; text-align:center;
                               color:{{ $isUnderTest ? '#00a859' : '#777' }};
                               font-weight:{{ $isUnderTest ? 'bold' : 'normal' }};">
                        Under Test
                    </td>
                </tr>
            </table>
        </td>

        {{-- ===================== Work Hours ====================== --}}
        <td style="text-align:center;">
            @if($workHours['formatted'] ?? null)
                <div>{{ $workHours['formatted'] }}</div>
                <div style="font-size:8pt;">Start: {{ $workHours['startTime'] }} – End: {{ $workHours['endTime'] }}</div>
            @else
                <div>00:00:00</div>
            @endif
        </td>
    </tr>
</table>

{{-- Spare Parts --}}
<div class="spare-title">The Spare Parts Requested</div>

<table>
    <tr class="blue-header">
        <th>Description</th>
        <th>BMID / Catalog No.</th>
        <th>Manufacturing No.</th>
        <th>Quantity</th>
    </tr>
    @if(!empty($materials))
        @foreach($materials as $material)
            <tr>
                <td>{{ $material['description'] ?? '-' }}</td>
                <td>{{ $material['part_no'] ?? '-' }}</td>
                <td>{{ $material['manufacturing_no'] ?? '-' }}</td>
                <td class="center">{{ $material['qty'] ?? 1 }}</td>
            </tr>
        @endforeach
    @else
        <tr>
            <td>-</td>
            <td>-</td>
            <td>-</td>
            <td class="center">0</td>
        </tr>
    @endif
</table>

{{-- Problem description / Alarm / Action / Note --}}
<div class="problem-title">Problem description</div>

<table>
    <tr class="blue-header">
        <th>Alarm Message</th>
        <th>Alarm Code</th>
    </tr>
    <tr>
        <td>{{ $reportForm->alarm_description ?? '-' }}</td>
        <td class="center">{{ $reportForm->alarm_code ?? '-' }}</td>
    </tr>
</table>

<div class="blue-header-black" style="margin-top:4px;">Action</div>
<div class="text-box">
    {{ $reportForm->action ?? '-' }}
</div>

<div class="blue-header-black" style="margin-top:4px;">Note</div>
<div class="text-box">
    {{ $reportForm->note ?? '-' }}
</div>

{{-- ======================= SIGNATURES ======================= --}}
<div style="margin-top:10mm;">
    <table class="signature-header">
        <tr>
            <th style="width:50%;">SERVICE ENGINEER</th>
            <th style="width:50%;">INSTRUMENT USER/ LAB SENIOR</th>
        </tr>
        <tr>
            <td class="signature-cell" style="vertical-align:top;">
                <div>Name: {{ $engineerData['name'] ?? '-' }}</div>
                <div>Date: {{ $engineerData['date'] ?? '-' }}</div>
                @if($engineerSigImage ?? null)
                    <div style="margin-top:4px;">
                        Signature:
                        <img src="{{ $engineerSigImage }}" class="sig-img" alt="Engineer Signature">
                    </div>
                @endif
            </td>
            <td class="signature-cell" style="vertical-align:top;">
                <div>Instrument user/ Lab Senior: {{ $customerData['name'] ?? $customerData['organization_name'] ?? '-' }}</div>
                <div>Date: {{ $customerData['date'] ?? '-' }}</div>
                @if($customerSigImage ?? null)
                    <div style="margin-top:4px;">
                        Signature:
                        <img src="{{ $customerSigImage }}" class="sig-img" alt="Customer Signature">
                    </div>
                @endif
            </td>
        </tr>
    </table>

    @include('reports.partials.pending-signature-notice')
</div>

{{-- ======================= FOOTER (كل الصفحات) ======================= --}}
<htmlpagefooter name="reportFooter">
    <table class="footer-table">
        <tr>
            <td class="footer-page">
                الصفحة {PAGENO} من {nbpg}
            </td>
            <td class="footer-model">
                QR-MD-05-02
            </td>
            <td class="footer-revision">
                {{ $revisionText ?? '2/1 المراجعه / الإصدار' }}
            </td>
            <td class="footer-date" style="direction: rtl;">
                {{ $reportCreatedAt ? $reportCreatedAt->format('d/m/Y') : '' }}
                &nbsp;تاريخ الإصدار
            </td>
        </tr>
    </table>
</htmlpagefooter>

</body>
</html>