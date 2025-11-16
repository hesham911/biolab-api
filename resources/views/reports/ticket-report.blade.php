<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>تقرير خدمة - تذكرة #{{ $ticket->id }}</title>
    <style>
        @page {
            margin: 10mm;
        }
        body {
            font-family: 'aealarabiya', 'DejaVu Sans', sans-serif;
            font-size: 10pt;
            color: #000;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }
        .logo {
            float: left;
            max-width: 120px;
        }
        .header-text {
            text-align: right;
            margin-bottom: 10px;
        }
        .service-report {
            text-align: center;
            font-size: 14pt;
            font-weight: bold;
            margin: 10px 0;
        }
        .ticket-num {
            text-align: center;
            color: #c00;
            font-weight: bold;
            margin: 5px 0;
        }
        .vendor {
            border: 2px solid #06c;
            padding: 8px 20px;
            display: inline-block;
            font-weight: bold;
            margin: 10px 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 5px 0;
        }
        td, th {
            border: 1px solid #000;
            padding: 5px;
            font-size: 9pt;
        }
        .label {
            background: #e8e8e8;
            font-weight: bold;
            text-align: center;
        }
        .blue {
            background: #4da6d6;
            color: #fff;
            font-weight: bold;
            text-align: center;
            padding: 6px;
        }
        .checkbox {
            display: inline-block;
            width: 14px;
            height: 14px;
            border: 2px solid #000;
            margin: 0 5px;
            vertical-align: middle;
            background: #fff;
        }
        .checkbox-checked {
            background: #000;
            position: relative;
        }
        .checkbox-checked:after {
            content: '✓';
            color: #fff;
            font-size: 12pt;
            font-weight: bold;
            position: absolute;
            top: -3px;
            left: 2px;
        }
        .text-box {
            border: 1px solid #000;
            padding: 10px;
            min-height: 40px;
            margin: 5px 0;
        }
        .yes-green {
            color: #00a859;
            font-weight: bold;
        }
        .received-by-row {
            background: #fff;
            padding: 10px;
            margin: 3px 0;
            border: 1px solid #000;
        }
        .received-by-table {
            width: 100%;
            border-collapse: collapse;
        }
        .received-by-table td {
            width: 50%;
            padding: 6px 8px;
            vertical-align: top;
        }
        .received-by-option {
            display: block;
            padding: 8px 12px;
            margin: 4px 0;
            border-radius: 4px;
            font-size: 9pt;
            text-align: center;
            background: #fff;
        }
        .received-by-selected {
            background: #fff;
            color: #00a859;
            font-weight: bold;
        }
        .received-by-unselected {
            background: #fff;
            color: #000;
        }
        .sig-line {
            border-bottom: 1px solid #000;
            height: 50px;
            margin: 10px 20px;
        }
    </style>
</head>
<body>
    <div class="header">
        <img src="{{ public_path('bio-logo.png') }}" class="logo" alt="Logo">
        <div class="header-text">
            <div><strong>ﺑﺎﻳﻮﻻﺏ ﺍﻟﻄﺒﻴﺔ</strong></div>
            <div>إدارة نظام الجوده والتطوير</div>
        </div>
        <div style="clear:both;"></div>
        <div class="service-report">Service Report</div>
        <div class="ticket-num">2025/1007-3152</div>
        <div class="vendor">{{ $ticket->productSerial->product->manufacturer ??  'N/A' }}</div>
    </div>

    <table>
        <tr>
            <td class="label">الفرع<br>Branch</td>
            <td>{{ $ticket->assignedBranch?->name_ar ?? 'غير محدد' }}</td>
            <td class="label">التاريخ<br>Date</td>
            <td>{{ $ticket->requested_at?->format('Y-m-d') ?? now()->format('Y-m-d') }}</td>
            <td class="label">الرقم التسلسلي<br>Serial No.</td>
            <td>{{ $ticket->productSerial->serial_number ?? 'N/A' }}</td>
            <td class="label">موديل الجهاز<br>Model</td>
            <td>{{ $ticket->productSerial->product->name_en ?? $ticket->productSerial->product->name_ar ?? 'N/A' }}</td>
        </tr>
    </table>

    <table>
        <tr>
            <td class="label">اسم العميل<br>Customer Name</td>
            <td>{{ $ticket->customer->employee->name ?? 'غير محدد' }}</td>
            <td class="label">الموقع<br>Location</td>
            <td>
                @if($ticket->assignedBranch)
                    {{ $ticket->assignedBranch->city?->name ?? '' }}
                @else
                    غير محدد
                @endif
            </td>
        </tr>
    </table>

    <table style="margin-top:10px;">
        <tr>
            <td class="label">العمل مكتمل<br>Job Comp</td>
            <td class="label">حالة الجهاز<br>Instrument Working</td>
            <td class="label">ساعات العمل<br>Work Hours</td>
        </tr>
        <tr>
            <td style="text-align:center;">
                <div style="margin:5px 0;">
                    <span class="checkbox {{ (!$reportForm || !$reportForm->job_completed) ? 'checkbox-checked' : '' }}"></span> 
                    <span class="{{ (!$reportForm || !$reportForm->job_completed) ? 'yes-green' : '' }}">لا</span>
                </div>
                <div style="margin:5px 0;">
                    <span class="checkbox {{ ($reportForm && $reportForm->job_completed) ? 'checkbox-checked' : '' }}"></span> 
                    <span class="{{ ($reportForm && $reportForm->job_completed) ? 'yes-green' : '' }}">نعم</span>
                </div>
            </td>
            <td style="text-align:center;">
                <div style="margin:5px 0;"><span class="checkbox"></span> تحت الاختبار</div>
                <div style="margin:5px 0;">
                    <span class="checkbox {{ ($reportForm && $reportForm->instrument_working === false) ? 'checkbox-checked' : '' }}"></span> 
                    <span class="{{ ($reportForm && $reportForm->instrument_working === false) ? 'yes-green' : '' }}">لا يعمل</span>
                </div>
                <div style="margin:5px 0;">
                    <span class="checkbox {{ ($reportForm && $reportForm->instrument_working === true) ? 'checkbox-checked' : '' }}"></span> 
                    <span class="{{ ($reportForm && $reportForm->instrument_working === true) ? 'yes-green' : '' }}">يعمل</span>
                </div>
            </td>
            <td style="text-align:center;">
                @if($visit->started_at && $visit->ended_at)
                    @php
                        $h = floor($visit->started_at->diffInMinutes($visit->ended_at) / 60);
                        $m = $visit->started_at->diffInMinutes($visit->ended_at) % 60;
                    @endphp
                    <strong>{{ $h }}:{{ str_pad($m, 2, '0', STR_PAD_LEFT) }}</strong><br>
                    <small>بداية: {{ $visit->started_at->format('H:i') }} | نهاية: {{ $visit->ended_at->format('H:i') }}</small>
                @else
                    غير محدد
                @endif
            </td>
        </tr>
    </table>

    <div class="blue">قطع الغيار المطلوبة<br>The Spare Parts Requested</div>
    <table>
        <tr>
            <th>اسم القطعة<br>Part Name</th>
            <th>رقم القطعة<br>Part No.</th>
            <th>الكمية<br>Quantity</th>
        </tr>
        <tr>
            <td>{{ $reportForm?->description ?? '' }}</td>
            <td>{{ $reportForm?->mat_no ?? '' }}</td>
            <td>{{ $reportForm?->quantity ?? '0.0' }}</td>
        </tr>
    </table>

    <div class="blue">وصف المشكلة<br>Problem description</div>
    <table>
        <tr>
            <th>رسالة التنبيه<br>Alarm Message</th>
            <th>كود التنبيه<br>Alarm Code</th>
        </tr>
        <tr>
            <td>{{ $ticket->clientRequestDetails?->alarm_message ?? $reportForm?->alarm_description ?? '' }}</td>
            <td>{{ $ticket->clientRequestDetails?->alarm_code ?? $reportForm?->alarm_code ?? '' }}</td>
        </tr>
    </table>

    <div class="blue">إجراءات المعالجة<br>Received By Options</div>
    <div class="received-by-row">
        @if(isset($allReceivedByOptions) && count($allReceivedByOptions) > 0)
            <table class="received-by-table">
                @php
                    $selectedIds = isset($selectedOptionIds) && is_array($selectedOptionIds) ? array_map('intval', $selectedOptionIds) : [];
                    $options = $allReceivedByOptions->chunk(2);
                @endphp
                @foreach($options as $row)
                    <tr>
                        @foreach($row as $option)
                            @php
                                $isSelected = in_array((int)$option->id, $selectedIds, true);
                            @endphp
                            <td>
                                <span class="received-by-option {{ $isSelected ? 'received-by-selected' : 'received-by-unselected' }}">
                                    {{ $option->options_ar ?? $option->options_en ?? '' }}
                                </span>
                            </td>
                        @endforeach
                        @if($row->count() < 2)
                            <td></td>
                        @endif
                    </tr>
                @endforeach
            </table>
        @else
            <span style="color: #666;">لا توجد خيارات متاحة</span>
        @endif
    </div>

    <div class="blue">Action<br>إجراءات المعالجة</div>
    <div class="text-box">{{ $reportForm?->action ?? '' }}</div>

    <div class="blue">ملاحظة<br>Note</div>
    <div class="text-box">{{ $reportForm?->note ?? '' }}</div>

{{--    <table style="margin-top:10px;">--}}
{{--        <tr>--}}
{{--            <td class="label">اسم المهندس</td>--}}
{{--            <td>{{ $ticket->assignedEngineer?->employee?->name ?? 'غير محدد' }}</td>--}}
{{--            <td class="label">الرمز/رقم</td>--}}
{{--            <td>QR-MD-05-02</td>--}}
{{--            <td class="label">تاريخ الإصدار</td>--}}
{{--            <td>{{ $ticket->requested_at?->format('Y/m/d') ?? now()->format('Y/m/d') }}</td>--}}
{{--            <td class="label">تاريخ الانتهاء</td>--}}
{{--            <td>{{ $ticket->completed_at?->format('d/m/Y') ?? now()->format('d/m/Y') }}</td>--}}
{{--        </tr>--}}
{{--    </table>--}}

    <div class="blue">Customer / LAB Sensor &nbsp;&nbsp;&nbsp; </div>
    <table>
        <tr>
            <td style="width:100%; text-align:center; padding:10px;">
                <strong>العميل</strong>
                @if(isset($signatures['customer']) && $signatures['customer'])
                    <div style="font-size:9pt; margin-top:5px;"><strong>الاسم:</strong> {{ $signatures['customer']->name }}</div>
                    <div style="font-size:9pt;"><strong>التاريخ:</strong> {{ $signatures['customer']->signed_at->format('Y-m-d') }}</div>
                    <div style="font-size:9pt; margin-top:5px;">
                        <strong>التقييم:</strong>
                        @for($i = 1; $i <= 5; $i++)
                            <span style="color: {{ $i <= $signatures['customer']->rating ? '#f90' : '#ccc' }}">★</span>
                        @endfor
                    </div>
                    @if($signatures['customer']->rating_note)
                        <div style="font-size:9pt; margin-top:5px;"><strong>ملاحظات التقييم:</strong> {{ $signatures['customer']->rating_note }}</div>
                    @endif
                @else
                    <div style="font-size:8pt; margin-top:5px;">الاسم: ________________</div>
                    <div style="font-size:8pt;">التاريخ: ________________</div>
                    <div style="font-size:8pt;">التقييم: ★★★★★</div>
                @endif
                @if(isset($customerSigImage) && $customerSigImage && file_exists($customerSigImage))
                    <div style="margin-top:15px; text-align:center;">
                        <img src="{{ $customerSigImage }}" style="max-width:120px; max-height:50px; border:1px solid #ccc; padding:3px;" />
                    </div>
                @else
                    <div class="sig-line" style="margin-top:15px;"></div>
                @endif
            </td>
{{--            <td style="width:50%; text-align:center; padding:10px;">--}}
{{--                <strong>مهندس الخدمة</strong>--}}
{{--                @if(isset($signatures['engineer']) && $signatures['engineer'])--}}
{{--                    <div style="font-size:9pt; margin-top:5px;"><strong>الاسم:</strong> {{ $signatures['engineer']->name }}</div>--}}
{{--                    <div style="font-size:9pt;"><strong>التاريخ:</strong> {{ $signatures['engineer']->signed_at->format('Y-m-d') }}</div>--}}
{{--                @else--}}
{{--                    <div style="font-size:8pt; margin-top:5px;">الاسم: ________________</div>--}}
{{--                    <div style="font-size:8pt;">التاريخ: ________________</div>--}}
{{--                @endif--}}
{{--                @if(isset($engineerSigImage) && $engineerSigImage && file_exists($engineerSigImage))--}}
{{--                    <div style="margin-top:15px; text-align:center;">--}}
{{--                        <img src="{{ $engineerSigImage }}" style="max-width:120px; max-height:50px; border:1px solid #ccc; padding:3px;" />--}}
{{--                    </div>--}}
{{--                @else--}}
{{--                    <div class="sig-line" style="margin-top:15px;"></div>--}}
{{--                @endif--}}
{{--            </td>--}}
        </tr>
    </table>

</body>
</html>
