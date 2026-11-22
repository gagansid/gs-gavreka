@php($record = $getRecord())
<section class="gv-card">
    <header class="gv-card-header"><x-filament::icon icon="heroicon-o-paper-airplane" class="gv-card-icon" /><div><h2>{{ __('editor.replies') }}</h2></div></header>
    <div class="gv-card-body gv-flush gv-table-scroll">
        <table class="gv-mini-table">
            <thead><tr><th>{{ __('admin.subject') }}</th><th>{{ __('admin.author') }}</th><th>{{ __('admin.status') }}</th></tr></thead>
            <tbody>
                @foreach ($record->replies()->with('author')->get() as $reply)
                    <tr>
                        <td>{{ $reply->subject }}<small>{{ \Illuminate\Support\Str::limit($reply->body, 160) }}</small></td>
                        <td>{{ $reply->author?->name ?? '—' }}<small>{{ $reply->created_at->timezone(\App\Filament\Shared\ResourceTable::zone())->translatedFormat(\App\Filament\Shared\ResourceTable::dateTimeFormat()) }}</small></td>
                        <td><x-ui.badge :label="__($reply->delivered ? 'editor.reply_delivered' : 'editor.reply_not_delivered')" :tone="$reply->delivered ? 'success' : 'danger'" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
