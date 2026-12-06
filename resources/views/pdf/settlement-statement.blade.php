<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Liquidación #{{ $number }}</title>
    <style>
        @page { margin: 40px 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #0F1012; line-height: 1.45; }
        .muted { color: #5D5C58; }
        .header { width: 100%; border-bottom: 2px solid #0F1012; padding-bottom: 12px; margin-bottom: 20px; }
        .header td { vertical-align: bottom; }
        .title { font-size: 18px; font-weight: bold; margin: 0 0 2px; }
        .facts { width: 100%; margin-bottom: 20px; }
        .facts td { vertical-align: top; width: 50%; padding-right: 12px; }
        .label { font-size: 9px; text-transform: uppercase; letter-spacing: 0.06em; color: #5D5C58; margin: 0 0 2px; }
        .value { margin: 0 0 10px; }
        table.lines { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        table.lines th { font-size: 9px; text-transform: uppercase; letter-spacing: 0.06em; color: #5D5C58; text-align: left; border-bottom: 1px solid #DCDAD5; padding: 6px 4px; }
        table.lines td { border-bottom: 1px solid #DCDAD5; padding: 7px 4px; vertical-align: top; }
        .num, table.lines .num { text-align: right; white-space: nowrap; }
        .totals { width: 60%; margin-left: 40%; border-collapse: collapse; }
        .totals td { padding: 5px 4px; }
        .totals .grand td { border-top: 2px solid #0F1012; font-size: 14px; font-weight: bold; padding-top: 8px; }
        .notice { margin-top: 24px; padding: 12px 14px; background: #F5F4F1; border-left: 3px solid #CC2A1E; }
        .footer { margin-top: 28px; font-size: 9px; color: #5D5C58; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td><img src="{{ $logo }}" alt="PhotoSpeed" width="164" height="24"></td>
            <td style="text-align: right;">
                <p class="title">Resumen de liquidación</p>
                <p class="muted" style="margin: 0;">Liquidación #{{ $number }}</p>
            </td>
        </tr>
    </table>

    <table class="facts">
        <tr>
            <td>
                <p class="label">Para</p>
                <p class="value">{{ $name }}</p>
                <p class="label">Corte</p>
                <p class="value">{{ $cutAt }}@if ($kind)<br><span class="muted">{{ $kind }}</span>@endif</p>
            </td>
            <td>
                <p class="label">Cuenta de pago</p>
                <p class="value">{{ ucfirst($destination) }}</p>
                <p class="label">Llega a más tardar</p>
                <p class="value">{{ ucfirst($payBy) }}</p>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th>Evento</th>
                <th>Rol</th>
                <th class="num">Fotos sueltas</th>
                <th class="num">Paquetes</th>
                <th class="num">Monto</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>{{ $line['event'] }}<br><span class="muted">{{ $line['date'] }}</span></td>
                    <td>{{ $line['role'] }}</td>
                    <td class="num">{{ $line['photos'] }}</td>
                    <td class="num">{{ $line['packages'] }}</td>
                    <td class="num">{{ $line['amount'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>Ventas liquidadas ({{ $photos }} {{ $photos === 1 ? 'foto suelta' : 'fotos sueltas' }}, {{ $packages }} {{ $packages === 1 ? 'paquete' : 'paquetes' }})</td>
            <td class="num">{{ $amount }}</td>
        </tr>
        @if ($transferFee)
            <tr>
                <td>Costo de transferencia y gestión del pago</td>
                <td class="num">−{{ $transferFee }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>Recibes</td>
            <td class="num">{{ $transferAmount }}</td>
        </tr>
    </table>

    <div class="notice">
        Te transferimos {{ $transferAmount }} a tu {{ $destination }} a más tardar el {{ $payBy }}. Cuando lo hagamos te llega otro correo con la referencia.
    </div>

    <p class="footer">
        PhotoSpeed cobra las ventas en nombre de los fotógrafos y organizadores, y retiene su comisión antes de pagarles. Cada fotógrafo y organizador responde por sus impuestos.
    </p>
</body>
</html>
