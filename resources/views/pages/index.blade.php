@extends('pages.layout', [
    'title' => $index->title,
    'description' => $index->description,
    'canonical' => $index->url,
    'previous' => $index->previousUrl,
    'next' => $index->nextUrl,
    'noindex' => $index->items === [],
])

@section('content')
<h1>{{ $index->title }}</h1>
<p class="muted">{{ $index->description }}</p>
<ul class="chips">
<li><a href="{{ \App\Domains\Web\Support\ShareLinks::index($index->section) }}" @if (collect($index->districts)->doesntContain('current', true)) aria-current="page" @endif>{{ __('web.all_districts') }}</a></li>
@foreach ($index->districts as $district)
<li><a href="{{ $district['url'] }}" @if ($district['current']) aria-current="page" @endif>{{ $district['name'] }}</a></li>
@endforeach
</ul>
@if ($index->items === [])
<p class="card">{{ __('web.empty') }}</p>
@else
<ul class="list">
@foreach ($index->items as $item)
<li><a class="item" href="{{ $item['url'] }}">
@if ($item['thumb'] !== null)
<img src="{{ $item['thumb'] }}" width="96" height="96" loading="lazy" alt="">
@else
<span class="ph"></span>
@endif
<span><b>{{ $item['title'] }}</b>
@if ($item['headline'] !== null)
<span class="lead" style="font-size:16px">{{ $item['headline'] }}</span><br>
@endif
@if ($item['district'] !== null)
<span class="muted">{{ $item['district'] }}</span>
@endif
</span></a></li>
@endforeach
</ul>
@endif
@if ($index->previousUrl !== null || $index->nextUrl !== null)
<nav class="pager">
<span>@if ($index->previousUrl !== null)<a rel="prev" href="{{ $index->previousUrl }}">{{ __('web.previous') }}</a>@endif</span>
<span>@if ($index->nextUrl !== null)<a rel="next" href="{{ $index->nextUrl }}">{{ __('web.next') }}</a>@endif</span>
</nav>
@endif
@endsection
