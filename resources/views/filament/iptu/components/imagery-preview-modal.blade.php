@php
    $cogAsset = $record->assets()->where('role', 'cog')->first();
    $downloadUrl = data_get($record->metadata, 'download_url');
    $titilerSource = $cogAsset?->file_path
        ? '/data/imagery/acq-'.$record->id.'/cog_processed.tif'
        : $downloadUrl;
    $titilerBase = rtrim((string) config('data_sources.iptu.imagery.titiler_url', '/titiler'), '/');
    $previewUrl = $titilerSource
        ? $titilerBase.'/cog/preview.png?max_size=1024&url='.urlencode($titilerSource)
        : null;
    $bbox = is_array($record->bbox) ? implode(', ', $record->bbox) : 'N/I';
@endphp

<div style="display:flex; flex-direction:column; gap:14px;">
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:10px; font-size:13px;">
        <div><strong>Provedor:</strong> {{ $record->source?->name ?? 'N/I' }}</div>
        <div><strong>Sensor:</strong> {{ $record->sensor ?? 'N/I' }}</div>
        <div><strong>Resolução:</strong> {{ $record->spatial_resolution_m ? number_format($record->spatial_resolution_m, 3, ',', '.').' m/px' : 'N/I' }}</div>
        <div><strong>Captura:</strong> {{ $record->captured_at?->format('d/m/Y H:i') ?? 'N/I' }}</div>
        <div><strong>Licença:</strong> {{ $record->license ?? 'N/I' }}</div>
        <div><strong>BBox:</strong> {{ $bbox }}</div>
    </div>

    @if ($previewUrl)
        <div style="border-radius:10px; overflow:hidden; border:1px solid rgba(148,163,184,0.35); background:#090f1d; text-align:center;">
            <img
                src="{{ $previewUrl }}"
                alt="Preview da aquisição #{{ $record->id }}"
                style="max-height:460px; width:auto; margin:0 auto; display:block;"
                onerror="this.style.display='none'; this.nextElementSibling.style.display='block';"
            />
            <div style="display:none; padding:24px; color:#94a3b8; font-size:13px;">
                Não foi possível gerar o preview raster remoto via TiTiler para esta URL. Você pode abrir o arquivo original abaixo.
            </div>
        </div>
    @else
        <div style="padding:20px; border-radius:10px; background:rgba(148,163,184,0.12); font-size:13px;">
            Esta aquisição ainda não possui URL de imagem ou COG associado.
        </div>
    @endif

    <div style="display:flex; flex-wrap:wrap; gap:10px; justify-content:flex-end;">
        @if ($downloadUrl)
            <a
                href="{{ $downloadUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                style="padding:8px 14px; border-radius:8px; border:1px solid rgba(148,163,184,0.4); font-size:13px; text-decoration:none;"
            >
                Baixar GeoTIFF Original
            </a>
        @endif
        @if ($titilerSource)
            <a
                href="{{ url('/iptu/mapa-edificacoes?imagery_id='.$record->id) }}"
                style="padding:8px 14px; border-radius:8px; background:#10b981; color:#fff; font-weight:600; font-size:13px; text-decoration:none;"
            >
                Abrir no Mapa Digital Twin →
            </a>
        @endif
    </div>
</div>
