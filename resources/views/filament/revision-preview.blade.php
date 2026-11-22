@if($revision)
<div class="gv-card">
    <div class="gv-card-header"><strong>{{ $revision->snapshot['title'] ?? '' }}</strong></div>
    <div class="gv-card-body">
        <p>{{ $revision->snapshot['excerpt'] ?? '' }}</p>
        <pre style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:320px;overflow:auto">{{ $revision->snapshot['body'] ?? '' }}</pre>
    </div>
</div>
@endif
