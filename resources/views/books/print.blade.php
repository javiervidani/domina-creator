<!doctype html>
<html lang="{{ $m['lang'] }}" dir="{{ $m['dir'] }}">
<head>
<meta charset="utf-8">
<title>{{ $m['title'] }}</title>
{{-- A clean page to print or save as PDF from the browser: A4, one chapter per page start, right to left when the book is. --}}
<style>
  @page { size: A4; margin: 25mm 22mm; }
  body { font-family: "Heebo", "Arial", sans-serif; font-size: 12pt; line-height: 1.7; color: #111; margin: 0; }
  .sheet { max-width: 170mm; margin: 0 auto; padding: 10mm 0; }
  h1 { font-size: 22pt; margin: 0 0 12mm; page-break-after: avoid; }
  p { margin: 0 0 4.2mm; text-align: start; orphans: 3; widows: 3; }
  .chapter, .front { page-break-before: always; }
  .title-page { text-align: center; padding-top: 70mm; }
  .title-page h1 { font-size: 34pt; }
  .title-page .sub { font-size: 16pt; margin-bottom: 4mm; }
  .toc ol { list-style: none; padding: 0; margin: 0; }
  .toc li { padding: 1.5mm 0; border-bottom: 1px dotted #bbb; }
  mark { background: #ffe9b8; }
  .note { position: sticky; top: 0; background: #ffe9b8; padding: 6px 12px; font: 13px sans-serif; direction: ltr; }
  @media print { .note { display: none; } mark { background: none; } }
</style>
</head>
<body>
@if ($m['gaps'])<div class="note">{{ $m['gaps'] }} gap{{ $m['gaps'] > 1 ? 's' : '' }} for your own stories are still marked [[like this]] in the chapters. Fill them in before you print.</div>@endif
<div class="sheet">
  <div class="title-page"><h1>{{ $m['title'] }}</h1>@if ($m['subtitle'])<div class="sub">{{ $m['subtitle'] }}</div>@endif @if ($m['author'])<div class="sub">{{ $m['author'] }}</div>@endif</div>
  @if ($m['chapters'] || $m['intro'])
  <div class="front toc"><h1>{{ $m['labels']['contents'] }}</h1><ol>
    @if ($m['intro'])<li>{{ $m['labels']['intro'] }}</li>@endif
    @foreach ($m['chapters'] as $c)<li>{{ $c['title'] }}</li>@endforeach
    @if ($m['about'])<li>{{ $m['labels']['about'] }}</li>@endif
  </ol></div>
  @endif
  @if ($m['intro'])<div class="front"><h1>{{ $m['labels']['intro'] }}</h1>@foreach ($m['intro'] as $p)<p>{!! nl2br(e($p)) !!}</p>@endforeach</div>@endif
  @foreach ($m['chapters'] as $c)
    <div class="chapter"><h1>{{ $c['title'] }}</h1>@foreach ($c['paras'] as $p)<p>{!! preg_replace('/\[\[(.+?)\]\]/us', '<mark>[$1]</mark>', nl2br(e($p))) !!}</p>@endforeach</div>
  @endforeach
  @if ($m['about'])<div class="front"><h1>{{ $m['labels']['about'] }}</h1>@foreach ($m['about'] as $p)<p>{!! nl2br(e($p)) !!}</p>@endforeach</div>@endif
</div>
</body>
</html>
