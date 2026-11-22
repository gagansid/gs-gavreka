<div class="prose">
    <p>{{ __('editor.copy_help') }}</p>
    @foreach($copy['translations'] as $translation)
        <h3>{{ strtoupper($translation['locale'] ?? '') }} — {{ $translation['title'] ?? '' }}</h3>
        <pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $translation['body'] ?? '' }}</pre>
    @endforeach
</div>
