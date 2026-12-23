<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title')</title>
<style>
    @page { margin: 16mm 14mm; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif; font-size: 11px; color: #1b1f24; margin: 0; }
    h1 { font-size: 20px; margin: 0 0 2px; }
    h2 { font-size: 13px; margin: 18px 0 6px; border-bottom: 1px solid #c9ced6; padding-bottom: 3px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { text-align: left; padding: 5px 6px; vertical-align: top; }
    table.grid th { background: #eef1f5; border: 1px solid #c9ced6; font-size: 10px; text-transform: uppercase; letter-spacing: .03em; }
    table.grid td { border: 1px solid #dde1e7; }
    .num { text-align: right; white-space: nowrap; }
    .muted { color: #5b6470; }
    .head td { padding: 0; }
    .brand { text-align: right; font-size: 10px; color: #5b6470; }
    .meta td { padding: 2px 0; }
    .meta td:first-child { width: 120px; color: #5b6470; }
    .totals { width: 46%; margin-left: 54%; }
    .totals td { padding: 3px 6px; }
    .totals tr.final td { border-top: 2px solid #1b1f24; font-weight: bold; font-size: 12px; }
    .stamp { display: inline-block; border: 2px solid #b42318; color: #b42318; padding: 2px 10px; font-weight: bold; letter-spacing: .1em; }
    .stamp.ok { border-color: #067647; color: #067647; }
    .sign { margin-top: 46px; }
    .sign td { width: 33%; padding-right: 18px; }
    .sign .line { border-top: 1px solid #1b1f24; padding-top: 3px; font-size: 10px; color: #5b6470; }
    .foot { margin-top: 24px; font-size: 10px; color: #5b6470; border-top: 1px solid #dde1e7; padding-top: 6px; }
    .tw { overflow-x: auto; max-width: 100%; }
    .toolbar { margin: 0 0 14px; }
    .toolbar button { font: inherit; padding: 6px 14px; cursor: pointer; }
    @media print { .toolbar { display: none; } }
    @media screen and (max-width: 600px) { .totals { width: 100%; margin-left: 0; } .brand { text-align: left; } }
</style>
</head>
<body>
@unless($pdf)
    <div class="toolbar"><button type="button" id="print-btn">Print</button></div>
    <script nonce="{{ $cspNonce ?? '' }}">
        document.getElementById('print-btn').addEventListener('click', function () { window.print(); });
    </script>
@endunless

<table class="head">
    <tr>
        <td>
            <h1>@yield('doc_title')</h1>
            @yield('doc_subtitle')
        </td>
        <td class="brand">
            <strong style="font-size:13px;color:#1b1f24">{{ $company['name'] }}</strong><br>
            @if($company['address']){!! nl2br(e($company['address'])) !!}<br>@endif
            @if($company['phone']){{ $company['phone'] }}<br>@endif
            @if($company['email']){{ $company['email'] }}@endif
        </td>
    </tr>
</table>

@yield('content')

@if(trim($__env->yieldContent('footer')) !== '' || $company['footer'])
    <div class="foot">@yield('footer'){{ $company['footer'] }}</div>
@endif
</body>
</html>
