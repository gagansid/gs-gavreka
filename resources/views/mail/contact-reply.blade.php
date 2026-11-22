{{ $replyBody }}

—
{{ \App\Support\Seo::siteName() }}

> {{ __('editor.reply_quote', ['date' => $contact->created_at->timezone(\App\Filament\Shared\ResourceTable::zone())->format('d M Y H:i'), 'name' => $contact->name]) }}
@foreach (preg_split('/\R/', (string) $contact->message) as $line)
> {{ $line }}
@endforeach
