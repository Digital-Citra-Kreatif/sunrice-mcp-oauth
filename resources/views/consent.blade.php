@extends('mcp-oauth::layout')
@section('title', 'Connect '.$client->name)
@section('content')
    <h1>Connect {{ $client->name }} to {{ $resource->name }}?</h1>
    <dl>
        <dt>Your account</dt><dd>{{ $user->email }}</dd>
        <dt>Server</dt><dd>{{ $resource->url() }}</dd>
        <dt>Returns to</dt><dd>{{ in_array($returnsTo, ['localhost', '127.0.0.1', '[::1]'], true) ? 'an app on this computer' : $returnsTo }}</dd>
    </dl>
    @if ($refusal !== null)
        <p class="refusal" role="alert">{{ $refusal }}</p>
    @else
        <p>It will be able to:</p>
        <ul>
            @foreach ($resource->can as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>
    @endif
    <form method="post" action="{{ route('sunrice.admin.mcp-oauth.decide') }}">
        @csrf
        @foreach ($fields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        @if ($refusal === null && $resource->readOnly)
            <label><input type="checkbox" name="read_only" value="1"> Read only: it can look, but not change or propose anything</label>
        @endif
        <div class="buttons">
            <button name="decision" value="deny">{{ $refusal === null ? 'Deny' : 'Go back' }}</button>
            @if ($refusal === null)
                <button class="primary" name="decision" value="approve">Approve</button>
            @endif
        </div>
    </form>
    @if ($refusal === null)
        <small>Approve only if you started this yourself. Access lasts {{ $days }} days; end it sooner under AI access.</small>
    @endif
@endsection
