<div class="gv-pg-guide" data-guide-provider="{{ $driverCode }}">
    <div class="gv-pg-guide-head">
        <div>
            <h3>{{ $guide['title'] }}</h3>
            <p>{{ $guide['summary'] }}</p>
        </div>
        <x-ui.badge :label="$guide['provider']" tone="primary" icon="heroicon-o-book-open" />
    </div>

    <div class="gv-pg-guide-grid">
        <div class="gv-pg-guide-box">
            <h4>{{ __('client.guide_prerequisites') }}</h4>
            <ul>
                @foreach ($guide['prerequisites'] as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        </div>

        <div class="gv-pg-guide-box">
            <h4>{{ __('client.guide_webhook_setup') }}</h4>
            <ol>
                @foreach ($guide['webhook_instructions'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        </div>

        <div class="gv-pg-guide-box">
            <h4>{{ __('client.guide_sandbox_steps') }}</h4>
            <ol>
                @foreach ($guide['sandbox_steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        </div>

        <div class="gv-pg-guide-box">
            <h4>{{ __('client.guide_production_steps') }}</h4>
            <ol>
                @foreach ($guide['production_steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        </div>
    </div>

    @if (! empty($guide['field_mapping']))
        <div class="gv-pg-guide-box">
            <h4>{{ __('client.guide_field_mapping') }}</h4>
            <div class="gv-table-scroll">
                <table class="gv-mini-table">
                    <thead>
                        <tr>
                            <th>{{ __('client.guide_provider_field') }}</th>
                            <th>{{ __('client.guide_gavreka_field') }}</th>
                            <th>{{ __('client.guide_field_note') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($guide['field_mapping'] as $row)
                            <tr>
                                <td><strong>{{ $row['provider_field'] }}</strong></td>
                                <td>{{ $row['gavreka_field'] }}</td>
                                <td><small>{{ $row['note'] }}</small></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="gv-pg-guide-grid">
        <div class="gv-pg-guide-box">
            <h4>{{ __('client.guide_simulation_steps') }}</h4>
            <ol>
                @foreach ($guide['simulation_steps'] as $step)
                    <li>{{ $step }}</li>
                @endforeach
            </ol>
        </div>

        <div class="gv-pg-guide-box">
            <h4>{{ __('client.guide_go_live_checklist') }}</h4>
            <ul>
                @foreach ($guide['go_live_checklist'] as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
