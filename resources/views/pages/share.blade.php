@extends('pages.layout', [
    'title' => $page->title,
    'description' => $page->summary,
    'canonical' => $page->url,
    'image' => $page->imageUrl,
    'appUrl' => $page->appUrl,
    'cta' => __('web.open_in_app'),
])

@section('content')
<article>
<img class="hero" src="{{ $page->imageUrl }}" width="1200" height="630" alt="{{ __('web.photo_of', ['title' => $page->title]) }}">
<h1>{{ $page->title }}</h1>
@if ($page->headline !== null)
<p class="lead">{{ $page->headline }}</p>
@endif
@if ($page->district !== null)
<p class="muted">{{ __('web.district') }}: {{ $page->district }}</p>
@endif
@if ($page->by !== null)
<p class="muted">{{ $page->by }}</p>
@endif
@if ($page->facts !== [])
<section class="card">
<h2 style="margin-top:0">{{ __('web.details') }}</h2>
<dl class="facts">
@foreach ($page->facts as $fact)
<dt>{{ $fact['label'] }}</dt><dd>{{ $fact['value'] }}</dd>
@endforeach
</dl>
</section>
@endif
@if ($page->description !== '')
<section class="card"><p class="text">{{ $page->description }}</p></section>
@endif
@if (count($page->photos) > 1)
<h2>{{ __('web.photos') }}</h2>
<div class="photos">
@foreach ($page->photos as $photo)
<img src="{{ $photo['url'] }}" loading="lazy" alt="{{ __('web.photo_of', ['title' => $page->title]) }}">
@endforeach
</div>
@endif
</article>
@endsection
