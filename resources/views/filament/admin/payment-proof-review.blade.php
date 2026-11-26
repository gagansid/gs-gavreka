@php
    use App\Support\Money;
@endphp

@if ($submission)
    <div class="gv-stack">
        <dl class="gv-facts">
            <div>
                <dt>{{ __('client.invoice_number') }}</dt>
                <dd><span class="gv-code-pill">{{ $term->invoice_number }}</span></dd>
            </div>
            <div>
                <dt>{{ __('client.term_amount') }}</dt>
                <dd><strong>{{ Money::format((int) $term->amount, $term->currency) }}</strong></dd>
            </div>
            <div>
                <dt>{{ __('client.transfer_amount') }}</dt>
                <dd><strong>{{ Money::format((int) $submission->transfer_amount, $term->currency) }}</strong></dd>
            </div>
            <div>
                <dt>{{ __('client.transfer_date') }}</dt>
                <dd>{{ $submission->transfer_date?->translatedFormat($dateFormat) ?? '—' }}</dd>
            </div>
            <div>
                <dt>{{ __('client.sender_bank_name') }}</dt>
                <dd>{{ $submission->sender_bank_name }}</dd>
            </div>
            <div>
                <dt>{{ __('client.sender_account_name') }}</dt>
                <dd>{{ $submission->sender_account_name }}</dd>
            </div>
            @if ($submission->gateway)
                <div>
                    <dt>{{ __('client.destination_account') }}</dt>
                    <dd>{{ $submission->gateway->label }}</dd>
                </div>
            @endif
            <div>
                <dt>{{ __('client.submitted_by') }}</dt>
                <dd>{{ $submission->submitter?->name ?? '—' }} · {{ $submission->created_at?->timezone($zone)->translatedFormat($dateTimeFormat) }}</dd>
            </div>
        </dl>

        @if (filled($submission->reference_note))
            <div class="gv-notice gv-notice-info">
                <x-filament::icon icon="heroicon-o-chat-bubble-left-ellipsis" class="gv-notice-icon" />
                <div>
                    <strong>{{ __('client.reference_note') }}</strong>
                    <p>{{ $submission->reference_note }}</p>
                </div>
            </div>
        @endif

        @if ($submission->attachments->isNotEmpty())
            <div class="gv-stack" style="gap: 8px;">
                <strong style="font-size: 13px;">{{ __('client.uploaded_payment_proofs') }}</strong>
                <div class="gv-proof-preview-grid">
                    @foreach ($submission->attachments as $att)
                        @php
                            $viewUrl = $att->urlForPanel('admin', false);
                            $downloadUrl = $att->urlForPanel('admin', true);
                        @endphp
                        <div class="gv-proof-preview-card">
                            @if ($att->isImage())
                                <a href="{{ $viewUrl }}" target="_blank" rel="noopener noreferrer" class="gv-proof-img-link">
                                    <img src="{{ $viewUrl }}" alt="{{ $att->original_name }}" class="gv-proof-img" />
                                </a>
                            @endif
                            <div class="gv-proof-meta">
                                <strong>{{ $att->original_name }}</strong>
                                <small>{{ $att->humanSize() }} · {{ $att->mime_type }}</small>
                                <div class="gv-inline-actions" style="justify-content: flex-start; margin-top: 6px;">
                                    <a href="{{ $viewUrl }}" target="_blank" rel="noopener noreferrer" class="gv-card-link">
                                        {{ __('admin.view') }}
                                    </a>
                                    <a href="{{ $downloadUrl }}" class="gv-card-link">
                                        {{ __('client.secure_download') }}
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@else
    <div class="gv-empty">
        <p>{{ __('client.no_pending_proof_submission') }}</p>
    </div>
@endif
