{{-- The default public legal page (landlord.legal.view). A host with a marketing site points
     that config at its own view; the same variables are passed. $body is operator-authored HTML
     (landlord_legal update permission), printed as written, as in Pando. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ config('landlord.branding.name') }}</title>
</head>
<body>
<main>
    <p>{{ $label }}</p>
    <h1>{{ $title }}</h1>
    <p>Version {{ $version }}@if($effectiveDate) · effective {{ $effectiveDate }}@endif</p>
    <article>{!! $body !!}</article>
    <nav>
        <h2>Related documents</h2>
        <ul>
            @foreach($related as $doc)
                <li><a href="{{ $doc['path'] }}">{{ $doc['title'] }}</a></li>
            @endforeach
        </ul>
    </nav>
</main>
</body>
</html>
