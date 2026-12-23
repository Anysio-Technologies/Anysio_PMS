{{-- The paper itself. It carries its own CSS because Print sends this block alone to the print window. --}}
@php
    $company = array_map(fn ($value) => $value === 'N/A' ? null : $value, $statement['letterhead']);
    $owner = $statement['owner'];
    $ownerName = collect([$owner['name'] ?? null])->concat($owner['co_owners'] ?? [])->filter()->implode(', ');
    $money = fn (int $cents) => \App\Support\Money::amount($cents);
@endphp
<div id="place-statement" class="soa">
    <style>
        .soa { min-width: 640px; font-family: Figtree, "Segoe UI", Arial, sans-serif; font-size: 12px; line-height: 1.5; color: #1e293b; }
        .soa h2 { margin: 0 0 16px; padding-bottom: 12px; border-bottom: 1px solid #e5e7eb; font-size: 16px; font-weight: 600; text-transform: uppercase; }
        .soa-company { display: flex; gap: 20px; align-items: flex-start; margin-bottom: 20px; }
        .soa-company img { max-width: 110px; max-height: 110px; object-fit: contain; }
        .soa-company p { margin: 0; white-space: pre-line; }
        .soa-company .soa-name { font-size: 14px; font-weight: 600; }
        .soa-details { margin-bottom: 20px; border-collapse: collapse; }
        .soa-details th { padding: 2px 24px 2px 0; text-align: left; vertical-align: top; font-weight: 500; color: #64748b; white-space: nowrap; }
        .soa-details td { padding: 2px 0; font-weight: 600; white-space: pre-line; }
        .soa-lines { width: 100%; border-collapse: collapse; }
        .soa-lines th { padding: 8px; background: #f9fafb; border-bottom: 1px solid #cbd5e1; text-align: left; font-size: 11px; font-weight: 600; text-transform: uppercase; color: #6b7280; }
        .soa-lines td { padding: 7px 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .soa-lines tr { break-inside: avoid; page-break-inside: avoid; }
        .soa-lines .soa-money { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .soa-lines .soa-nowrap { white-space: nowrap; }
        .soa-lines small { display: block; font-size: 11px; color: #64748b; }
        .soa-lines .soa-total td { border-top: 1px solid #cbd5e1; font-weight: 600; }
        .soa-note { margin-top: 20px; padding: 10px; border: 1px solid #cbd5e1; white-space: pre-line; break-inside: avoid; }
        @media print { .soa { min-width: 0; } }
    </style>
    <h2>Statement of Account</h2>
    <div class="soa-company">
        @if($company['user_company_logo'])<img src="{{ $company['user_company_logo'] }}" alt="">@endif
        <div>
            <p class="soa-name">{{ $company['user_company_name'] }}</p>
            @if($company['user_new_ssm_number'] || $company['user_old_ssm_number'])<p>Registration No: {{ $company['user_new_ssm_number'] ?? $company['user_old_ssm_number'] }}</p>@endif
            @if($company['user_company_address'])<p>{{ $company['user_company_address'] }}</p>@endif
            @if($company['user_company_phone_number'])<p>Tel: {{ $company['user_company_phone_number'] }}</p>@endif
            @if($company['user_company_email'])<p>Email: {{ $company['user_company_email'] }}</p>@endif
        </div>
    </div>
    <table class="soa-details">
        <tr><th scope="row">Generated on</th><td>{{ now()->format('d/m/Y') }}</td></tr>
        <tr><th scope="row">Period</th><td>{{ $statement['from']->format('d/m/Y') }} to {{ $statement['to']->format('d/m/Y') }}</td></tr>
        <tr><th scope="row">{{ ucfirst($type) }}</th><td>{{ \Illuminate\Support\Str::after($statement['place'], ' ') }}</td></tr>
        <tr><th scope="row">Name</th><td>{{ $ownerName }}</td></tr>
        <tr><th scope="row">Contact number</th><td>{{ $owner['phone'] ?? '-' }}</td></tr>
        <tr><th scope="row">Mailing address</th><td>{{ $owner['address'] ?? '-' }}</td></tr>
    </table>
    <table class="soa-lines">
        <thead>
            <tr>
                <th scope="col">Date</th><th scope="col">Doc No.</th><th scope="col">Description</th>
                <th scope="col" class="soa-money">Debit (RM)</th><th scope="col" class="soa-money">Credit (RM)</th><th scope="col" class="soa-money">Balance (RM)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="soa-nowrap">{{ $statement['from']->format('d/m/Y') }}</td><td></td><td>Balance B/F</td>
                <td class="soa-money"></td><td class="soa-money"></td><td class="soa-money">{{ $money($statement['opening']) }}</td>
            </tr>
            @forelse($statement['rows'] as $row)
                <tr>
                    <td class="soa-nowrap">{{ $row['date']->format('d/m/Y') }}</td>
                    <td class="soa-nowrap">{{ $row['doc_no'] }}</td>
                    <td>{{ $row['description'] }}@if($row['detail'])<small>{{ $row['detail'] }}</small>@endif</td>
                    <td class="soa-money">{{ $money($row['debit']) }}</td>
                    <td class="soa-money">{{ $money($row['credit']) }}</td>
                    <td class="soa-money">{{ $money($row['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6">No invoices or payments in this period.</td></tr>
            @endforelse
            <tr class="soa-total">
                <td colspan="3">Total</td>
                <td class="soa-money">{{ $money($statement['debits']) }}</td>
                <td class="soa-money">{{ $money($statement['credits']) }}</td>
                <td class="soa-money">{{ $money($statement['closing']) }}</td>
            </tr>
        </tbody>
    </table>
    @if($statement['wallet'] > 0)
        <p>The owner's wallet also holds RM {{ $money($statement['wallet']) }} today. It is shared by all of this owner's places and is not deducted above.</p>
    @endif
    @if($statement['note'] !== '')<div class="soa-note">{{ $statement['note'] }}</div>@endif
</div>
