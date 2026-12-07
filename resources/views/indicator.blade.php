@if ($data)
    <div class="environment-indicator-bar" style="position:absolute;top:0;left:0;right:0;height:4px;background-color:{{ $data['color'] }};z-index:9999;"></div>

    @if ($data['history_url'])
        <a
            class="environment-indicator-badge environment-indicator-badge--interactive"
            title="{{ $data['title'] }}"
            aria-label="{{ __('environment-indicator::environment-indicator.open_history') }}"
            href="{{ $data['history_url'] }}"
            style="position:absolute;top:0;right:0;padding:4px 10px 4px 0;border:0;background-color:{{ $data['color'] }};color:{{ $data['textColor'] }};font-family:inherit;font-size:.7rem;font-weight:600;line-height:inherit;z-index:9998;box-shadow:0 2px 8px rgba(0,0,0,.15);display:flex;align-items:center;gap:3px;cursor:pointer;"
        >
            <span>{{ $data['primary'] }}</span>
            @if ($data['secondary'])
                <span style="opacity:.85;">{{ $data['secondary'] }}</span>
            @endif
        </a>
    @else
        <div class="environment-indicator-badge" title="{{ $data['title'] }}"
            style="position:absolute;top:0;right:0;padding:4px 10px 4px 0;background-color:{{ $data['color'] }};color:{{ $data['textColor'] }};font-size:.7rem;font-weight:600;z-index:9998;box-shadow:0 2px 8px rgba(0,0,0,.15);display:flex;align-items:center;gap:3px;">
            <span>{{ $data['primary'] }}</span>
            @if ($data['secondary'])
                <span style="opacity:.85;">{{ $data['secondary'] }}</span>
            @endif
        </div>
    @endif

    <style>
        .environment-indicator-badge::before {
            content: '';
            position: absolute;
            top: 0;
            left: -20px;
            width: 20px;
            height: 100%;
            background-color: {{ $data['color'] }};
            border-bottom-left-radius: 20px;
        }

        .environment-indicator-badge--interactive:focus-visible {
            outline: 2px solid currentColor;
            outline-offset: 2px;
        }

        @media (max-width: 640px) {
            .environment-indicator-badge { display: none; }
        }
    </style>
@endif
