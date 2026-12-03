{{ $heading }}

@foreach ($paragraphs as $paragraph)
{{ $paragraph }}

@endforeach
@if (! empty($highlight))
{{ $highlight }}

@endif
@if (! empty($actionUrl))
{{ $actionLabel }}: {{ $actionUrl }}
@endif
