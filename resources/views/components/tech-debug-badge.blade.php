@props([
    'items' => [],
])

<div style="display:flex; flex-wrap:wrap; align-items:center; gap:6px; margin-bottom:10px; padding:6px 10px; border-radius:8px; background:rgba(15,23,42,0.06); border:1px dashed rgba(148,163,184,0.45); font-size:11px; line-height:1.2;">
    <span style="font-weight:700; letter-spacing:0.04em; text-transform:uppercase; opacity:0.75;">Debug Stack:</span>
    @foreach ($items as $item)
        @php
            $engine = $item['engine'] ?? 'php';
            $colors = match ($engine) {
                'rust' => 'background:#fff7ed; color:#9a3412; border-color:#fdba74;',
                'go' => 'background:#ecfeff; color:#155e75; border-color:#67e8f9;',
                'python' => 'background:#f5f3ff; color:#5b21b6; border-color:#c4b5fd;',
                'js' => 'background:#ecfdf5; color:#065f46; border-color:#6ee7b7;',
                'db' => 'background:#f1f5f9; color:#334155; border-color:#cbd5e1;',
                default => 'background:#eef2ff; color:#3730a3; border-color:#a5b4fc;',
            };
        @endphp
        <span style="display:inline-flex; align-items:center; gap:4px; padding:2px 8px; border-radius:999px; border:1px solid; font-weight:600; {{ $colors }}">
            {{ $item['label'] }}
        </span>
    @endforeach
</div>
