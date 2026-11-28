@extends('layout')
@section('title', $project->business_name)

@section('content')
<h1>{{ $project->business_name }}</h1>
<p class="hint">{{ $project->city }} · status: {{ $project->status }}</p>

<h2>What you gave us</h2>
@forelse ($project->sources as $source)
    <div class="card">
        <strong>{{ $source->label }}</strong>
        <span class="tag">{{ $source->type }}</span>
        <div class="small">{{ $source->location }}</div>
    </div>
@empty
    <p>Nothing added. We will search the web and ask you for the details.</p>
@endforelse

<p class="small">Keep this page link. It is your private link: {{ url()->current() }}</p>
@endsection