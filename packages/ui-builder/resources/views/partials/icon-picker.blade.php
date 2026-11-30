{{-- Local Font Awesome catalogue: the CSS and webfonts ship with the builder. --}}
<div class="icon-modal" data-icon-modal hidden>
    <div class="icon-modal-backdrop" data-icon-close></div>
    <div class="icon-modal-panel" role="dialog" aria-modal="true" aria-label="Choose an icon">
        <div class="icon-modal-head">
            <h2><i class="fa-solid fa-icons"></i> Choose an icon</h2>
            <button type="button" class="btn btn-sm" data-icon-close aria-label="Close icon picker">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="icon-modal-tools">
            <input class="input" type="search" data-icon-search placeholder="Search icons…" autocomplete="off">
            <div class="icon-tabs" data-icon-tabs>
                @foreach ($iconGroups as $style => $styleIcons)
                    <button
                        type="button"
                        class="icon-tab {{ $style === 'solid' ? 'is-active' : '' }}"
                        data-icon-tab="{{ $style }}"
                    >
                        {{ ucfirst($style) }} <span>{{ count($styleIcons) }}</span>
                    </button>
                @endforeach
            </div>
            <p class="hint">
                Bundled locally — no CDN. A green dot marks icons that also exist in the generated panel.
            </p>
        </div>

        <div class="icon-grid" data-icon-grid>
            @foreach ($iconGroups as $style => $styleIcons)
                @foreach ($styleIcons as $icon)
                    <button
                        type="button"
                        class="icon-tile"
                        data-icon-tile
                        data-icon-class="{{ $icon['class'] }}"
                        data-icon-name="{{ $icon['name'] }}"
                        data-icon-style="{{ $style }}"
                        data-mapped="{{ in_array($icon['class'], $mappedIcons, true) ? '1' : '0' }}"
                        title="{{ $icon['class'] }}"
                    >
                        <i class="{{ $icon['class'] }}"></i>
                        <span>{{ $icon['name'] }}</span>
                    </button>
                @endforeach
            @endforeach
        </div>
    </div>
</div>
