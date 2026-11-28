@extends('layout')
@section('title', 'Start your website')

@section('content')
<h1>Build my website</h1>
<p class="hint">Tell us what you have. Leave anything empty and we will ask you later. We never make up facts.</p>

@if ($errors->any())
    <div class="error">
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ route('projects.store') }}" enctype="multipart/form-data">
    @csrf

    <label>Business name *</label>
    <input type="text" name="business_name" value="{{ old('business_name') }}" required>

    <label>City *</label>
    <input type="text" name="city" value="{{ old('city') }}" required>

    <label>Instagram link</label>
    <input type="url" name="instagram" value="{{ old('instagram') }}" placeholder="https://instagram.com/yourbusiness">

    <label>Facebook link</label>
    <input type="url" name="facebook" value="{{ old('facebook') }}" placeholder="https://facebook.com/yourbusiness">

    <label>Google Business listing link</label>
    <input type="url" name="google_listing" value="{{ old('google_listing') }}" placeholder="https://maps.app.goo.gl/...">

    <label>Files (PDF, price list, photos, up to 5, 5 MB each)</label>
    <input type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.txt">

    <button type="submit">Save and continue</button>
</form>
@endsection