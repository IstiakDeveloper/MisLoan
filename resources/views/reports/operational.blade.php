<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
@page { size: A4 {{ $landscape ? 'landscape' : 'portrait' }}; margin: 12mm; }
body { font-family: freeserif, Arial, sans-serif; font-size: 10pt; color: #111; background: #fff; margin: 0; }
header, .heading { text-align: center; }
h1 { font-size: 15pt; font-weight: normal; margin: 0 0 4pt; }
h2 { font-size: 11pt; text-decoration: underline; margin: 4pt 0 14pt; }
.meta { width: 100%; margin-bottom: 4pt; font-size: 9pt; }
.right { text-align: right; }
.register { width: 100%; border-collapse: collapse; font-size: 9pt; }
.register th, .register td { border: 0.6pt solid #444; padding: 3pt; overflow-wrap: anywhere; }
.register th { text-align: center; }
.register th.location { text-align: left; }
.register thead { display: table-header-group; }
.register tr { break-inside: avoid; }
.group td, .total td { font-weight: bold; }
.group td { border-left: 0; border-right: 0; padding-top: 6pt; }
.empty td { padding: 12pt; text-align: center; }
@media screen { body { padding: 22px; } }
@media print { @page { @bottom-right { content: counter(page) " / " counter(pages); } } }
</style>
</head>
<body>
<div class="heading"><h1>{{ $organization }}</h1><div>Office: {{ $office }}</div><h2>{{ $title }}</h2></div>
<table class="meta"><tr><td>Reporting date: {{ $period }}</td><td class="right">Print Date: {{ $printed }}</td></tr>
@foreach($metadata as $key => $value)
<tr><td colspan="2">{{ $key }}: {{ $value }}</td></tr>
@endforeach
</table>
@foreach($sections ?? [['headings' => [], 'body' => $grid]] as $section)
<table class="register"><thead>
@foreach($section['headings'] as $location)
<tr><th colspan="{{ count($columns) }}" class="location">{{ $location }}</th></tr>
@endforeach
<tr>
@foreach($columns as $label)<th>{{ $label }}</th>@endforeach
</tr></thead><tbody>
@foreach($section['body'] as $row)
<tr class="{{ $row['kind'] }}">
@foreach($row['cells'] as $cell)
<td colspan="{{ $cell['span'] }}" class="{{ in_array($cell['type'], ['money','integer','percent']) ? 'right' : '' }}">@if(!empty($cell['link']))<a href="{{ $cell['link'] }}" target="_top">{{ $cell['value'] }}</a>@elseif($cell['value'] !== null){{ match($cell['type']) { 'money' => number_format($cell['value']/100, 2), 'percent' => number_format($cell['value']*100, 2).'%', 'date' => \Carbon\CarbonImmutable::parse($cell['value'])->format('d/m/Y'), default => $cell['value'] } }}@elseif($cell['type'] === 'percent')—@endif</td>
@endforeach
</tr>
@endforeach
</tbody></table>
@endforeach
@if(!empty($note))<p lang="bn">{{ $note }}</p>@endif
@if(!empty($autoPrint))<script>window.addEventListener('load', () => window.print());</script>@endif
</body>
</html>
