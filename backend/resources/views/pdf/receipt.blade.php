@extends('pdf.layout')
@section('title', 'Reçu '.$payment->receipt_number)
@section('content')
    @php($fmt = fn ($v) => number_format($v, 0, ',', ' ').' FCFA')
    <h1>Reçu de paiement n° {{ $payment->receipt_number }}</h1>
    @if($payment->isCancelled())
        <p style="color:#DC4545;font-weight:bold">PAIEMENT ANNULÉ le {{ $payment->cancelled_at->format('d/m/Y') }} — {{ $payment->cancel_reason }}</p>
    @endif
    <table style="margin-top:12px">
        <tr><td class="muted" style="width:40%">Chauffeur</td><td><strong>{{ $payment->driver->fullName() }}</strong> · {{ $payment->driver->phone }}</td></tr>
        <tr><td class="muted">Rémunération du mois</td><td>{{ ucfirst($payment->payroll->period->locale('fr')->translatedFormat('F Y')) }}</td></tr>
        <tr><td class="muted">Date du paiement</td><td>{{ $payment->paid_on->format('d/m/Y') }}</td></tr>
        <tr><td class="muted">Mode de paiement</td><td>{{ $payment->method->label() }}{{ $payment->reference ? ' · réf. '.$payment->reference : '' }}</td></tr>
        <tr><td class="muted">Montant payé</td><td style="font-size:14px;color:#087A42"><strong>{{ $fmt($payment->amount) }}</strong></td></tr>
    </table>
    <h1 style="margin-top:18px">Détail de la rémunération</h1>
    <table>
        <tr><td>Recettes du mois</td><td class="num">{{ $fmt($payment->payroll->gross_revenue) }}</td></tr>
        <tr><td>Commission brute</td><td class="num">{{ $fmt($payment->payroll->commission_amount) }}</td></tr>
        <tr><td>Retenues (avances, prêts, recettes non remises)</td><td class="num">- {{ $fmt($payment->payroll->deductions_amount) }}</td></tr>
        <tr class="total"><td>Net à payer</td><td class="num">{{ $fmt($payment->payroll->net_amount) }}</td></tr>
        <tr><td>Total déjà payé (ce reçu inclus)</td><td class="num">{{ $fmt($payment->payroll->paid_amount) }}</td></tr>
        <tr><td>Reste à payer</td><td class="num">{{ $fmt($payment->payroll->remaining()) }}</td></tr>
        <tr><td>Dette reportée sur le mois suivant</td><td class="num">{{ $fmt($payment->payroll->carried_debt) }}</td></tr>
    </table>
    <table style="margin-top:40px">
        <tr>
            <td style="border:none;width:50%">Signature du chauffeur</td>
            <td style="border:none">Pour le propriétaire{{ $payment->recorder ? ' ('.$payment->recorder->name.')' : '' }}</td>
        </tr>
    </table>
@endsection
