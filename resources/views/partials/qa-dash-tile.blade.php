{{-- One of the dashboard's own tiles in the tools (2026-11-30): it opens a window (sheet), or presses something
     else on the page (press), and may carry a number on its icon's corner: work waiting (badge), or news not read
     yet (feed, counted by the dashboard's script). [id, name, line, icon html, sheet|press, badge|feed, face] --}}
<button type="button" class="qa-tile qa-day" id="{{ $qt['id'] }}"
        @if (! empty($qt['sheet'])) data-sheet-open="{{ $qt['sheet'] }}" @elseif (! empty($qt['press'])) data-press="{{ $qt['press'] }}" @endif>
    <span class="qa-ico{{ ! empty($qt['face']) ? ' is-face' : '' }}{{ ! empty($qt['cd']) ? ' is-cd' : '' }}">{!! $qt['icon'] !!}@if (! empty($qt['feed']))<span class="qa-badge" data-feed-badge="{{ $qt['feed'] }}" hidden></span>@elseif (($qt['badge'] ?? 0) > 0)<span class="qa-badge">{{ $qt['badge'] > 99 ? '99+' : $qt['badge'] }}</span>@endif</span>
    <span class="qa-txt">
        <b>{{ $qt['name'] }}</b>
        <i>{{ $qt['line'] }}</i>
    </span>
</button>
