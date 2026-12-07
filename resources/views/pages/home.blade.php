@extends('pages.layout', [
    'title' => $city === null ? __('web.site_name') : $city,
    'description' => __('web.tagline'),
    'canonical' => \App\Domains\Web\Support\ShareLinks::home(),
])

@section('content')
<h1>{{ __('web.site_name') }}@if ($city !== null) - {{ $city }}@endif</h1>
<p class="muted">{{ __('web.tagline') }}</p>
<ul class="list">
@foreach (\App\Domains\Web\Enums\IndexSection::cases() as $section)
<li><a class="item" href="{{ \App\Domains\Web\Support\ShareLinks::index($section) }}"><b>{{ $section->label() }}</b></a></li>
@endforeach
</ul>
@endsection
