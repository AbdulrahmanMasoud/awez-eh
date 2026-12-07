@extends('pages.layout', [
    'title' => __('web.missing.title'),
    'description' => __('web.missing.body'),
    'noindex' => true,
])

@section('content')
<h1>{{ __('web.missing.title') }}</h1>
<p>{{ __('web.missing.body') }}</p>
<ul class="list">
@foreach (\App\Domains\Web\Enums\IndexSection::cases() as $section)
<li><a class="item" href="{{ \App\Domains\Web\Support\ShareLinks::index($section) }}"><b>{{ $section->label() }}</b></a></li>
@endforeach
</ul>
@endsection
