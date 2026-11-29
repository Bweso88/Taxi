<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0F172A; }
        .brand { color: #087A42; font-size: 18px; font-weight: bold; letter-spacing: .5px; }
        .tagline { color: #5B697E; font-size: 9px; }
        .header { border-bottom: 2px solid #087A42; padding-bottom: 8px; margin-bottom: 14px; }
        h1 { font-size: 14px; margin: 0 0 2px; color: #064E32; }
        .muted { color: #5B697E; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #E8F5ED; color: #064E32; text-align: left; padding: 6px 5px; font-size: 9px; text-transform: uppercase; }
        td { padding: 5px; border-bottom: 1px solid #E2E8F0; }
        td.num, th.num { text-align: right; white-space: nowrap; }
        tr.total td { font-weight: bold; background: #F5F7F6; border-top: 2px solid #087A42; }
        .footer { position: fixed; bottom: -12px; left: 0; right: 0; font-size: 8px; color: #94A3B8; text-align: center; }
    </style>
</head>
<body>
<div class="header">
    <div class="brand">TAXI MANAGER</div>
    <div class="tagline">Gestion de flotte de taxis · Montants en FCFA (XAF)</div>
</div>
@yield('content')
<div class="footer">Document généré le {{ now()->format('d/m/Y à H:i') }} par TAXI MANAGER</div>
</body>
</html>
