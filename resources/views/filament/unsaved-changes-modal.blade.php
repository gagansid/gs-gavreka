<div
    id="gv-unsaved-modal"
    class="gv-confirm-backdrop"
    role="alertdialog"
    aria-modal="true"
    aria-labelledby="gv-unsaved-modal-title"
    aria-describedby="gv-unsaved-modal-body"
    data-default-title="{{ __('ui.unsaved_changes_title') }}"
    data-default-body="{{ __('ui.unsaved_changes_body') }}"
    data-cancel-label="{{ __('ui.unsaved_changes_cancel') }}"
    data-ok-label="{{ __('ui.unsaved_changes_ok') }}"
    hidden
>
    <div class="gv-confirm-dialog" data-gv-confirm-dialog tabindex="-1">
        <div class="gv-confirm-head">
            <span class="gv-confirm-icon" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                </svg>
            </span>
            <div class="gv-confirm-copy">
                <h2 id="gv-unsaved-modal-title" class="gv-confirm-title">{{ __('ui.unsaved_changes_title') }}</h2>
                <p id="gv-unsaved-modal-body" class="gv-confirm-body">{{ __('ui.unsaved_changes_body') }}</p>
            </div>
        </div>
        <div class="gv-confirm-foot">
            <button
                type="button"
                class="gv-confirm-btn gv-confirm-btn-cancel"
                data-gv-confirm-cancel
            >{{ __('ui.unsaved_changes_cancel') }}</button>
            <button
                type="button"
                class="gv-confirm-btn gv-confirm-btn-ok"
                data-gv-confirm-ok
            >{{ __('ui.unsaved_changes_ok') }}</button>
        </div>
    </div>
</div>
