<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $project->business_name }}, {{ $project->city }}</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 0; color: #222; line-height: 1.6; }
        .bar { background: #fef9c3; color: #854d0e; text-align: center; padding: 8px; font-size: 14px; }
        header { background: #1f2937; color: #fff; text-align: center; padding: 80px 20px; }
        header h1 { margin: 0 0 12px; font-size: 40px; }
        header p { margin: 0; font-size: 20px; color: #d1d5db; }
        section { max-width: 700px; margin: 0 auto; padding: 40px 20px; }
        h2 { border-bottom: 2px solid #e5e7eb; padding-bottom: 8px; }
        ul { padding-left: 20px; }
        footer { text-align: center; color: #888; padding: 30px; font-size: 14px; }
    </style>
</head>
<body>
@php
    $get = fn ($key) => $sections->get($key)?->content ?? [];
    $hero = $get('hero');
    $about = $get('about');
    $items = $get('services')['items'] ?? [];
    $contact = $get('contact');
@endphp

@if ($project->status !== 'published')
    <div class="bar">Preview only. Your website is not published yet.</div>
@endif

<header>
    <h1>{{ $hero['headline'] ?? $project->business_name }}</h1>
    @if (!empty($hero['tagline']))
        <p>{{ $hero['tagline'] }}</p>
    @endif
</header>

@if (!empty($about['text']))
    <section>
        <h2>About us</h2>
        <p>{{ $about['text'] }}</p>
    </section>
@endif

@if (count($items))
    <section>
        <h2>What we offer</h2>
        <ul>
            @foreach ($items as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    </section>
@endif

@if (count($contact))
    <section>
        <h2>Visit or call us</h2>
        @isset($contact['address']) <p>{{ $contact['address'] }}</p> @endisset
        @isset($contact['hours']) <p>Open: {{ $contact['hours'] }}</p> @endisset
        @isset($contact['phone']) <p>Phone: {{ $contact['phone'] }}</p> @endisset
        @isset($contact['email']) <p>Email: {{ $contact['email'] }}</p> @endisset
    </section>
@endif

<footer>{{ $project->business_name }}, {{ $project->city }}</footer>
</body>
</html>