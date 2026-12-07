<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} | {{ __('web.site_name') }}</title>
<meta name="description" content="{{ $description }}">
@if ($noindex ?? false)
<meta name="robots" content="noindex">
@endif
@isset($canonical)
<link rel="canonical" href="{{ $canonical }}">
@endisset
@isset($previous)
<link rel="prev" href="{{ $previous }}">
@endisset
@isset($next)
<link rel="next" href="{{ $next }}">
@endisset
<meta property="og:site_name" content="{{ __('web.site_name') }}">
<meta property="og:locale" content="ar_EG">
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical ?? url()->current() }}">
<meta property="og:image" content="{{ $image ?? \App\Domains\Web\Support\ShareLinks::defaultImage() }}">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="{{ \App\Domains\Web\Support\ShareLinks::IMAGE_WIDTH }}">
<meta property="og:image:height" content="{{ \App\Domains\Web\Support\ShareLinks::IMAGE_HEIGHT }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:description" content="{{ $description }}">
<meta name="twitter:image" content="{{ $image ?? \App\Domains\Web\Support\ShareLinks::defaultImage() }}">
<meta name="theme-color" content="#0b6b37">
<style>
{!! \App\Http\PublicPageFonts::css() !!}
:root{--green:#0b6b37;--ink:#14201a;--muted:#5c6b63;--bg:#f5f7f4;--card:#fff;--line:#e3e9e4;--accent:#ffc93c}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font:400 16px/1.7 "Readex Pro",system-ui,"Segoe UI",Tahoma,sans-serif}
a{color:var(--green)}
.top{background:var(--green)}
.top a{display:block;max-width:720px;margin:0 auto;padding:12px 16px;color:#fff;font-weight:600;font-size:20px;text-decoration:none}
main{max-width:720px;margin:0 auto;padding:16px 16px 96px}
h1{font-size:24px;line-height:1.4;margin:8px 0 4px}
h2{font-size:18px;margin:24px 0 8px}
.lead{font-size:20px;font-weight:600;color:var(--green);margin:0}
.muted{color:var(--muted);margin:4px 0}
.card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:16px;margin:16px 0}
.hero{display:block;width:100%;height:auto;aspect-ratio:1200/630;object-fit:cover;border-radius:16px;background:var(--line)}
.facts{margin:0;display:grid;grid-template-columns:auto 1fr;gap:6px 16px}
.facts dt{color:var(--muted)}
.facts dd{margin:0;font-weight:600}
.text{white-space:pre-line;margin:0;overflow-wrap:anywhere}
.photos{display:grid;grid-template-columns:repeat(2,1fr);gap:8px}
.photos img{display:block;width:100%;height:auto;aspect-ratio:4/3;object-fit:cover;border-radius:10px;background:var(--line)}
.list{list-style:none;margin:16px 0;padding:0;display:grid;gap:12px}
.item{display:flex;gap:12px;background:var(--card);border:1px solid var(--line);border-radius:16px;padding:12px;color:inherit;text-decoration:none}
.item img,.item .ph{flex:none;width:96px;height:96px;object-fit:cover;border-radius:10px;background:var(--line)}
.item b{display:block;line-height:1.5}
.chips{display:flex;flex-wrap:wrap;gap:8px;margin:12px 0;padding:0;list-style:none}
.chips a{display:block;padding:4px 12px;border:1px solid var(--line);border-radius:999px;background:var(--card);text-decoration:none;font-size:14px}
.chips a[aria-current]{background:var(--green);border-color:var(--green);color:#fff}
.pager{display:flex;justify-content:space-between;margin:16px 0}
.cta{position:fixed;inset-inline:0;bottom:0;padding:12px 16px;background:var(--card);border-top:1px solid var(--line)}
.cta a{display:block;max-width:688px;margin:0 auto;padding:12px;border-radius:10px;background:var(--green);color:#fff;font-weight:600;text-align:center;text-decoration:none}
.cta a:focus-visible,a:focus-visible{outline:3px solid var(--accent);outline-offset:2px}
</style>
</head>
<body>
<header class="top"><a href="{{ \App\Domains\Web\Support\ShareLinks::home() }}">{{ __('web.site_name') }}</a></header>
<main>
@yield('content')
</main>
<div class="cta"><a href="{{ $appUrl ?? \App\Domains\Web\Support\ShareLinks::app() }}">{{ $cta ?? __('web.open_app') }}</a></div>
</body>
</html>
