@extends('layout')
@section('title', $project->business_name)

@section('content')
<h1>{{ $project->business_name }}</h1>
<p class="hint">{{ $project->city }} · status: {{ $project->status }}</p>

@if (session('notice'))
    <div class="notice">{{ session('notice') }}</div>
@endif
@if (session('error'))
    <div class="error">{{ session('error') }}</div>
@endif

<h2>What you gave us</h2>
@forelse ($project->sources->whereNotIn('status', ['suggested']) as $source)
    <div class="card">
        <strong>{{ $source->label }}</strong>
        <span class="tag">{{ $source->type }}</span>
        <span class="tag">{{ $source->status }}</span>
        <div class="small">{{ \Illuminate\Support\Str::limit($source->location, 80) }}</div>

        @if ($source->status === 'blocked')
            <form method="POST" action="{{ route('projects.paste', $project->token) }}">
                @csrf
                <input type="hidden" name="source_id" value="{{ $source->id }}">
                <div class="small">This site does not let us read it. Please paste the phone, address, hours and what you offer from it:</div>
                <textarea name="details" rows="4" required></textarea>
                <button type="submit">Use this text</button>
            </form>
        @endif
    </div>
@empty
    <p>Nothing added yet. We can still search the web for you.</p>
@endforelse

<form method="POST" action="{{ route('projects.gather', $project->token) }}">
    @csrf
    <button type="submit">Read my files and search the web</button>
</form>
<p class="small">This can take up to a minute. Please wait after clicking.</p>

@if ($suggested->count())
    <h2>Is any of these your business?</h2>
    <p class="hint">Many businesses share a name. Tick only the pages that are really yours.</p>
    <form method="POST" action="{{ route('projects.choose', $project->token) }}">
        @csrf
        @foreach ($suggested as $s)
            <label class="pick">
                <input type="checkbox" name="pick[]" value="{{ $s->id }}">
                <span>
                    <strong>{{ $s->label }}</strong><br>
                    <span class="small">{{ $s->location }}</span><br>
                    <span class="small">{{ $s->raw_text }}</span>
                </span>
            </label>
        @endforeach
        <button type="submit">Use the ticked pages</button>
    </form>
@endif

<h2>Check your facts</h2>
<p class="hint">Nothing goes on your website until you confirm it. Pick the right one, or type your own.</p>

<form method="POST" action="{{ route('projects.review', $project->token) }}">
    @csrf

    @foreach ($single as $field)
        @php $options = $project->facts->where('field', $field)->where('status', '!=', 'rejected'); @endphp
        <div class="card">
            <strong>{{ ucfirst($field) }}</strong>
            @if ($options->count() > 1)
                <div class="notice">We found different answers. Please pick the right one.</div>
            @endif

            @foreach ($options as $fact)
                <label class="pick">
                    <input type="radio" name="single[{{ $field }}]" value="{{ $fact->id }}" @checked($options->count() === 1 || $fact->status === 'confirmed')>
                    <span>{{ $fact->value }}<br><span class="small">from {{ $fact->source?->label ?? 'you' }}</span></span>
                </label>
            @endforeach

            @if ($options->count())
                <label class="pick">
                    <input type="radio" name="single[{{ $field }}]" value="custom">
                    <span>None of these, I will type it below</span>
                </label>
                <label class="pick">
                    <input type="radio" name="single[{{ $field }}]" value="skip">
                    <span>Leave this off my website</span>
                </label>
            @endif

            <input type="text" name="custom[{{ $field }}]" placeholder="{{ $options->count() ? 'Type the right one here' : 'Not found. Type it, or leave empty to skip' }}">
        </div>
    @endforeach

    @foreach ($multi as $field)
        @php $options = $project->facts->where('field', $field)->where('status', '!=', 'rejected'); @endphp
        @if ($options->count())
            <div class="card">
                <strong>{{ $field === 'service' ? 'Services and prices' : 'About your business' }}</strong>
                <div class="small">Tick everything that is true.</div>
                @foreach ($options as $fact)
                    <label class="pick">
                        <input type="checkbox" name="multi[]" value="{{ $fact->id }}" @checked($fact->status === 'confirmed')>
                        <span>{{ $fact->value }}<br><span class="small">from {{ $fact->source?->label ?? 'you' }}</span></span>
                    </label>
                @endforeach
            </div>
        @endif
    @endforeach

    <button type="submit">Save my confirmed facts</button>
</form>

<form method="POST" action="{{ route('projects.generate', $project->token) }}">
    @csrf
    <button type="submit">Build my website from my confirmed facts</button>
</form>
<p class="small">This can take up to a minute. Your confirmed facts are saved even if the AI fails.</p>

@if ($project->sections->count())
    <h2>Your website draft</h2>
    <p class="hint">Edit any text and save it, or ask the AI to rewrite just one section from your confirmed facts.</p>

    @foreach ($project->sections as $section)
               @php $c = $section->content; $msg = session('section_msg'); @endphp
        <div class="card" id="section-{{ $section->section_key }}">
            <strong>{{ ucfirst($section->section_key) }}</strong>
            @if ($msg && $msg['key'] === $section->section_key)
                <div class="{{ $msg['type'] }}">{{ $msg['text'] }}</div>
            @endif

            <form method="POST" action="{{ route('projects.section.update', [$project->token, $section->section_key]) }}">
                @csrf
                @if ($section->section_key === 'hero')
                    <label>Headline</label>
                    <input type="text" name="headline" value="{{ $c['headline'] ?? '' }}">
                    <label>Tagline</label>
                    <input type="text" name="tagline" value="{{ $c['tagline'] ?? '' }}">
                @elseif ($section->section_key === 'about')
                    <label>About text</label>
                    <textarea name="text" rows="4">{{ $c['text'] ?? '' }}</textarea>
                @elseif ($section->section_key === 'services')
                    <label>One item per line</label>
                    <textarea name="items" rows="5">{{ implode("\n", $c['items'] ?? []) }}</textarea>
                @else
                    @foreach (['phone', 'email', 'address', 'hours'] as $f)
                        <label>{{ ucfirst($f) }}</label>
                        <input type="text" name="{{ $f }}" value="{{ $c[$f] ?? '' }}">
                    @endforeach
                @endif
                <button type="submit">Save this section</button>
            </form>

            <form method="POST" action="{{ route('projects.section.regenerate', [$project->token, $section->section_key]) }}">
                @csrf
                <button type="submit" class="secondary">Regenerate this section</button>
            </form>

            @if (in_array($section->section_key, ['services', 'contact']))
                <div class="small">This resets the section to your confirmed facts. No AI is used here.</div>
            @endif
        </div>
    @endforeach

    <h2>Publish</h2>
    <p><a href="{{ route('projects.preview', $project->token) }}" target="_blank">Preview your website</a></p>

    @if ($project->status === 'published')
        <div class="notice">Your website is live at
            <a href="{{ route('site.public', $project->slug) }}" target="_blank">{{ route('site.public', $project->slug) }}</a>
        </div>
        <form method="POST" action="{{ route('projects.unpublish', $project->token) }}">
            @csrf
            <button type="submit">Make it private again</button>
        </form>
    @else
        <form method="POST" action="{{ route('projects.publish', $project->token) }}">
            @csrf
            <button type="submit">Publish my website</button>
        </form>
    @endif
@endif

<p class="small">Keep this page link. It is your private link: {{ url()->current() }}</p>
@endsection