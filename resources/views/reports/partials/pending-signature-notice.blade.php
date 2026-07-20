{{-- Compact pending-signature notice. Renders nothing once both the engineer
     and the customer signatures are on record. --}}
@if(! empty($pendingSignatureNotice))
    <div style="margin:2mm 0 0 0; padding:1mm 2mm; border:0.4mm solid #444; font-size:8pt; line-height:1.2; text-align:center;">
        {{ $pendingSignatureNotice }}
    </div>
@endif
